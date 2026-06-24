<?php

namespace App\Controller\Api\Admin\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\Warehouse;
use App\Enum\DeliveryPayerType;
use App\Repository\Delivery\DeliveryCarrierRepository;
use App\Repository\ProductRepository;
use App\Repository\WarehouseRepository;
use App\Service\Delivery\Cost\DeliveryCostCalculator;
use App\Service\Delivery\Cost\DeliveryCostLine;
use App\Service\Delivery\Cost\DeliveryCostPackage;
use App\Service\Delivery\Cost\DeliveryCostRequest;
use App\Service\Delivery\Cost\PackageQuote;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * AJAX endpoint that recalculates the carrier delivery cost for the in-progress order form.
 *
 * It is authoritative: it reads the current form state (carrier, destination, COD/payer and the
 * line items with their chosen warehouse), groups the items into one package per warehouse and
 * prices each package through the shared {@see DeliveryCostCalculator}. Read-only — it never
 * persists; the form stores the returned total in a hidden field saved with the order.
 */
#[Route('/api/admin/store/{store_id}/order', name: 'app_api_admin_order_'), IsGranted('order.edit')]
class OrderDeliveryEstimateController extends AbstractController
{
	public function __construct(
		private readonly DeliveryCostCalculator $calculator,
		private readonly DeliveryCarrierRepository $carrierRepository,
		private readonly ProductRepository $productRepository,
		private readonly WarehouseRepository $warehouseRepository,
		private readonly TranslatorInterface $translator,
	)
	{
	}

	#[Route('/delivery-estimate', name: 'delivery_estimate', methods: ['POST'])]
	public function estimate(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
	): JsonResponse
	{
		$payload = json_decode($request->getContent(), true);

		if (!is_array($payload)) {
			return $this->json(['ok' => false, 'message' => $this->translator->trans('delivery.cost.warning.invalid_request')], 400);
		}

		$carrier = $this->resolveCarrier($payload['carrierId'] ?? null);
		if (!$carrier instanceof DeliveryCarrier) {
			return $this->json([
				'ok' => true,
				'successful' => false,
				'totalCost' => null,
				'currency' => null,
				'codFee' => null,
				'packages' => [],
				'warnings' => [$this->translator->trans('delivery.cost.warning.no_carrier')],
			]);
		}

		[$packages, $unassigned] = $this->buildPackages($store, $payload['entries'] ?? null);

		$costRequest = new DeliveryCostRequest(
			store: $store,
			carrier: $carrier,
			packages: $packages,
			cityRef: $this->stringOrNull($payload['cityRef'] ?? null),
			warehouseRef: $this->stringOrNull($payload['warehouseRef'] ?? null),
			cityName: $this->stringOrNull($payload['cityName'] ?? null),
			address: $this->stringOrNull($payload['address'] ?? null),
			payerType: $this->resolvePayerType($payload['payerType'] ?? null),
			codEnabled: (bool) ($payload['codEnabled'] ?? false),
			currencyCode: $this->stringOrNull($payload['currency'] ?? null),
			unassignedProductNames: $unassigned,
		);

		$quote = $this->calculator->calculate($costRequest);

		return $this->json([
			'ok' => true,
			'successful' => $quote->successful,
			'totalCost' => $quote->totalCost,
			'currency' => $quote->currencyCode,
			'codFee' => $quote->codFee,
			'packages' => array_map(static fn (PackageQuote $package): array => [
				'warehouse' => $package->warehouseName,
				'cost' => $package->cost,
				'error' => $package->errorMessage,
			], $quote->packages),
			'warnings' => $quote->warnings,
		]);
	}

	/**
	 * Groups the posted line items into one package per warehouse. Items with no warehouse
	 * (or an unknown product/warehouse for this store) cannot be priced and are reported back
	 * so the calculator can warn about them.
	 *
	 * @return array{0: DeliveryCostPackage[], 1: list<string>}
	 */
	private function buildPackages(Store $store, mixed $rawEntries): array
	{
		if (!is_array($rawEntries) || $rawEntries === []) {
			return [[], []];
		}

		$productIds = [];
		$warehouseIds = [];
		foreach ($rawEntries as $entry) {
			if (!is_array($entry)) {
				continue;
			}
			if (!empty($entry['productId'])) {
				$productIds[] = (int) $entry['productId'];
			}
			if (!empty($entry['warehouseId'])) {
				$warehouseIds[] = (int) $entry['warehouseId'];
			}
		}

		$products = $this->indexById($productIds === [] ? [] : $this->productRepository->findBy(['id' => $productIds, 'store' => $store]));
		$warehouses = $this->indexById($warehouseIds === [] ? [] : $this->warehouseRepository->findBy(['id' => $warehouseIds, 'store' => $store]));

		/** @var array<int, DeliveryCostLine[]> $grouped */
		$grouped = [];
		/** @var array<int, Warehouse> $groupWarehouses */
		$groupWarehouses = [];
		$unassigned = [];

		foreach ($rawEntries as $entry) {
			if (!is_array($entry) || empty($entry['productId'])) {
				continue;
			}

			$product = $products[(int) $entry['productId']] ?? null;
			if (!$product instanceof Product) {
				continue;
			}

			$warehouse = empty($entry['warehouseId']) ? null : ($warehouses[(int) $entry['warehouseId']] ?? null);

			if (!$warehouse instanceof Warehouse) {
				$name = (string) $product->getName();
				if (!in_array($name, $unassigned, true)) {
					$unassigned[] = $name;
				}
				continue;
			}

			$warehouseId = $warehouse->getId() ?? 0;
			$groupWarehouses[$warehouseId] = $warehouse;
			$grouped[$warehouseId][] = new DeliveryCostLine(
				product: $product,
				quantity: $this->stringOrNull($entry['quantity'] ?? null) ?? '0',
				lineTotal: $this->stringOrNull($entry['lineTotal'] ?? null),
			);
		}

		$packages = [];
		foreach ($grouped as $warehouseId => $lines) {
			$packages[] = new DeliveryCostPackage($groupWarehouses[$warehouseId], $lines);
		}

		return [$packages, $unassigned];
	}

	private function resolveCarrier(mixed $carrierId): ?DeliveryCarrier
	{
		if (empty($carrierId)) {
			return null;
		}

		return $this->carrierRepository->find((int) $carrierId);
	}

	private function resolvePayerType(mixed $value): ?DeliveryPayerType
	{
		return is_string($value) && $value !== '' ? DeliveryPayerType::tryFrom($value) : null;
	}

	/**
	 * @param array<int, object> $entities
	 *
	 * @return array<int, object>
	 */
	private function indexById(array $entities): array
	{
		$indexed = [];
		foreach ($entities as $entity) {
			$indexed[$entity->getId()] = $entity;
		}

		return $indexed;
	}

	private function stringOrNull(mixed $value): ?string
	{
		if (!is_scalar($value)) {
			return null;
		}

		$value = trim((string) $value);

		return $value === '' ? null : $value;
	}
}
