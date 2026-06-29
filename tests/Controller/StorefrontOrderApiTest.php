<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Customer;
use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierReferenceCity;
use App\Entity\Delivery\CarrierReferenceWarehouse;
use App\Entity\Delivery\CarrierStoreLink;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\LegalEntity;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\ProductPrice;
use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Entity\Unit;
use App\Entity\Warehouse;
use App\Entity\WarehouseStock;
use App\Enum\OrderSource;
use App\Enum\LegalEntityTypeEnum;
use App\Enum\ProductPriceTypeEnum;
use App\Enum\TaxSystemEnum;
use App\Service\Storefront\StorefrontTokenService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class StorefrontOrderApiTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

		$columns = $this->entityManager->getConnection()->createSchemaManager()->listTableColumns('orders');
		if (!isset($columns['public_id'], $columns['storefront_integration_id'])) {
			self::markTestSkipped('The test database has not applied the stage 10 storefront order migration yet.');
		}
	}

	public function testCreatesDraftAndResolvesItByClientOrderId(): void
	{
		[$store, $token, $integration] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$this->entityManager->flush();
		$integrationId = $integration->getId();
		$clientOrderId = 'client-order-' . uniqid();
		$request = $this->validRequest($token, $product, $clientOrderId);

		$response = $this->postOrder($token, $request);

		self::assertResponseStatusCodeSame(201);
		self::assertSame('false', $this->client->getResponse()->headers->get('Idempotency-Replayed'));
		self::assertSame('draft', $response['status']);
		self::assertSame($clientOrderId, $response['clientOrderId']);
		self::assertSame('100.00', $response['total']['amount']);

		$this->entityManager->clear();
		$order = $this->entityManager->getRepository(Order::class)->findOneBy(['clientOrderId' => $clientOrderId]);
		self::assertInstanceOf(Order::class, $order);
		self::assertSame(OrderSource::STOREFRONT, $order->getSource());
		self::assertSame($integrationId, $order->getStorefrontIntegration()?->getId());
		self::assertSame('Call before delivery', $order->getCustomerCommentSnapshot());
		self::assertTrue($order->isCodEnabled());
		self::assertInstanceOf(Customer::class, $order->getCustomer());
		self::assertSame('+380501234567', $order->getCustomer()?->getPhone());
		self::assertCount(1, $order->getOrderEntries());
		self::assertInstanceOf(Warehouse::class, $order->getOrderEntries()->first()->getWarehouse());
		self::assertCount(0, $order->getOrderEntries()->first()->getStockReservations());
		self::assertCount(0, $order->getOrderEntries()->first()->getProductionOrders());

		$this->client->request('GET', '/api/storefront/v1/orders/by-client-id/' . $clientOrderId, [], [], [
			'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
		]);
		self::assertResponseIsSuccessful();
		self::assertSame($response['publicId'], json_decode((string) $this->client->getResponse()->getContent(), true)['publicId']);
	}

	public function testExactRetryReturnsStoredOrderWithoutDuplicate(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$this->entityManager->flush();
		$clientOrderId = 'client-order-replay-' . uniqid();
		$request = $this->validRequest($token, $product, $clientOrderId);
		$key = 'idempotency-key-replay-' . uniqid();

		$first = $this->postOrder($token, $request, $key);
		$second = $this->postOrder($token, $request, $key);

		self::assertResponseStatusCodeSame(201);
		self::assertSame('true', $this->client->getResponse()->headers->get('Idempotency-Replayed'));
		self::assertSame($first['publicId'], $second['publicId']);
		self::assertSame(1, $this->entityManager->getRepository(Order::class)->count(['clientOrderId' => $clientOrderId]));
	}

	public function testChangedPayloadWithSameKeyReturnsConflict(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$this->entityManager->flush();
		$clientOrderId = 'client-order-conflict-' . uniqid();
		$request = $this->validRequest($token, $product, $clientOrderId);
		$key = 'idempotency-key-conflict-' . uniqid();
		$this->postOrder($token, $request, $key);

		$request['customerComment'] = 'Changed';
		$problem = $this->postOrder($token, $request, $key);

		self::assertResponseStatusCodeSame(409);
		self::assertSame('idempotency_conflict', $problem['code']);
		self::assertSame(1, $this->entityManager->getRepository(Order::class)->count(['clientOrderId' => $clientOrderId]));
	}

	public function testExistingCustomerIsLinkedWithoutOverwritingMasterData(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$customer = (new Customer())
			->setStore($store)
			->setName('Stored')
			->setLastName('Customer')
			->setPhone('+380501234567')
			->setEmail('stored@example.com');
		$this->entityManager->persist($customer);
		$this->entityManager->flush();
		$customerId = $customer->getId();
		$request = $this->validRequest($token, $product, 'client-order-customer-' . uniqid());
		$request['customer']['firstName'] = 'Checkout';
		$request['customer']['lastName'] = 'Name';
		$request['customer']['email'] = 'checkout@example.com';

		$this->postOrder($token, $request);

		self::assertResponseStatusCodeSame(201);
		$this->entityManager->clear();
		$order = $this->entityManager->getRepository(Order::class)->findOneBy(['clientOrderId' => $request['clientOrderId']]);
		$stored = $this->entityManager->getRepository(Customer::class)->find($customerId);
		self::assertSame($customerId, $order?->getCustomer()?->getId());
		self::assertSame('Stored', $stored?->getName());
		self::assertSame('stored@example.com', $stored?->getEmail());
		self::assertSame('Checkout Name', $order?->getCustomerNameSnapshot());
		self::assertSame('checkout@example.com', $order?->getCustomerEmailSnapshot());
	}

	public function testMissingPaymentReturnsValidationProblem(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$this->entityManager->flush();
		$request = $this->validRequest($token, $product, 'client-order-payment-' . uniqid());
		unset($request['payment']);

		$problem = $this->postOrder($token, $request);

		self::assertResponseStatusCodeSame(422);
		self::assertSame('payment', $problem['violations'][0]['path']);
	}

	public function testStaleFingerprintReturnsConflict(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$this->entityManager->flush();
		$clientOrderId = 'client-order-stale-' . uniqid();
		$request = $this->validRequest($token, $product, $clientOrderId);
		$request['pricingFingerprint'] = str_repeat('0', 64);

		$problem = $this->postOrder($token, $request);

		self::assertResponseStatusCodeSame(409);
		self::assertSame('checkout_changed', $problem['code']);
		self::assertSame(0, $this->entityManager->getRepository(Order::class)->count(['clientOrderId' => $clientOrderId]));
	}

	public function testLookupIsScopedToIntegration(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		[, $otherToken] = $this->createIntegration($store);
		$product = $this->persistProduct($store);
		$this->entityManager->flush();
		$clientOrderId = 'client-order-private-' . uniqid();
		$this->postOrder($token, $this->validRequest($token, $product, $clientOrderId));

		$this->client->request('GET', '/api/storefront/v1/orders/by-client-id/' . $clientOrderId, [], [], [
			'HTTP_AUTHORIZATION' => 'Bearer ' . $otherToken,
		]);

		self::assertResponseStatusCodeSame(404);
	}

	public function testStructuredDeliveryIsRevalidatedAndSnapshotsAreStored(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store)
			->setWeight('1.000')
			->setLengthCm('10.000')
			->setWidthCm('10.000')
			->setHeightCm('10.000');
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$cityRef = 'order-city-' . uniqid();
		$warehouseRef = 'order-warehouse-' . uniqid();
		$this->cacheDelivery($carrier, $cityRef, 'Kyiv', $warehouseRef, 'Branch 1');
		$this->entityManager->flush();
		$clientOrderId = 'client-order-delivery-' . uniqid();
		$request = $this->validRequest($token, $product, $clientOrderId);
		$request['delivery'] = [
			'carrierCode' => 'nova_poshta',
			'type' => 'warehouse',
			'cityRef' => $cityRef,
			'warehouseRef' => $warehouseRef,
		];

		$this->postOrder($token, $request, 'idempotency-delivery-' . uniqid());

		self::assertResponseStatusCodeSame(201);
		$this->entityManager->clear();
		$order = $this->entityManager->getRepository(Order::class)->findOneBy(['clientOrderId' => $clientOrderId]);
		self::assertSame('Kyiv', $order?->getDeliveryCityName());
		self::assertSame('Branch 1', $order?->getDeliveryWarehouseName());
	}

	public function testUnavailableStructuredDeliveryReturnsCheckoutConflict(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$this->entityManager->flush();
		$request = $this->validRequest($token, $product, 'client-order-delivery-invalid-' . uniqid());
		$request['delivery'] = [
			'carrierCode' => 'nova_poshta',
			'type' => 'warehouse',
			'cityRef' => 'missing-city',
			'warehouseRef' => 'missing-warehouse',
		];

		$problem = $this->postOrder($token, $request, 'idempotency-delivery-invalid-' . uniqid());

		self::assertResponseStatusCodeSame(409);
		self::assertSame('checkout_changed', $problem['code']);
	}

	public function testAssignsWarehouseWithGreatestAvailableStockEvenWhenItDoesNotCoverWholeLine(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$firstStock = $product->getWarehouseStocks()->first();
		self::assertInstanceOf(WarehouseStock::class, $firstStock);
		$firstStock->setQuantityOnHand('10.0000')->setReservedQuantity('9.0000');
		$preferredWarehouse = (new Warehouse())->setStore($store)->setName('Preferred WH ' . uniqid());
		$this->entityManager->persist($preferredWarehouse);
		$this->entityManager->persist((new WarehouseStock())
			->setWarehouse($preferredWarehouse)->setProduct($product)
			->setAverageCost('10.0000')->setQuantityOnHand('8.0000')->setReservedQuantity('2.0000'));
		$this->entityManager->flush();
		$clientOrderId = 'client-order-preferred-warehouse-' . uniqid();
		$request = $this->validRequest($token, $product, $clientOrderId, '7');

		$this->postOrder($token, $request, 'idempotency-preferred-warehouse-' . uniqid());

		self::assertResponseStatusCodeSame(201);
		$this->entityManager->clear();
		$order = $this->entityManager->getRepository(Order::class)->findOneBy(['clientOrderId' => $clientOrderId]);
		self::assertSame($preferredWarehouse->getId(), $order?->getOrderEntries()->first()->getWarehouse()?->getId());
		self::assertCount(0, $order?->getOrderEntries()->first()->getStockReservations() ?? []);
	}

	public function testWarehouseSelectionUsesDeterministicIdTieBreak(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$firstStock = $product->getWarehouseStocks()->first();
		self::assertInstanceOf(WarehouseStock::class, $firstStock);
		$secondWarehouse = (new Warehouse())->setStore($store)->setName('Tie WH ' . uniqid());
		$this->entityManager->persist($secondWarehouse);
		$this->entityManager->persist((new WarehouseStock())
			->setWarehouse($secondWarehouse)->setProduct($product)
			->setAverageCost('10.0000')->setQuantityOnHand('5.0000')->setReservedQuantity('0.0000'));
		$this->entityManager->flush();
		$firstWarehouseId = $firstStock->getWarehouse()?->getId();
		$clientOrderId = 'client-order-warehouse-tie-' . uniqid();

		$this->postOrder(
			$token,
			$this->validRequest($token, $product, $clientOrderId),
			'idempotency-warehouse-tie-' . uniqid(),
		);

		self::assertResponseStatusCodeSame(201);
		$this->entityManager->clear();
		$order = $this->entityManager->getRepository(Order::class)->findOneBy(['clientOrderId' => $clientOrderId]);
		self::assertSame($firstWarehouseId, $order?->getOrderEntries()->first()->getWarehouse()?->getId());
	}

	public function testBackorderWithoutWarehouseStockKeepsWarehouseEmpty(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$store->setAllowBackorders(true);
		$product = $this->persistProduct($store, false);
		$this->entityManager->flush();
		$clientOrderId = 'client-order-no-warehouse-' . uniqid();

		$this->postOrder(
			$token,
			$this->validRequest($token, $product, $clientOrderId),
			'idempotency-no-warehouse-' . uniqid(),
		);

		self::assertResponseStatusCodeSame(201);
		$this->entityManager->clear();
		$order = $this->entityManager->getRepository(Order::class)->findOneBy(['clientOrderId' => $clientOrderId]);
		self::assertNull($order?->getOrderEntries()->first()->getWarehouse());
	}

	/**
	 * @return array<string, mixed>
	 */
	private function validRequest(string $token, Product $product, string $clientOrderId, string $quantity = '1'): array
	{
		$items = [['productPublicId' => $product->getPublicId(), 'quantity' => $quantity]];
		$this->client->request('POST', '/api/storefront/v1/checkout/preview', [], [], [
			'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
			'CONTENT_TYPE' => 'application/json',
		], json_encode(['items' => $items], JSON_THROW_ON_ERROR));
		self::assertResponseIsSuccessful();
		$preview = json_decode((string) $this->client->getResponse()->getContent(), true);

		return [
			'clientOrderId' => $clientOrderId,
			'pricingFingerprint' => $preview['pricingFingerprint'],
			'customer' => [
				'firstName' => 'Jane',
				'lastName' => 'Doe',
				'phone' => '+380501234567',
				'email' => 'jane@example.com',
			],
			'items' => $items,
			'delivery' => ['type' => 'manual', 'address' => 'Kyiv, Main street 1'],
			'payment' => ['method' => 'cash_on_delivery'],
			'customerComment' => 'Call before delivery',
		];
	}

	/**
	 * @param array<string, mixed> $payload
	 *
	 * @return array<string, mixed>
	 */
	private function postOrder(string $token, array $payload, string $key = 'idempotency-key-order-000001'): array
	{
		$this->client->request('POST', '/api/storefront/v1/orders', [], [], [
			'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
			'HTTP_IDEMPOTENCY_KEY' => $key,
			'CONTENT_TYPE' => 'application/json',
		], json_encode($payload, JSON_THROW_ON_ERROR));

		return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
	}

	/**
	 * @return array{0: Store, 1: string, 2: StorefrontIntegration}
	 */
	private function createStoreWithToken(): array
	{
		$store = $this->persistStore();
		[$integration, $token] = $this->createIntegration($store);

		return [$store, $token, $integration];
	}

	/**
	 * @return array{0: StorefrontIntegration, 1: string}
	 */
	private function createIntegration(Store $store): array
	{
		$token = (new StorefrontTokenService())->generate();
		$integration = (new StorefrontIntegration())
			->setPublicId($token->publicId)
			->setName('orders-' . uniqid())
			->setTokenHash($token->hash)
			->setWebhookSecret('encrypted')
			->setStore($store);
		$this->entityManager->persist($integration);

		return [$integration, $token->plaintext];
	}

	private function novaPoshta(): DeliveryCarrier
	{
		return $this->entityManager->getRepository(DeliveryCarrier::class)->findOneBy(['code' => 'nova_poshta'])
			?? throw new \RuntimeException('Nova Poshta carrier must be seeded.');
	}

	private function enableCarrier(Store $store, DeliveryCarrier $carrier): void
	{
		$legalEntity = (new LegalEntity())
			->setName('Order LE ' . uniqid())
			->setType(LegalEntityTypeEnum::FOP)
			->setTaxNumber(substr(str_replace('.', '', uniqid('', true)), 0, 12))
			->setTaxSystem(TaxSystemEnum::SIMPLIFIED);
		$account = (new CarrierAccount())
			->setCarrier($carrier)
			->setLegalEntity($legalEntity)
			->setEnabled(true)
			->setIsDefault(true);
		$this->entityManager->persist($legalEntity);
		$this->entityManager->persist($account);
		$this->entityManager->persist((new CarrierStoreLink())->setStore($store)->setAccount($account)->setEnabled(true));
	}

	private function cacheDelivery(
		DeliveryCarrier $carrier,
		string $cityRef,
		string $cityName,
		string $warehouseRef,
		string $warehouseName,
	): void {
		$city = $this->entityManager->getRepository(CarrierReferenceCity::class)
			->findOneBy(['carrier' => $carrier, 'externalRef' => $cityRef])
			?? (new CarrierReferenceCity())->setCarrier($carrier)->setExternalRef($cityRef);
		$city->setName($cityName);
		$this->entityManager->persist($city);

		$warehouse = $this->entityManager->getRepository(CarrierReferenceWarehouse::class)
			->findOneBy(['carrier' => $carrier, 'externalRef' => $warehouseRef])
			?? (new CarrierReferenceWarehouse())->setCarrier($carrier)->setExternalRef($warehouseRef);
		$warehouse->setCityRef($cityRef)->setName($warehouseName)->setType(CarrierReferenceWarehouse::TYPE_BRANCH);
		$this->entityManager->persist($warehouse);
	}

	private function persistProduct(Store $store, bool $withStock = true): Product
	{
		$category = (new Category())->setStore($store)->setName('Cat ' . uniqid())->setLevel(1);
		$this->entityManager->persist($category);
		$unit = (new Unit())->setStore($store)->setCode('pcs-' . uniqid())->setName('pcs')->setPrecision(0);
		$this->entityManager->persist($unit);
		$product = (new Product())
			->setStore($store)->setCategory($category)->setUnit($unit)
			->setName('Product ' . uniqid())->setCode('P-' . uniqid())
			->setCanBeSold(true)->setCanBePurchased(false)->setCanBeManufactured(false);
		$this->entityManager->persist($product);
		$this->entityManager->persist((new ProductPrice())
			->setType(ProductPriceTypeEnum::REGULAR)
			->setPrice('100.0000')->setPriceBase('100.0000')
			->setValidFrom(new DateTimeImmutable('-1 day'))
			->setProduct($product)->setCurrency($store->getBaseCurrency())->setStore($store));
		if ($withStock) {
			$warehouse = (new Warehouse())->setStore($store)->setName('WH ' . uniqid());
			$this->entityManager->persist($warehouse);
			$stock = (new WarehouseStock())
				->setWarehouse($warehouse)->setProduct($product)
				->setAverageCost('10.0000')->setQuantityOnHand('5.0000')->setReservedQuantity('0.0000');
			$product->addWarehouseStock($stock);
			$this->entityManager->persist($stock);
		}

		return $product;
	}

	private function persistStore(): Store
	{
		$slug = 'order-store-' . uniqid();
		$store = (new Store())
			->setName($slug)->setSlug($slug)->setPhone('+380000000000')->setEmail($slug . '@example.com')
			->setBaseCurrency($this->persistCurrency());
		$this->entityManager->persist($store);

		return $store;
	}

	private function persistCurrency(): Currency
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find('UAH');
		if ($currency instanceof Currency) {
			return $currency;
		}

		$currency = (new Currency())->setCode('UAH')->setName('Ukrainian hryvnia')->setSymbol('UAH')->setDecimalPlaces(2);
		$this->entityManager->persist($currency);

		return $currency;
	}
}
