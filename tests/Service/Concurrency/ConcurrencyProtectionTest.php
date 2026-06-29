<?php

namespace App\Tests\Service\Concurrency;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\InventoryDocument;
use App\Entity\Product;
use App\Entity\Purchase;
use App\Entity\PurchaseEntry;
use App\Entity\PurchaseStatus;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\Warehouse;
use App\Enum\InventoryDocumentType;
use App\Enum\ProductKindEnum;
use App\Exception\ConcurrencyConflictException;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\Inventory\PurchaseReceiptUseCase;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Integration coverage for the concurrency safety net against a real database, EntityManager and
 * ConcurrencyGuard (not mocked, unlike the unit-level posting tests): a repeated draft action must
 * not duplicate a document, and a stale submitted version must be rejected.
 */
class ConcurrencyProtectionTest extends KernelTestCase
{
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		self::bootKernel();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testRepeatedReceiptDraftCreationDoesNotDuplicateDocument(): void
	{
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('concurrency-receipt-' . uniqid());
		$purchase = $this->createOrderedPurchase($store, $warehouse, $product);
		$useCase = static::getContainer()->get(PurchaseReceiptUseCase::class);

		$firstDraft = $useCase->createDraft($purchase);
		self::assertInstanceOf(InventoryDocument::class, $firstDraft);

		// Second click on "Receive" while the first draft already exists must be rejected under the
		// purchase row lock instead of silently creating a duplicate draft.
		try {
			$useCase->createDraft($purchase);
			self::fail('Second receipt draft creation should have been rejected.');
		} catch (RuntimeException $exception) {
			self::assertStringContainsString('already has a draft receipt', $exception->getMessage());
		}

		$drafts = $this->entityManager->getRepository(InventoryDocument::class)->findBy([
			'purchase' => $purchase,
			'type' => InventoryDocumentType::PURCHASE_RECEIPT,
		]);
		self::assertCount(1, $drafts, 'Only one receipt draft may exist for the purchase.');
	}

	public function testStaleSubmittedVersionIsRejected(): void
	{
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('concurrency-version-' . uniqid());
		$purchase = $this->createOrderedPurchase($store, $warehouse, $product);
		$guard = static::getContainer()->get(ConcurrencyGuard::class);

		// The version a form would have rendered when the purchase was loaded.
		$loadedVersion = $purchase->getVersion();
		$guard->assertSubmittedVersion($purchase, $loadedVersion);

		// A concurrent edit bumps the optimistic version on flush.
		$purchase->setComment('Edited by another user ' . uniqid());
		$this->entityManager->flush();
		self::assertGreaterThan($loadedVersion, $purchase->getVersion());

		// Re-submitting the now-stale version must be rejected.
		$this->expectException(ConcurrencyConflictException::class);
		$guard->assertSubmittedVersion($purchase, $loadedVersion);
	}

	/**
	 * @return array{Store, Warehouse, Product}
	 */
	private function createStoreWarehouseAndProduct(string $slug): array
	{
		$currency = $this->createCurrency();
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($currency);
		$category = (new Category())
			->setStore($store)
			->setName('Category ' . $slug)
			->setLevel(1);
		$unit = (new Unit())
			->setStore($store)
			->setCode('pc-' . substr(md5($slug), 0, 8))
			->setName('Piece')
			->setPrecision(0);
		$warehouse = (new Warehouse())
			->setStore($store)
			->setName('Warehouse ' . $slug);
		$product = (new Product())
			->setStore($store)
			->setCategory($category)
			->setUnit($unit)
			->setName('Product ' . $slug)
			->setCode('product-' . substr(md5($slug), 0, 8))
			->setCanBeSold(true)
			->setCanBePurchased(true)
			->setCanBeManufactured(false)
			->setProductKind(ProductKindEnum::FINISHED_PRODUCT);

		$this->entityManager->persist($store);
		$this->entityManager->persist($category);
		$this->entityManager->persist($unit);
		$this->entityManager->persist($warehouse);
		$this->entityManager->persist($product);
		$this->entityManager->flush();

		return [$store, $warehouse, $product];
	}

	private function createOrderedPurchase(Store $store, Warehouse $warehouse, Product $product): Purchase
	{
		$purchase = (new Purchase())
			->setStore($store)
			->setNumber('PO-' . substr(uniqid(), -8))
			->setStatus(PurchaseStatus::ORDERED)
			->setCurrency($store->getBaseCurrency())
			->setExchangeRateToBase('1.00000000')
			->setSupplierNameSnapshot('Supplier')
			->setTotalAmount('20.0000')
			->setTotalAmountBase('20.0000');
		$entry = (new PurchaseEntry())
			->setPurchase($purchase)
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity('3.0000')
			->setReceivedQuantity('0.0000')
			->setUnitCost('4.0000')
			->setUnitCostBase('4.0000')
			->setTotalCost('12.0000')
			->setTotalCostBase('12.0000')
			->setProductNameSnapshot((string) $product->getName())
			->setProductCodeSnapshot((string) $product->getCode())
			->setUnitCodeSnapshot('pc')
			->setUnitNameSnapshot('Piece');

		$purchase->addPurchaseEntry($entry);
		$this->entityManager->persist($purchase);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		return $purchase;
	}

	private function createCurrency(): Currency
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
		$this->entityManager->flush();

		return $currency;
	}
}
