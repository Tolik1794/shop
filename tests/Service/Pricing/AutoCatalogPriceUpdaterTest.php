<?php

namespace App\Tests\Service\Pricing;

use App\Entity\Currency;
use App\Entity\InventoryDocument;
use App\Entity\InventoryDocumentLine;
use App\Entity\Product;
use App\Entity\ProductPrice;
use App\Entity\StockMovement;
use App\Entity\Store;
use App\Entity\Warehouse;
use App\Enum\InventoryDirection;
use App\Enum\InventoryDocumentType;
use App\Enum\ProductPriceTypeEnum;
use App\Manager\ProductPriceManager;
use App\Repository\ProductPriceRepository;
use App\Service\Pricing\AutoCatalogPriceUpdater;
use App\Service\Pricing\MarkupPricingService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AutoCatalogPriceUpdaterTest extends TestCase
{
	private ProductPriceManager&MockObject $productPriceManager;
	private ProductPriceRepository&MockObject $productPriceRepository;
	private AutoCatalogPriceUpdater $updater;

	protected function setUp(): void
	{
		$this->productPriceManager = $this->createMock(ProductPriceManager::class);
		$this->productPriceRepository = $this->createMock(ProductPriceRepository::class);
		$this->updater = new AutoCatalogPriceUpdater(
			$this->productPriceManager,
			$this->productPriceRepository,
			new MarkupPricingService(),
		);
	}

	public function testCreatesRegularPriceFromCostAndMarkup(): void
	{
		$document = $this->purchaseReceipt(markupPercent: '50.0000', unitCost: '4.0000', quantity: '5.0000');

		$this->productPriceRepository->method('findCurrentRegularPrice')->willReturn(null);
		$this->productPriceRepository->method('hasBlockingPriceForNewStart')->willReturn(false);
		$this->productPriceManager->expects($this->once())
			->method('saveWithTimeline')
			->with(
				$this->callback(static fn (ProductPrice $price): bool => $price->getPrice() === '6.0000'
					&& $price->getType() === ProductPriceTypeEnum::REGULAR
					&& $price->getCurrency()?->getCode() === 'UAH'
					&& $price->getValidFrom() !== null
					&& str_contains((string) $price->getComment(), 'Auto price')),
				true,
			);

		$this->updater->updateForPostedDocument($document);
	}

	public function testSkipsWhenCurrentPriceIsAlreadyEqual(): void
	{
		$document = $this->purchaseReceipt(markupPercent: '50.0000', unitCost: '4.0000', quantity: '5.0000');

		$this->productPriceRepository->method('findCurrentRegularPrice')
			->willReturn((new ProductPrice())->setPrice('6.0000'));
		$this->productPriceManager->expects($this->never())->method('saveWithTimeline');

		$this->updater->updateForPostedDocument($document);
	}

	public function testSkipsWhenBlockingPriceExists(): void
	{
		$document = $this->purchaseReceipt(markupPercent: '50.0000', unitCost: '4.0000', quantity: '5.0000');

		$this->productPriceRepository->method('findCurrentRegularPrice')->willReturn(null);
		$this->productPriceRepository->method('hasBlockingPriceForNewStart')->willReturn(true);
		$this->productPriceManager->expects($this->never())->method('saveWithTimeline');

		$this->updater->updateForPostedDocument($document);
	}

	public function testSkipsWhenAutoPricingDisabled(): void
	{
		$document = $this->purchaseReceipt(markupPercent: '50.0000', unitCost: '4.0000', quantity: '5.0000');
		$document->getLines()->first()->getProduct()->setAutoPricing(false);

		$this->productPriceManager->expects($this->never())->method('saveWithTimeline');

		$this->updater->updateForPostedDocument($document);
	}

	public function testSkipsNonReceiptDocumentTypes(): void
	{
		$document = $this->purchaseReceipt(markupPercent: '50.0000', unitCost: '4.0000', quantity: '5.0000');
		$document->setType(InventoryDocumentType::STOCK_ADJUSTMENT);

		$this->productPriceManager->expects($this->never())->method('saveWithTimeline');

		$this->updater->updateForPostedDocument($document);
	}

	public function testMultipleInLinesForSameProductProduceOneWeightedPrice(): void
	{
		$document = $this->purchaseReceipt(markupPercent: '0.0000', unitCost: '4.0000', quantity: '1.0000');
		$product = $document->getLines()->first()->getProduct();
		$warehouse = $document->getLines()->first()->getWarehouse();
		$document->addLine($this->inLine($product, $warehouse, quantity: '3.0000', unitCost: '8.0000'));

		$this->productPriceRepository->method('findCurrentRegularPrice')->willReturn(null);
		$this->productPriceRepository->method('hasBlockingPriceForNewStart')->willReturn(false);
		// (1 * 4 + 3 * 8) / 4 = 7.0000 with 0% markup.
		$this->productPriceManager->expects($this->once())
			->method('saveWithTimeline')
			->with($this->callback(static fn (ProductPrice $price): bool => $price->getPrice() === '7.0000'), true);

		$this->updater->updateForPostedDocument($document);
	}

	private function purchaseReceipt(string $markupPercent, string $unitCost, string $quantity): InventoryDocument
	{
		$currency = (new Currency())
			->setCode('UAH')
			->setName('Hryvnia')
			->setSymbol('₴')
			->setDecimalPlaces(2);
		$store = (new Store())
			->setName('Pricing store')
			->setSlug('pricing-store-' . uniqid())
			->setPhone('+380000000000')
			->setEmail('pricing-' . uniqid() . '@example.com')
			->setBaseCurrency($currency)
			->setDefaultMarkupPercent($markupPercent);
		$warehouse = (new Warehouse())
			->setStore($store)
			->setName('Pricing warehouse');
		$product = (new Product())
			->setStore($store)
			->setName('Pricing product')
			->setCode('pricing-product-' . uniqid());
		$this->assignId($product, 1);

		return (new InventoryDocument())
			->setStore($store)
			->setNumber('REC-' . uniqid())
			->setType(InventoryDocumentType::PURCHASE_RECEIPT)
			->addLine($this->inLine($product, $warehouse, $quantity, $unitCost));
	}

	private function inLine(Product $product, Warehouse $warehouse, string $quantity, string $unitCost): InventoryDocumentLine
	{
		$movement = (new StockMovement())
			->setQuantityChange($quantity)
			->setUnitCost($unitCost);

		return (new InventoryDocumentLine())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setDirection(InventoryDirection::IN)
			->setQuantity($quantity)
			->addStockMovement($movement);
	}

	private function assignId(object $entity, int $id): void
	{
		$property = new \ReflectionProperty($entity, 'id');
		$property->setValue($entity, $id);
	}
}
