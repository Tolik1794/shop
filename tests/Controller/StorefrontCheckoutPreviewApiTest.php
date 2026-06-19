<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Product;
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

class StorefrontCheckoutPreviewApiTest extends WebTestCase
{
	private const URI = '/api/storefront/v1/checkout/preview';

	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

		if (!$this->entityManager->getConnection()->createSchemaManager()->tablesExist(['product_image'])) {
			self::markTestSkipped('The test database has not applied the catalog migrations yet.');
		}
	}

	public function testMissingItemsReturns422(): void
	{
		[, $token] = $this->createStoreWithToken();
		$this->entityManager->flush();

		$this->post($token, ['items' => []]);

		self::assertResponseStatusCodeSame(422);
		self::assertStringContainsString('application/problem+json', (string) $this->client->getResponse()->headers->get('Content-Type'));
	}

	public function testValidCartReturnsPreviewWithFingerprint(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$this->entityManager->flush();

		$payload = $this->post($token, ['items' => [['productPublicId' => $product->getPublicId(), 'quantity' => '2']]]);

		self::assertResponseIsSuccessful();
		self::assertTrue($payload['canCreateOrder']);
		self::assertCount(1, $payload['lines']);
		self::assertSame('200.00', $payload['total']['amount']);
		self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $payload['pricingFingerprint']);
		self::assertNotEmpty($payload['expiresAt']);
	}

	public function testCrossStoreProductIsNotFound(): void
	{
		[, $token] = $this->createStoreWithToken();
		[$otherStore] = $this->createStoreWithToken();
		$otherProduct = $this->persistProduct($otherStore);
		$this->entityManager->flush();

		$payload = $this->post($token, ['items' => [['productPublicId' => $otherProduct->getPublicId(), 'quantity' => '1']]]);

		self::assertResponseIsSuccessful();
		self::assertFalse($payload['canCreateOrder']);
		self::assertSame('product_not_found', $payload['issues'][0]['code']);
	}

	public function testDeliveryFieldIsAccepted(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$this->entityManager->flush();

		$payload = $this->post($token, [
			'items' => [['productPublicId' => $product->getPublicId(), 'quantity' => '1']],
			'delivery' => ['type' => 'manual', 'address' => 'Somewhere 1'],
		]);

		self::assertResponseIsSuccessful();
		self::assertTrue($payload['canCreateOrder']);
	}

	public function testInvalidStructuredDeliveryAddsCheckoutIssue(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$this->entityManager->flush();

		$payload = $this->post($token, [
			'items' => [['productPublicId' => $product->getPublicId(), 'quantity' => '1']],
			'delivery' => [
				'carrierCode' => 'missing_carrier',
				'type' => 'warehouse',
				'cityRef' => 'city',
				'warehouseRef' => 'warehouse',
			],
		]);

		self::assertResponseIsSuccessful();
		self::assertFalse($payload['canCreateOrder']);
		self::assertSame('delivery_invalid', $payload['issues'][0]['code']);
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	private function post(string $token, array $body): array
	{
		$this->client->request('POST', self::URI, [], [], [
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
			->setName('checkout-' . uniqid())
			->setTokenHash($token->hash)
			->setWebhookSecret('encrypted')
			->setStore($store);
		$this->entityManager->persist($integration);

		return [$store, $token->plaintext];
	}

	private function persistProduct(Store $store): Product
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

		$warehouse = (new Warehouse())->setStore($store)->setName('WH ' . uniqid());
		$this->entityManager->persist($warehouse);
		$this->entityManager->persist((new WarehouseStock())
			->setWarehouse($warehouse)->setProduct($product)
			->setAverageCost('10.0000')->setQuantityOnHand('5.0000')->setReservedQuantity('0.0000'));

		return $product;
	}

	private function persistStore(): Store
	{
		$slug = 'checkout-store-' . uniqid();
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
