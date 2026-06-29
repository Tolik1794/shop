<?php

namespace App\Service\Storefront\Order;

use App\Entity\Customer;
use App\Entity\Order;
use App\Entity\OrderEntry;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Enum\OrderSource;
use App\Exception\StorefrontOrderConflictException;
use App\Manager\OrderManager;
use App\Repository\OrderRepository;
use App\Repository\CustomerRepository;
use App\Repository\ProductRepository;
use App\Repository\StorefrontIntegrationRepository;
use App\Repository\WarehouseStockRepository;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\Storefront\Checkout\CheckoutPricingCalculator;
use App\Service\Storefront\Delivery\StorefrontCartMeasurementCalculator;
use App\Service\Storefront\Delivery\StorefrontDeliveryCostEstimator;
use App\Service\Storefront\Delivery\StorefrontDeliverySelection;
use App\Service\Storefront\Delivery\StorefrontDeliveryValidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class StorefrontOrderCreateHandler
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly StorefrontIntegrationRepository $integrations,
		private readonly OrderRepository $orders,
		private readonly CustomerRepository $customers,
		private readonly ProductRepository $products,
		private readonly WarehouseStockRepository $warehouseStocks,
		private readonly CheckoutPricingCalculator $checkout,
		private readonly StorefrontDeliveryValidator $deliveryValidator,
		private readonly StorefrontCartMeasurementCalculator $measurementCalculator,
		private readonly StorefrontDeliveryCostEstimator $deliveryCostEstimator,
		private readonly StorefrontOrderPayloadHasher $payloadHasher,
		private readonly OrderManager $orderManager,
		private readonly ConcurrencyGuard $concurrencyGuard,
	) {
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	public function create(int $integrationId, Store $store, string $idempotencyKey, array $payload): StorefrontOrderResult
	{
		$integration = $this->integrations->find($integrationId);
		if (!$integration instanceof StorefrontIntegration || $integration->getStore()?->getId() !== $store->getId()) {
			throw new NotFoundHttpException('Storefront integration not found.');
		}

		$idempotencyHash = hash('sha256', $idempotencyKey);
		$payloadHash = $this->payloadHasher->hash($payload);

		// Idempotent-retry fast path: a previously stored order short-circuits before the external
		// delivery estimate, so retries never repeat the Nova Poshta round-trip.
		$existingByKey = $this->orders->findOneByIntegrationAndIdempotencyHash($integration, $idempotencyHash);
		if ($existingByKey instanceof Order) {
			return $this->resolveIdempotentMatch($existingByKey, $payloadHash);
		}

		$items = array_map(static fn (array $item): array => [
			'publicId' => trim((string) $item['productPublicId']),
			'quantity' => (string) $item['quantity'],
		], $payload['items']);
		$measurement = $this->measurementCalculator->calculate($store, $items);
		$deliveryValidation = $this->deliveryValidator->validate(
			$store,
			$payload['delivery'] ?? null,
			$measurement['weightKg'],
			$measurement['volumeLiters'],
			$measurement['weightComplete'],
			$measurement['volumeComplete'],
		);
		if ($deliveryValidation->violations !== []) {
			throw new StorefrontOrderConflictException('checkout_changed', 'Delivery selection changed or is unavailable.');
		}

		// The carrier cost estimate hits an external API (Nova Poshta). It runs OUTSIDE the
		// transaction so a slow carrier never holds the FOR UPDATE locks on the integration/store
		// rows taken below; idempotent retries already returned above without reaching here.
		$deliveryQuote = $deliveryValidation->selection instanceof StorefrontDeliverySelection
			? $this->deliveryCostEstimator->estimate($store, $deliveryValidation->selection, $items)
			: null;

		return $this->entityManager->wrapInTransaction(function () use ($integrationId, $store, $idempotencyHash, $payloadHash, $payload, $items, $deliveryValidation, $deliveryQuote): StorefrontOrderResult {
			$integration = $this->integrations->find($integrationId);
			if (!$integration instanceof StorefrontIntegration || $integration->getStore()?->getId() !== $store->getId()) {
				throw new NotFoundHttpException('Storefront integration not found.');
			}

			$this->concurrencyGuard->lock($integration);
			$this->concurrencyGuard->lock($store);

			// Re-check under the row lock: a concurrent request with the same key may have created
			// the order while we estimated delivery outside the transaction.
			$existingByKey = $this->orders->findOneByIntegrationAndIdempotencyHash($integration, $idempotencyHash);
			if ($existingByKey instanceof Order) {
				return $this->resolveIdempotentMatch($existingByKey, $payloadHash);
			}

			$clientOrderId = trim((string) $payload['clientOrderId']);
			$existingByClientId = $this->orders->findOneByIntegrationAndClientOrderId($integration, $clientOrderId);
			if ($existingByClientId instanceof Order) {
				throw new StorefrontOrderConflictException('client_order_id_conflict', 'The client order ID already exists.');
			}

			$checkout = $this->checkout->preview($store, $items, $deliveryQuote);
			if (!$checkout->canCreateOrder || !hash_equals($checkout->pricingFingerprint, strtolower(trim((string) $payload['pricingFingerprint'])))) {
				throw new StorefrontOrderConflictException('checkout_changed', 'Checkout pricing or availability changed.');
			}

			$products = $this->productsByPublicId($store, $items);
			$warehouses = $this->warehouseStocks->findPreferredWarehousesByStore(
				$store,
				array_map(static fn (Product $product): int => (int) $product->getId(), array_values($products)),
			);
			$customer = $this->resolveCustomer($store, $payload['customer']);
			$order = $this->orderManager->createDraft($store)
				->setSource(OrderSource::STOREFRONT)
				->setStorefrontIntegration($integration)
				->setClientOrderId($clientOrderId)
				->setIdempotencyKeyHash($idempotencyHash)
				->setStorefrontPayloadHash($payloadHash)
				->setCustomer($customer)
				->setCustomerNameSnapshot(trim($payload['customer']['firstName'] . ' ' . $payload['customer']['lastName']))
				->setCustomerPhoneSnapshot(trim((string) $payload['customer']['phone']))
				->setCustomerEmailSnapshot($this->trimOrNull($payload['customer']['email'] ?? null))
				->setCustomerCommentSnapshot($payload['customerComment'] ?? null)
				->setCodEnabled(true);

			$this->applyDelivery($order, $deliveryValidation->selection);

			foreach ($items as $item) {
				$product = $products[$item['publicId']];
				$order->addOrderEntry(
					(new OrderEntry())
						->setProduct($product)
						->setWarehouse($warehouses[(int) $product->getId()] ?? null)
						->setQuantity(number_format((float) $item['quantity'], 4, '.', '')),
				);
			}

			$this->orderManager->saveStorefrontOrder($order);

			return new StorefrontOrderResult($order, false);
		});
	}

	private function resolveIdempotentMatch(Order $existing, string $payloadHash): StorefrontOrderResult
	{
		if (!hash_equals((string) $existing->getStorefrontPayloadHash(), $payloadHash)) {
			throw new StorefrontOrderConflictException('idempotency_conflict', 'The idempotency key was already used with another payload.');
		}

		return new StorefrontOrderResult($existing, true);
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function resolveCustomer(Store $store, array $payload): Customer
	{
		$phone = Customer::normalizePhone((string) $payload['phone']) ?? trim((string) $payload['phone']);
		$customer = $this->customers->findOneAvailableByStoreAndPhone($store, $phone);
		if ($customer instanceof Customer) {
			return $customer;
		}

		$customer = (new Customer())
			->setStore($store)
			->setPhone($phone)
			->setName(trim((string) $payload['firstName']))
			->setLastName(trim((string) $payload['lastName']));
		$email = $this->trimOrNull($payload['email'] ?? null);
		if ($email !== null && !($this->customers->findOneAvailableByStoreAndEmail($store, $email) instanceof Customer)) {
			$customer->setEmail($email);
		}
		$this->entityManager->persist($customer);

		return $customer;
	}

	public function findByClientOrderId(int $integrationId, string $clientOrderId): Order
	{
		$integration = $this->integrations->find($integrationId);
		$order = $integration instanceof StorefrontIntegration
			? $this->orders->findOneByIntegrationAndClientOrderId($integration, $clientOrderId)
			: null;

		if (!$order instanceof Order) {
			throw new NotFoundHttpException('Order not found.');
		}

		return $order;
	}

	/**
	 * @param list<array{publicId: string, quantity: string}> $items
	 *
	 * @return array<string, Product>
	 */
	private function productsByPublicId(Store $store, array $items): array
	{
		$ids = array_column($items, 'publicId');
		$result = [];
		foreach ($this->products->findStorefrontByPublicIds($store, $ids) as $product) {
			$result[(string) $product->getPublicId()] = $product;
		}

		if (count($result) !== count($ids)) {
			throw new StorefrontOrderConflictException('checkout_changed', 'Checkout products changed.');
		}

		return $result;
	}

	private function applyDelivery(Order $order, ?StorefrontDeliverySelection $delivery): void
	{
		if (!$delivery instanceof StorefrontDeliverySelection) {
			return;
		}

		$order
			->setDeliveryType($delivery->type)
			->setDeliveryCarrier($delivery->carrier)
			->setDeliveryCityRef($delivery->cityRef)
			->setDeliveryCityName($delivery->cityName)
			->setDeliveryWarehouseRef($delivery->warehouseRef)
			->setDeliveryWarehouseName($delivery->warehouseName)
			->setDeliveryAddress($delivery->address);
	}

	private function trimOrNull(mixed $value): ?string
	{
		$value = trim((string) $value);

		return $value === '' ? null : $value;
	}
}
