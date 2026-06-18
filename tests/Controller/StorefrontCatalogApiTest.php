<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Product;
use App\Entity\ProductImage;
use App\Entity\ProductPrice;
use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Entity\Unit;
use App\Entity\Warehouse;
use App\Entity\WarehouseStock;
use App\Enum\ProductPriceTypeEnum;
use App\Service\Storefront\StorefrontTokenService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class StorefrontCatalogApiTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

		$schema = $this->entityManager->getConnection()->createSchemaManager();
		if (!$schema->tablesExist(['storefront_integration', 'product_image'])) {
			self::markTestSkipped('The test database has not applied the storefront/catalog migrations yet.');
		}
	}

	public function testContextReturnsStoreIdentityAndCurrency(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$this->entityManager->flush();

		$payload = $this->get('/api/storefront/v1/context', $token);

		self::assertResponseIsSuccessful();
		self::assertSame($store->getPublicId(), $payload['store']['publicId']);
		self::assertSame('UAH', $payload['baseCurrency']['code']);
		self::assertTrue($payload['capabilities']['catalogSync']);
	}

	public function testCategoriesListAndDetailAndIsolation(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$category = $this->persistCategory($store, 'Chairs');
		[$otherStore, $otherToken] = $this->createStoreWithToken();
		$otherCategory = $this->persistCategory($otherStore, 'Other');
		$this->entityManager->flush();

		$list = $this->get('/api/storefront/v1/categories', $token);
		$publicIds = array_column($list['items'], 'publicId');
		self::assertContains($category->getPublicId(), $publicIds);
		self::assertNotContains($otherCategory->getPublicId(), $publicIds);

		$detail = $this->get('/api/storefront/v1/categories/' . $category->getPublicId(), $token);
		self::assertResponseIsSuccessful();
		self::assertSame($category->getName(), $detail['name']);

		// Cross-store and unknown → 404
		$this->get('/api/storefront/v1/categories/' . $otherCategory->getPublicId(), $token);
		self::assertResponseStatusCodeSame(404);
	}

	public function testCategoriesPaginateWithCursor(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$this->persistCategory($store, 'Cat A');
		$this->persistCategory($store, 'Cat B');
		$this->entityManager->flush();

		$first = $this->get('/api/storefront/v1/categories?limit=1', $token);
		self::assertCount(1, $first['items']);
		self::assertNotNull($first['nextCursor']);

		$second = $this->get('/api/storefront/v1/categories?limit=1&cursor=' . urlencode($first['nextCursor']), $token);
		self::assertCount(1, $second['items']);
		self::assertNotSame($first['items'][0]['publicId'], $second['items'][0]['publicId']);
	}

	public function testInvalidCursorReturns422Problem(): void
	{
		[, $token] = $this->createStoreWithToken();
		$this->entityManager->flush();

		$this->get('/api/storefront/v1/categories?cursor=not-a-valid-cursor%21', $token);

		self::assertResponseStatusCodeSame(422);
		self::assertStringContainsString('application/problem+json', (string) $this->client->getResponse()->headers->get('Content-Type'));
	}

	public function testProductListExposesPriceAvailabilityAndMedia(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$category = $this->persistCategory($store, 'Chairs');
		$product = $this->persistProduct($store, $category, 'CHAIR-1');
		$this->entityManager->flush();

		$list = $this->get('/api/storefront/v1/products', $token);
		self::assertResponseIsSuccessful();
		$item = $list['items'][0];

		self::assertSame($product->getPublicId(), $item['publicId']);
		self::assertSame('100.00', $item['price']['amount']);
		self::assertSame('UAH', $item['price']['currency']);
		self::assertSame('in_stock', $item['availability']['status']);
		self::assertSame('4.0000', $item['availability']['availableQuantity']);
		self::assertCount(1, $item['media']);
		self::assertSame($category->getPublicId(), $item['categoryPublicId']);
	}

	public function testProductDetailAndCrossStore404(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$category = $this->persistCategory($store, 'Chairs');
		$product = $this->persistProduct($store, $category, 'CHAIR-2');
		[, $otherToken] = $this->createStoreWithToken();
		$this->entityManager->flush();

		$this->get('/api/storefront/v1/products/' . $product->getPublicId(), $token);
		self::assertResponseIsSuccessful();

		$this->get('/api/storefront/v1/products/' . $product->getPublicId(), $otherToken);
		self::assertResponseStatusCodeSame(404);
	}

	public function testResolveReturnsFoundAndMissing(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$category = $this->persistCategory($store, 'Chairs');
		$product = $this->persistProduct($store, $category, 'CHAIR-3');
		$this->entityManager->flush();

		$missing = str_repeat('f', 32);
		$payload = $this->post('/api/storefront/v1/products/resolve', $token, [
			'productIds' => [$product->getPublicId(), $missing],
		]);

		self::assertResponseIsSuccessful();
		self::assertSame([$product->getPublicId()], array_column($payload['products'], 'publicId'));
		self::assertSame([$missing], $payload['missingProductIds']);
	}

	public function testSnapshotStreamsCategoriesAndProducts(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$category = $this->persistCategory($store, 'Chairs');
		$this->persistProduct($store, $category, 'CHAIR-4');
		$this->entityManager->flush();

		$page = $this->get('/api/storefront/v1/catalog/snapshot', $token);
		self::assertResponseIsSuccessful();
		self::assertNotEmpty($page['snapshotCursor']);

		$types = array_column($page['items'], 'resourceType');
		self::assertContains('category', $types);
		self::assertContains('product', $types);
	}

	/**
	 * @return array{0: array<string, mixed>}
	 */
	private function get(string $uri, string $token): array
	{
		$this->client->request('GET', $uri, [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

		return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	private function post(string $uri, string $token, array $body): array
	{
		$this->client->request('POST', $uri, [], [], [
			'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
			'CONTENT_TYPE' => 'application/json',
		], json_encode($body, JSON_THROW_ON_ERROR));

		return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
	}

	/**
	 * @return array{0: Store, 1: string}
	 */
	private function createStoreWithToken(): array
	{
		$store = $this->persistStore();
		$token = (new StorefrontTokenService())->generate();
		$integration = (new StorefrontIntegration())
			->setPublicId($token->publicId)
			->setName('catalog-' . uniqid())
			->setTokenHash($token->hash)
			->setWebhookSecret('encrypted')
			->setStore($store);
		$this->entityManager->persist($integration);

		return [$store, $token->plaintext];
	}

	private function persistStore(): Store
	{
		$slug = 'catalog-store-' . uniqid();
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($this->persistCurrency());
		$this->entityManager->persist($store);

		return $store;
	}

	private function persistCategory(Store $store, string $name): Category
	{
		$category = (new Category())
			->setStore($store)
			->setName($name . ' ' . uniqid())
			->setLevel(1);
		$this->entityManager->persist($category);

		return $category;
	}

	private function persistProduct(Store $store, Category $category, string $code): Product
	{
		$unit = (new Unit())->setStore($store)->setCode('pcs-' . uniqid())->setName('pcs')->setPrecision(0);
		$this->entityManager->persist($unit);

		$product = (new Product())
			->setStore($store)
			->setCategory($category)
			->setUnit($unit)
			->setName('Product ' . uniqid())
			->setCode($code . '-' . uniqid())
			->setCanBeSold(true)
			->setCanBePurchased(false)
			->setCanBeManufactured(false);
		$this->entityManager->persist($product);

		$price = (new ProductPrice())
			->setType(ProductPriceTypeEnum::REGULAR)
			->setPrice('100.0000')
			->setPriceBase('100.0000')
			->setValidFrom(new DateTimeImmutable('-1 day'))
			->setProduct($product)
			->setCurrency($store->getBaseCurrency())
			->setStore($store);
		$this->entityManager->persist($price);

		$warehouse = (new Warehouse())->setStore($store)->setName('WH ' . uniqid());
		$this->entityManager->persist($warehouse);
		$stock = (new WarehouseStock())
			->setWarehouse($warehouse)
			->setProduct($product)
			->setAverageCost('10.0000')
			->setQuantityOnHand('5.0000')
			->setReservedQuantity('1.0000');
		$this->entityManager->persist($stock);

		$image = (new ProductImage())
			->setProduct($product)
			->setFileName('chair.png')
			->setAlt('Chair')
			->setSortOrder(0);
		$this->entityManager->persist($image);

		return $product;
	}

	private function persistCurrency(): Currency
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find('UAH');
		if ($currency instanceof Currency) {
			return $currency;
		}

		$currency = (new Currency())
			->setCode('UAH')
			->setName('Ukrainian hryvnia')
			->setSymbol('UAH')
			->setDecimalPlaces(2);
		$this->entityManager->persist($currency);

		return $currency;
	}
}
