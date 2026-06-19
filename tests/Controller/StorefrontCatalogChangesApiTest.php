<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Entity\Unit;
use App\Enum\ActiveStatusEnum;
use App\Repository\StoreRepository;
use App\Repository\StorefrontOutboxEventRepository;
use App\Service\Storefront\Catalog\CursorCodec;
use App\Service\Storefront\StorefrontTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class StorefrontCatalogChangesApiTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;
	private CursorCodec $cursorCodec;
	private StorefrontOutboxEventRepository $outboxEvents;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$this->cursorCodec = static::getContainer()->get(CursorCodec::class);
		$this->outboxEvents = static::getContainer()->get(StorefrontOutboxEventRepository::class);

		if (!$this->entityManager->getConnection()->createSchemaManager()->tablesExist(['storefront_outbox_event'])) {
			self::markTestSkipped('The test database has not applied the storefront outbox migration yet.');
		}
	}

	public function testMissingAfterReturns422(): void
	{
		[, $token] = $this->createStoreWithToken();
		$this->entityManager->flush();

		$this->get('/api/storefront/v1/catalog/changes', $token);
		self::assertResponseStatusCodeSame(422);
	}

	public function testInvalidAfterReturns422(): void
	{
		[, $token] = $this->createStoreWithToken();
		$this->entityManager->flush();

		$this->get('/api/storefront/v1/catalog/changes?after=garbage%21', $token);
		self::assertResponseStatusCodeSame(422);
	}

	public function testSavingProductEmitsUpsertChangeWithData(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$this->entityManager->flush();

		$payload = $this->get('/api/storefront/v1/catalog/changes?after=' . urlencode($this->cursor(0)), $token);

		self::assertResponseIsSuccessful();
		$productChanges = array_values(array_filter(
			$payload['changes'],
			static fn (array $c): bool => $c['resourceType'] === 'product',
		));
		self::assertCount(1, $productChanges);
		self::assertSame('upsert', $productChanges[0]['operation']);
		self::assertSame($product->getPublicId(), $productChanges[0]['resourcePublicId']);
		self::assertSame($product->getPublicId(), $productChanges[0]['data']['publicId']);
	}

	public function testUnpublishEmitsDeleteWithNullData(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$product = $this->persistProduct($store);
		$this->entityManager->flush();
		$afterUpsert = $this->outboxEvents->maxSequenceForStore($store);

		$product->setStatus(ActiveStatusEnum::INACTIVE);
		$this->entityManager->flush();
		$this->entityManager->clear();

		$payload = $this->get('/api/storefront/v1/catalog/changes?after=' . urlencode($this->cursor((int) $afterUpsert)), $token);

		$productChanges = array_values(array_filter(
			$payload['changes'],
			static fn (array $c): bool => $c['resourceType'] === 'product',
		));
		self::assertCount(1, $productChanges);
		self::assertSame('delete', $productChanges[0]['operation']);
		self::assertNull($productChanges[0]['data']);
	}

	public function testSnapshotCursorIsTheMaxSequence(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$this->persistProduct($store);
		$this->entityManager->flush();
		$maxSeq = $this->outboxEvents->maxSequenceForStore($store);

		$snapshot = $this->get('/api/storefront/v1/catalog/snapshot', $token);
		self::assertSame(['seq' => $maxSeq], $this->cursorCodec->decode($snapshot['snapshotCursor']));
	}

	public function testCursorBelowPruneWatermarkReturns410(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$this->persistProduct($store);
		$this->entityManager->flush();
		$maxSeq = (int) $this->outboxEvents->maxSequenceForStore($store);

		// Simulate retention pruning past every existing cursor.
		static::getContainer()->get(StoreRepository::class)->bumpStorefrontPrunedSeq((int) $store->getId(), $maxSeq + 1);
		$this->entityManager->clear();

		$this->get('/api/storefront/v1/catalog/changes?after=' . urlencode($this->cursor(0)), $token);
		self::assertResponseStatusCodeSame(410);
		self::assertSame('sync_cursor_expired', json_decode((string) $this->client->getResponse()->getContent(), true)['code']);
	}

	private function cursor(int $seq): string
	{
		return $this->cursorCodec->encode(['seq' => $seq]);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function get(string $uri, string $token): array
	{
		$this->client->request('GET', $uri, [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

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
			->setName('changes-' . uniqid())
			->setTokenHash($token->hash)
			->setWebhookSecret('encrypted')
			->setStore($store);
		$this->entityManager->persist($integration);

		return [$store, $token->plaintext];
	}

	private function persistStore(): Store
	{
		$slug = 'changes-store-' . uniqid();
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($this->persistCurrency());
		$this->entityManager->persist($store);

		return $store;
	}

	private function persistProduct(Store $store): Product
	{
		$category = (new Category())->setStore($store)->setName('Cat ' . uniqid())->setLevel(1);
		$this->entityManager->persist($category);
		$unit = (new Unit())->setStore($store)->setCode('pcs-' . uniqid())->setName('pcs')->setPrecision(0);
		$this->entityManager->persist($unit);

		$product = (new Product())
			->setStore($store)
			->setCategory($category)
			->setUnit($unit)
			->setName('Product ' . uniqid())
			->setCode('P-' . uniqid())
			->setCanBeSold(true)
			->setCanBePurchased(false)
			->setCanBeManufactured(false);
		$this->entityManager->persist($product);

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
