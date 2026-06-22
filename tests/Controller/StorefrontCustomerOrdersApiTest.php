<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Customer;
use App\Entity\LegalEntity;
use App\Entity\Order;
use App\Entity\OrderEntry;
use App\Entity\OrderHistory;
use App\Entity\OrderHistorySource;
use App\Entity\OrderStatus;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Entity\Unit;
use App\Enum\LegalEntityTypeEnum;
use App\Enum\ProductKindEnum;
use App\Enum\TaxSystemEnum;
use App\Service\Storefront\StorefrontTokenService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class StorefrontCustomerOrdersApiTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testListReturnsCustomerOrdersWithRealStatusesNewestFirst(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$customer = $this->createCustomer($store, '+380501234567');
		$product = $this->createProduct($store, 'p1');
		$older = $this->createOrder($store, $customer, $product, OrderStatus::CONFIRMED);
		$newer = $this->createOrder($store, $customer, $product, OrderStatus::SHIPPED);

		$payload = $this->get($token, '/api/storefront/v1/customers/' . $customer->getPublicId() . '/orders');

		self::assertResponseIsSuccessful();
		self::assertNull($payload['nextCursor']);
		self::assertCount(2, $payload['items']);
		// Newest first (id DESC) and the real status lifecycle is exposed (not const draft).
		self::assertSame($newer->getPublicId(), $payload['items'][0]['publicId']);
		self::assertSame('shipped', $payload['items'][0]['status']);
		self::assertSame($older->getPublicId(), $payload['items'][1]['publicId']);
		self::assertSame('confirmed', $payload['items'][1]['status']);
		self::assertSame(1, $payload['items'][0]['itemsCount']);
		self::assertSame(['Product p1'], $payload['items'][0]['items']);
	}

	public function testListIsStoreScopedAndExcludesOtherCustomers(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$customer = $this->createCustomer($store, '+380501234567');
		$other = $this->createCustomer($store, '+380509999999');
		$product = $this->createProduct($store, 'p1');
		$this->createOrder($store, $customer, $product, OrderStatus::CONFIRMED);
		$this->createOrder($store, $other, $product, OrderStatus::CONFIRMED);

		$payload = $this->get($token, '/api/storefront/v1/customers/' . $customer->getPublicId() . '/orders');

		self::assertResponseIsSuccessful();
		self::assertCount(1, $payload['items']);

		// A different store's token cannot resolve this customer at all.
		[, $foreignToken] = $this->createStoreWithToken();
		$this->get($foreignToken, '/api/storefront/v1/customers/' . $customer->getPublicId() . '/orders');
		self::assertResponseStatusCodeSame(404);
	}

	public function testListUnknownCustomerReturns404(): void
	{
		[, $token] = $this->createStoreWithToken();

		$this->get($token, '/api/storefront/v1/customers/' . str_repeat('a', 32) . '/orders');

		self::assertResponseStatusCodeSame(404);
	}

	public function testListPaginatesWithCursor(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$customer = $this->createCustomer($store, '+380501234567');
		$product = $this->createProduct($store, 'p1');
		$older = $this->createOrder($store, $customer, $product, OrderStatus::CONFIRMED);
		$newer = $this->createOrder($store, $customer, $product, OrderStatus::SHIPPED);

		$first = $this->get($token, '/api/storefront/v1/customers/' . $customer->getPublicId() . '/orders?limit=1');
		self::assertResponseIsSuccessful();
		self::assertCount(1, $first['items']);
		self::assertSame($newer->getPublicId(), $first['items'][0]['publicId']);
		self::assertNotNull($first['nextCursor']);

		$second = $this->get(
			$token,
			'/api/storefront/v1/customers/' . $customer->getPublicId() . '/orders?limit=1&cursor=' . urlencode($first['nextCursor']),
		);
		self::assertResponseIsSuccessful();
		self::assertCount(1, $second['items']);
		self::assertSame($older->getPublicId(), $second['items'][0]['publicId']);
		self::assertNull($second['nextCursor']);
	}

	public function testDetailReturnsItemsDeliveryAndCustomerSafeTimeline(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$customer = $this->createCustomer($store, '+380501234567');
		$product = $this->createProduct($store, 'p1');
		$order = $this->createOrder($store, $customer, $product, OrderStatus::CONFIRMED);

		$this->addHistory($order, 'order.created', OrderHistorySource::INTEGRATION, null, '-2 hours');
		$this->addHistory($order, 'order.status_changed', OrderHistorySource::SYSTEM, ['status' => ['from' => 'draft', 'to' => 'confirmed']], '-1 hour');
		// Internal note must never reach the customer timeline.
		$this->addHistory($order, 'order.comment_added', OrderHistorySource::MANUAL, null, '-30 minutes');
		$this->entityManager->flush();

		$payload = $this->get($token, '/api/storefront/v1/customers/' . $customer->getPublicId() . '/orders/' . $order->getPublicId());

		self::assertResponseIsSuccessful();
		self::assertSame($order->getPublicId(), $payload['publicId']);
		self::assertSame('confirmed', $payload['status']);
		self::assertCount(1, $payload['items']);
		self::assertSame('Product p1', $payload['items'][0]['productName']);
		self::assertSame('10.00', $payload['items'][0]['unitPrice']['amount']);

		// Timeline: created (draft) + status change to confirmed, oldest first; comment excluded.
		self::assertCount(2, $payload['timeline']);
		self::assertSame('draft', $payload['timeline'][0]['status']);
		self::assertSame('confirmed', $payload['timeline'][1]['status']);
	}

	public function testDetailRejectsForeignOrder(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$customer = $this->createCustomer($store, '+380501234567');
		$other = $this->createCustomer($store, '+380509999999');
		$product = $this->createProduct($store, 'p1');
		$otherOrder = $this->createOrder($store, $other, $product, OrderStatus::CONFIRMED);

		// Order belongs to another customer -> 404 even though both are in the same store.
		$this->get($token, '/api/storefront/v1/customers/' . $customer->getPublicId() . '/orders/' . $otherOrder->getPublicId());

		self::assertResponseStatusCodeSame(404);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function get(string $token, string $uri): array
	{
		$this->client->request('GET', $uri, [], [], [
			'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
		]);

		return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
	}

	private function createCustomer(Store $store, string $phone): Customer
	{
		$customer = (new Customer())
			->setStore($store)
			->setName('Jane')
			->setLastName('Doe')
			->setPhone($phone);
		$this->entityManager->persist($customer);
		$this->entityManager->flush();

		return $customer;
	}

	private function createProduct(Store $store, string $slug): Product
	{
		$category = (new Category())
			->setStore($store)
			->setName('Category ' . $slug)
			->setLevel(1);
		$unit = (new Unit())
			->setStore($store)
			->setCode('pc-' . substr(md5($slug . uniqid()), 0, 8))
			->setName('Piece')
			->setPrecision(0);
		$product = (new Product())
			->setStore($store)
			->setCategory($category)
			->setUnit($unit)
			->setName('Product ' . $slug)
			->setCode('product-' . substr(md5($slug . uniqid()), 0, 8))
			->setCanBeSold(true)
			->setCanBePurchased(false)
			->setCanBeManufactured(false)
			->setProductKind(ProductKindEnum::FINISHED_PRODUCT);

		$this->entityManager->persist($category);
		$this->entityManager->persist($unit);
		$this->entityManager->persist($product);
		$this->entityManager->flush();

		return $product;
	}

	private function createOrder(Store $store, Customer $customer, Product $product, OrderStatus $status): Order
	{
		$order = (new Order())
			->setStore($store)
			->setNumber('SO-' . substr(uniqid(), -8))
			->setStatus($status)
			->setCurrency($store->getBaseCurrency())
			->setExchangeRateToBase('1.00000000')
			->setCustomer($customer)
			->setTotalAmount('20.0000')
			->setTotalAmountBase('20.0000');
		$entry = (new OrderEntry())
			->setOrder($order)
			->setProduct($product)
			->setQuantity('2.0000')
			->setUnitPrice('10.0000')
			->setUnitPriceBase('10.0000')
			->setTotalPrice('20.0000')
			->setTotalPriceBase('20.0000')
			->setProductNameSnapshot((string) $product->getName())
			->setProductCodeSnapshot((string) $product->getCode())
			->setUnitCodeSnapshot('pc')
			->setUnitNameSnapshot('Piece');
		$order->addOrderEntry($entry);

		$this->entityManager->persist($order);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		return $order;
	}

	/**
	 * @param array<string, mixed>|null $changes
	 */
	private function addHistory(Order $order, string $eventKey, OrderHistorySource $source, ?array $changes, string $occurredAtModifier): void
	{
		$history = (new OrderHistory())
			->setOrder($order)
			->setEventKey($eventKey)
			->setSource($source)
			->setTitle('history')
			->setChanges($changes)
			->setOccurredAt(new DateTimeImmutable($occurredAtModifier));
		$this->entityManager->persist($history);
	}

	/**
	 * @return array{0: Store, 1: string}
	 */
	private function createStoreWithToken(): array
	{
		$store = $this->persistStore();
		$token = (new StorefrontTokenService())->generate();
		$this->entityManager->persist((new StorefrontIntegration())
			->setPublicId($token->publicId)
			->setName('customer-orders-' . uniqid())
			->setTokenHash($token->hash)
			->setWebhookSecret('encrypted')
			->setStore($store));
		$this->entityManager->flush();

		return [$store, $token->plaintext];
	}

	private function persistStore(): Store
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find('UAH')
			?? (new Currency())->setCode('UAH')->setName('Hryvnia')->setSymbol('₴')->setDecimalPlaces(2);
		$legalEntity = (new LegalEntity())
			->setName('Customer LE ' . uniqid())
			->setType(LegalEntityTypeEnum::FOP)
			->setTaxNumber(substr(str_replace('.', '', uniqid('', true)), 0, 12))
			->setTaxSystem(TaxSystemEnum::SIMPLIFIED);
		$store = (new Store())
			->setName('Customer Store ' . uniqid())
			->setSlug('customer-' . uniqid())
			->setPhone('+380000000000')
			->setEmail('customer-store-' . uniqid() . '@example.com')
			->setBaseCurrency($currency)
			->setLegalEntity($legalEntity);
		$this->entityManager->persist($currency);
		$this->entityManager->persist($legalEntity);
		$this->entityManager->persist($store);

		return $store;
	}
}
