<?php

namespace App\Tests\Service;

use App\Entity\InventoryDocument;
use App\Entity\InventoryDocumentLine;
use App\Entity\Delivery\ShippingDeclaration;
use App\Entity\InventoryReason;
use App\Entity\Order;
use App\Entity\OrderEntry;
use App\Entity\OrderStatus;
use App\Entity\Product;
use App\Entity\ProductionOrder;
use App\Entity\Purchase;
use App\Entity\PurchaseEntry;
use App\Entity\PurchaseStatus;
use App\Entity\Store;
use App\Entity\StockReservation;
use App\Entity\Warehouse;
use App\Entity\WarehouseStock;
use App\Entity\WarehouseStockBatch;
use App\Enum\CostingMethodEnum;
use App\Enum\InventoryDirection;
use App\Enum\InventoryDocumentStatus;
use App\Enum\InventoryDocumentType;
use App\Enum\InventoryReasonType;
use App\Enum\ProductKindEnum;
use App\Enum\ShippingDeclarationStatus;
use App\Exception\StockOperationException;
use App\Manager\UserManager;
use App\Repository\StockMovementRepository;
use App\Repository\StockReservationRepository;
use App\Repository\WarehouseStockBatchRepository;
use App\Repository\WarehouseStockRepository;
use App\Service\BusinessDocumentStatusSynchronizer;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\DocumentProgressRecalculator;
use App\Service\InventoryPostingService;
use App\Service\Payment\PaymentRecalculationService;
use App\Service\Order\OrderEntryProgressCalculator;
use App\Service\Order\StockReplenishmentQueue;
use App\Service\Pricing\AutoCatalogPriceUpdater;
use App\Service\Pricing\MarkupPricingService;
use App\Service\StockReservationService;
use App\Service\WarehouseStockBatchPostingService;
use App\Service\WarehouseStockService;
use App\Workflow\History\GenericStatusHistoryRecorder;
use App\Workflow\History\OrderHistoryRecorder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;

class InventoryPostingServiceTest extends TestCase
{
	private EntityManagerInterface&MockObject $entityManager;
	private WarehouseStockService&MockObject $warehouseStockService;
	private WarehouseStockBatchRepository&MockObject $warehouseStockBatchRepository;
	private StockReservationRepository&MockObject $stockReservationRepository;
	private WarehouseStockRepository&MockObject $warehouseStockRepository;
	private UserManager&MockObject $userManager;
	private StockReservationService&MockObject $stockReservationService;
	private GenericStatusHistoryRecorder&MockObject $statusHistoryRecorder;
	private OrderHistoryRecorder&MockObject $orderHistoryRecorder;
	private ConcurrencyGuard&MockObject $concurrencyGuard;
	private AutoCatalogPriceUpdater&MockObject $autoCatalogPriceUpdater;
	private StockReplenishmentQueue $replenishmentQueue;
	private InventoryPostingService $inventoryPostingService;

	protected function setUp(): void
	{
		$this->entityManager = $this->createMock(EntityManagerInterface::class);
		$this->warehouseStockService = $this->createMock(WarehouseStockService::class);
		$this->warehouseStockBatchRepository = $this->createMock(WarehouseStockBatchRepository::class);
		$this->stockReservationRepository = $this->createMock(StockReservationRepository::class);
		$this->warehouseStockRepository = $this->createMock(WarehouseStockRepository::class);
		$this->userManager = $this->createMock(UserManager::class);
		$this->stockReservationService = $this->createMock(StockReservationService::class);
		$this->statusHistoryRecorder = $this->createMock(GenericStatusHistoryRecorder::class);
		$this->orderHistoryRecorder = $this->createMock(OrderHistoryRecorder::class);
		$this->concurrencyGuard = $this->createMock(ConcurrencyGuard::class);
		$this->autoCatalogPriceUpdater = $this->createMock(AutoCatalogPriceUpdater::class);
		$this->userManager->method('getCurrentUser')->willReturn(null);
		$this->concurrencyGuard->method('lock')->willReturnArgument(0);
		$this->concurrencyGuard->method('lockAll');
		$this->entityManager->method('persist');
		$this->entityManager->method('flush');
		$this->entityManager->method('wrapInTransaction')
			->willReturnCallback(static fn (callable $callback): mixed => $callback());
		$this->warehouseStockBatchRepository->method('findOpenByWarehouseStock')
			->willReturnCallback(static fn (WarehouseStock $warehouseStock): array => $warehouseStock->getWarehouseStockBatches()
				->filter(static fn (WarehouseStockBatch $batch): bool => (float) $batch->getRemainingQuantity() > 0)
				->toArray());
		$this->warehouseStockBatchRepository->method('sumOpenRemainingByWarehouseStock')
			->willReturnCallback(static function (WarehouseStock $warehouseStock): string {
				$total = 0.0;

				foreach ($warehouseStock->getWarehouseStockBatches() as $batch) {
					$total += max(0.0, (float) $batch->getRemainingQuantity());
				}

				return number_format($total, 4, '.', '');
			});

		$this->inventoryPostingService = new InventoryPostingService(
			$this->entityManager,
			$this->warehouseStockService,
			new WarehouseStockBatchPostingService(
				$this->entityManager,
				$this->warehouseStockBatchRepository,
				$this->stockReservationRepository,
				$this->concurrencyGuard,
			),
			$this->userManager,
			new DocumentProgressRecalculator(
				new BusinessDocumentStatusSynchronizer($this->warehouseStockRepository, $this->statusHistoryRecorder, $this->orderHistoryRecorder),
				$this->createStub(PaymentRecalculationService::class),
			),
			$this->stockReservationService,
			$this->statusHistoryRecorder,
			$this->concurrencyGuard,
			$this->replenishmentQueue = new StockReplenishmentQueue(),
			new MarkupPricingService(),
			$this->autoCatalogPriceUpdater,
			new OrderEntryProgressCalculator(),
			$this->createStub(StockMovementRepository::class),
			$this->createStub(TranslatorInterface::class),
		);
	}

	public function testPostSaleShipmentForCanceledOrderIsRejected(): void
	{
		$order = (new Order())->setStatus(OrderStatus::CANCELED);
		$document = (new InventoryDocument())
			->setStore(new Store())
			->setType(InventoryDocumentType::SALE_SHIPMENT)
			->setOrder($order)
			->addLine(new InventoryDocumentLine());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Cannot post a shipment for a canceled order.');

		$this->inventoryPostingService->post($document);
	}

	public function testSplitShipmentLinesCannotExceedRemainingAfterPreviousShipment(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$order = (new Order())->setStore($store)->setStatus(OrderStatus::PARTIALLY_SHIPPED);
		$entry = (new OrderEntry())->setProduct($product)->setWarehouse($warehouse)
			->setQuantity('2.0000')->setShippedQuantity('1.0000');
		$order->addOrderEntry($entry);
		$document = $this->document($store)->setOrder($order)->setType(InventoryDocumentType::SALE_SHIPMENT);
		foreach (['0.5000', '0.5001'] as $quantity) {
			$document->addLine($this->line($product, $warehouse, InventoryDirection::OUT, $quantity, '10.0000')
				->setOrderEntry($entry));
		}

		$this->warehouseStockService->expects($this->never())->method('findOrCreate');
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Requested shipment quantity cannot exceed the remaining quantity of a position.');
		$this->inventoryPostingService->post($document);
	}

	public function testCancelIsBlockedWhenCancelableDeclarationExists(): void
	{
		[$store] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$document = $this->document($store)
			->setType(InventoryDocumentType::SALE_SHIPMENT)
			->setStatus(InventoryDocumentStatus::POSTED)
			->setPostedAt(new \DateTimeImmutable());
		$document->getShippingDeclarations()->add((new ShippingDeclaration())
			->setInventoryDocument($document)
			->setStatus(ShippingDeclarationStatus::PENDING));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Cancel the shipping declaration before canceling this document.');

		$this->inventoryPostingService->cancel($document);
	}

	public function testCancelIsBlockedWhenDeliveredDeclarationExists(): void
	{
		[$store] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$document = $this->document($store)
			->setType(InventoryDocumentType::SALE_SHIPMENT)
			->setStatus(InventoryDocumentStatus::POSTED)
			->setPostedAt(new \DateTimeImmutable());
		$document->getShippingDeclarations()->add((new ShippingDeclaration())
			->setInventoryDocument($document)
			->setStatus(ShippingDeclarationStatus::DELIVERED));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('This shipment was handed to the carrier and can no longer be canceled.');

		$this->inventoryPostingService->cancel($document);
	}

	public function testCancelProceedsWhenOnlyInactiveDeclarationExists(): void
	{
		[$store] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$document = $this->document($store)
			->setType(InventoryDocumentType::SALE_SHIPMENT)
			->setStatus(InventoryDocumentStatus::DRAFT);
		$document->getShippingDeclarations()->add((new ShippingDeclaration())
			->setInventoryDocument($document)
			->setStatus(ShippingDeclarationStatus::CANCELED));

		$this->inventoryPostingService->cancel($document);

		self::assertSame(InventoryDocumentStatus::CANCELED, $document->getStatus());
	}

	public function testPostCreatesMovementAndUpdatesAverageCost(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '5.0000', '2.0000');
		$document = $this->document($store)
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '3.0000', '4.0000'));

		$this->warehouseStockService->expects($this->once())
			->method('findOrCreate')
			->with($warehouse, $product)
			->willReturn($warehouseStock);
		$this->statusHistoryRecorder->expects($this->once())
			->method('recordChange')
			->with($document, 'post', 'draft', 'posted', $this->anything());

		$this->inventoryPostingService->post($document);
		$line = $document->getLines()->first();
		$movement = $line->getStockMovements()->first();

		self::assertSame(InventoryDocumentStatus::POSTED, $document->getStatus());
		self::assertSame('8.0000', $warehouseStock->getQuantityOnHand());
		self::assertSame('2.7500', $warehouseStock->getAverageCost());
		self::assertSame($warehouseStock, $line->getWarehouseStock());
		self::assertSame('3.0000', $movement->getQuantityChange());
		self::assertSame('4.0000', $movement->getUnitCost());
		self::assertSame('8.0000', $movement->getBalanceAfter());
		self::assertInstanceOf(WarehouseStockBatch::class, $movement->getWarehouseStockBatch());
		self::assertSame('3.0000', $movement->getWarehouseStockBatch()->getInitialQuantity());
		self::assertSame('3.0000', $movement->getWarehouseStockBatch()->getRemainingQuantity());
		self::assertSame('4.0000', $movement->getWarehouseStockBatch()->getUnitCost());
	}

	public function testPostInLineQueuesProductForReplenishment(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$this->assignId($store, 71);
		$this->assignId($product, 91);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '5.0000', '2.0000');
		$document = $this->document($store)
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '3.0000', '4.0000'));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);

		$this->inventoryPostingService->post($document);

		self::assertSame([71 => [91]], $this->replenishmentQueue->drain());
	}

	public function testPostOutLineDoesNotQueueReplenishment(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$this->assignId($store, 72);
		$this->assignId($product, 92);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '5.0000', '9.0000');
		$this->batch($warehouseStock, '5.0000', '9.0000', '2026-01-01 00:00:00');
		$document = $this->document($store)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '4.0000'));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);

		$this->inventoryPostingService->post($document);

		self::assertSame([], $this->replenishmentQueue->drain());
	}

	public function testFifoOutLineConsumesOldestBatchesAndSplitsMovements(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$store->setCostingMethod(CostingMethodEnum::FIFO);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '5.0000', '9.0000');
		$firstBatch = $this->batch($warehouseStock, '2.0000', '3.0000', '2026-01-01 00:00:00');
		$secondBatch = $this->batch($warehouseStock, '3.0000', '7.0000', '2026-01-02 00:00:00');
		$document = $this->document($store)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '4.0000'));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);

		$this->inventoryPostingService->post($document);
		$movements = $document->getLines()->first()->getStockMovements()->toArray();

		self::assertSame('1.0000', $warehouseStock->getQuantityOnHand());
		self::assertSame('0.0000', $firstBatch->getRemainingQuantity());
		self::assertSame('1.0000', $secondBatch->getRemainingQuantity());
		self::assertCount(2, $movements);
		self::assertSame('-2.0000', $movements[0]->getQuantityChange());
		self::assertSame('3.0000', $movements[0]->getUnitCost());
		self::assertSame($firstBatch, $movements[0]->getWarehouseStockBatch());
		self::assertSame('-2.0000', $movements[1]->getQuantityChange());
		self::assertSame('7.0000', $movements[1]->getUnitCost());
		self::assertSame($secondBatch, $movements[1]->getWarehouseStockBatch());
	}

	public function testOutgoingLineSkipsBatchReservedForAnotherOrderEntry(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$store->setCostingMethod(CostingMethodEnum::FIFO);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '2.0000', '5.0000');
		$reservedBatch = $this->batch($warehouseStock, '1.0000', '3.0000', '2026-01-01 00:00:00');
		$availableBatch = $this->batch($warehouseStock, '1.0000', '7.0000', '2026-01-02 00:00:00');
		$this->assignId($reservedBatch, 101);
		$this->assignId($availableBatch, 102);
		$document = $this->document($store)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '1.0000'));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);
		$this->stockReservationRepository->method('getActiveQuantityForBatch')
			->willReturnCallback(static fn (WarehouseStockBatch $batch): string => $batch === $reservedBatch ? '1.0000' : '0.0000');

		$this->inventoryPostingService->post($document);
		$movement = $document->getLines()->first()->getStockMovements()->first();

		self::assertSame('1.0000', $reservedBatch->getRemainingQuantity());
		self::assertSame('0.0000', $availableBatch->getRemainingQuantity());
		self::assertSame($availableBatch, $movement->getWarehouseStockBatch());
	}

	public function testShipmentConsumesItsOwnReservedBatchBeforeOlderFifoBatch(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$store->setCostingMethod(CostingMethodEnum::FIFO);
		$order = (new Order())
			->setStore($store)
			->setNumber('SO-' . uniqid())
			->setStatus(OrderStatus::CONFIRMED);
		$orderEntry = (new OrderEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity('1.0000')
			->setUnitPrice('10.0000')
			->setUnitPriceBase('10.0000')
			->setTotalPrice('10.0000')
			->setTotalPriceBase('10.0000')
			->setProductNameSnapshot('Inventory product')
			->setProductCodeSnapshot('inventory-product')
			->setUnitCodeSnapshot('pc')
			->setUnitNameSnapshot('Piece');
		$order->addOrderEntry($orderEntry);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '2.0000', '5.0000');
		$olderBatch = $this->batch($warehouseStock, '1.0000', '3.0000', '2026-01-01 00:00:00');
		$productionBatch = $this->batch($warehouseStock, '1.0000', '7.0000', '2026-01-02 00:00:00');
		$this->assignId($orderEntry, 201);
		$this->assignId($olderBatch, 202);
		$this->assignId($productionBatch, 203);
		$reservation = (new StockReservation())
			->setOrderEntry($orderEntry)
			->setWarehouseStock($warehouseStock)
			->setWarehouseStockBatch($productionBatch)
			->setQuantity('1.0000');
		$document = $this->document($store)
			->setType(InventoryDocumentType::SALE_SHIPMENT)
			->setOrder($order)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '1.0000', '10.0000')
				->setOrderEntry($orderEntry));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);
		$this->stockReservationRepository->method('findActiveForOrderEntry')->willReturn([$reservation]);
		$this->stockReservationRepository->method('getActiveQuantityForBatch')
			->willReturnCallback(static fn (WarehouseStockBatch $batch): string => $batch === $productionBatch ? '1.0000' : '0.0000');
		$this->stockReservationRepository->method('getActiveQuantityForBatchAndOrderEntry')
			->willReturnCallback(static fn (WarehouseStockBatch $batch, OrderEntry $entry): string => $batch === $productionBatch && $entry === $orderEntry ? '1.0000' : '0.0000');

		$this->inventoryPostingService->post($document);
		$movement = $document->getLines()->first()->getStockMovements()->first();

		self::assertSame('1.0000', $olderBatch->getRemainingQuantity());
		self::assertSame('0.0000', $productionBatch->getRemainingQuantity());
		self::assertSame($productionBatch, $movement->getWarehouseStockBatch());
	}

	public function testAverageCostOutLineConsumesBatchesButKeepsAverageCostMovementCost(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '5.0000', '9.0000');
		$firstBatch = $this->batch($warehouseStock, '2.0000', '3.0000', '2026-01-01 00:00:00');
		$secondBatch = $this->batch($warehouseStock, '3.0000', '7.0000', '2026-01-02 00:00:00');
		$document = $this->document($store)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '4.0000'));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);

		$this->inventoryPostingService->post($document);
		$movements = $document->getLines()->first()->getStockMovements()->toArray();

		self::assertSame('0.0000', $firstBatch->getRemainingQuantity());
		self::assertSame('1.0000', $secondBatch->getRemainingQuantity());
		self::assertCount(2, $movements);
		self::assertSame('9.0000', $movements[0]->getUnitCost());
		self::assertSame('9.0000', $movements[1]->getUnitCost());
	}

	public function testOutLineCreatesSyntheticOpeningBatchForLegacyStock(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '5.0000', '6.0000');
		$document = $this->document($store)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '2.0000'));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);

		$this->inventoryPostingService->post($document);
		$movement = $document->getLines()->first()->getStockMovements()->first();
		$batch = $movement->getWarehouseStockBatch();

		self::assertInstanceOf(WarehouseStockBatch::class, $batch);
		self::assertSame('5.0000', $batch->getInitialQuantity());
		self::assertSame('3.0000', $batch->getRemainingQuantity());
		self::assertSame('6.0000', $batch->getUnitCost());
		self::assertSame($batch, $movement->getWarehouseStockBatch());
		self::assertSame('3.0000', $warehouseStock->getQuantityOnHand());
	}

	public function testPostBlocksNegativeStock(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '5.0000', '2.0000');
		$document = $this->document($store)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '6.0000'));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);
		$this->statusHistoryRecorder->expects($this->never())->method('recordChange');

		$this->expectException(StockOperationException::class);

		$this->inventoryPostingService->post($document);
	}

	public function testCancelPostedDocumentCreatesPostedReversalAndRestoresStock(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '2.0000', '5.0000');
		$document = $this->document($store)
			->setStatus(InventoryDocumentStatus::POSTED)
			->setPostedAt(new \DateTimeImmutable())
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '2.0000', '5.0000'));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);
		$this->statusHistoryRecorder->expects($this->exactly(2))->method('recordChange');

		$reversal = $this->inventoryPostingService->cancel($document);
		$reversalLine = $reversal?->getLines()->first();

		self::assertInstanceOf(InventoryDocument::class, $reversal);
		self::assertSame(InventoryDocumentStatus::CANCELED, $document->getStatus());
		self::assertSame(InventoryDocumentStatus::POSTED, $reversal->getStatus());
		self::assertSame(InventoryDocumentType::REVERSAL, $reversal->getType());
		self::assertSame($document, $reversal->getReversedDocument());
		self::assertSame(InventoryDirection::OUT, $reversalLine->getDirection());
		self::assertSame('0.0000', $warehouseStock->getQuantityOnHand());
		self::assertInstanceOf(WarehouseStockBatch::class, $reversalLine->getStockMovements()->first()->getWarehouseStockBatch());
	}

	public function testServiceProductLineDoesNotCreateStockMovement(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::SERVICE);
		$document = $this->document($store)
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '3.0000', '4.0000'));

		$this->warehouseStockService->expects($this->never())->method('findOrCreate');

		$this->inventoryPostingService->post($document);
		$line = $document->getLines()->first();

		self::assertSame(InventoryDocumentStatus::POSTED, $document->getStatus());
		self::assertCount(0, $line->getStockMovements());
		self::assertNull($line->getWarehouseStock());
	}

	public function testDocumentTypeDirectionMismatchIsBlocked(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$document = $this->document($store)
			->setType(InventoryDocumentType::PURCHASE_RECEIPT)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '3.0000', '4.0000'));

		$this->warehouseStockService->expects($this->never())->method('findOrCreate');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Inventory document type "purchase_receipt" requires "in" line direction.');

		$this->inventoryPostingService->post($document);
	}

	public function testPurchaseReceiptUpdatesEntryProgressAndPurchaseStatus(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$purchase = (new Purchase())
			->setStore($store)
			->setNumber('PO-' . uniqid())
			->setStatus(PurchaseStatus::ORDERED);
		$purchaseEntry = (new PurchaseEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity('5.0000')
			->setUnitCost('4.0000')
			->setUnitCostBase('4.0000')
			->setTotalCost('20.0000')
			->setTotalCostBase('20.0000');
		$purchase->addPurchaseEntry($purchaseEntry);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '0.0000', '0.0000');
		$document = $this->document($store)
			->setType(InventoryDocumentType::PURCHASE_RECEIPT)
			->setPurchase($purchase)
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '5.0000', '4.0000')
				->setPurchaseEntry($purchaseEntry));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);

		$this->inventoryPostingService->post($document);

		self::assertSame('5.0000', $purchaseEntry->getReceivedQuantity());
		self::assertSame('0.0000', $purchaseEntry->getReturnedQuantity());
		self::assertSame(PurchaseStatus::RECEIVED, $purchase->getStatus());
	}

	public function testOrderShipmentUpdatesEntryProgressAndOrderStatus(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$order = (new Order())
			->setStore($store)
			->setNumber('SO-' . uniqid())
			->setStatus(OrderStatus::CONFIRMED);
		$orderEntry = (new OrderEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity('2.0000')
			->setUnitPrice('10.0000')
			->setUnitPriceBase('10.0000')
			->setTotalPrice('20.0000')
			->setTotalPriceBase('20.0000')
			->setProductNameSnapshot('Inventory product')
			->setProductCodeSnapshot('inventory-product')
			->setUnitCodeSnapshot('pc')
			->setUnitNameSnapshot('Piece');
		$order->addOrderEntry($orderEntry);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '2.0000', '6.0000');
		$document = $this->document($store)
			->setType(InventoryDocumentType::SALE_SHIPMENT)
			->setOrder($order)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '2.0000', '10.0000')
				->setOrderEntry($orderEntry));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);
		$this->stockReservationService->expects($this->once())
			->method('completeForOrderEntry')
			->with($orderEntry, '2.0000', false);
		$this->orderHistoryRecorder->expects($this->once())
			->method('recordStatusChanged')
			->with($order, 'sync_progress', 'confirmed', 'shipped', $this->anything());

		$this->inventoryPostingService->post($document);

		self::assertSame('2.0000', $orderEntry->getShippedQuantity());
		self::assertSame('0.0000', $orderEntry->getReturnedQuantity());
		self::assertSame(OrderStatus::SHIPPED, $order->getStatus());
		self::assertSame('6.0000', $document->getLines()->first()->getStockMovements()->first()->getUnitCost());
	}

	public function testCancelPostedSaleShipmentRecordsOrderStatusDriftBackToReadyToShip(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$order = (new Order())
			->setStore($store)
			->setNumber('SO-' . uniqid())
			->setStatus(OrderStatus::CONFIRMED);
		$orderEntry = (new OrderEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity('2.0000')
			->setUnitPrice('10.0000')
			->setUnitPriceBase('10.0000')
			->setTotalPrice('20.0000')
			->setTotalPriceBase('20.0000')
			->setProductNameSnapshot('Inventory product')
			->setProductCodeSnapshot('inventory-product')
			->setUnitCodeSnapshot('pc')
			->setUnitNameSnapshot('Piece');
		$order->addOrderEntry($orderEntry);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '2.0000', '6.0000');
		$document = $this->document($store)
			->setType(InventoryDocumentType::SALE_SHIPMENT)
			->setOrder($order)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '2.0000', '10.0000')
				->setOrderEntry($orderEntry));
		$historyCalls = [];

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);
		$this->warehouseStockRepository->method('findOneByProductAndWarehouse')->willReturn($warehouseStock);
		$this->orderHistoryRecorder->expects($this->exactly(2))
			->method('recordStatusChanged')
			->willReturnCallback(static function (Order $orderArg, string $transitionKey, string $fromStatus, string $toStatus) use ($order, &$historyCalls): void {
				self::assertSame($order, $orderArg);
				self::assertSame('sync_progress', $transitionKey);
				$historyCalls[] = [$fromStatus, $toStatus];
			});

		$this->inventoryPostingService->post($document);
		$this->inventoryPostingService->cancel($document);

		self::assertSame([
			['confirmed', 'shipped'],
			['shipped', 'ready_to_ship'],
		], $historyCalls);
		self::assertSame(OrderStatus::READY_TO_SHIP, $order->getStatus());
		self::assertSame('0.0000', $orderEntry->getShippedQuantity());
		self::assertSame('2.0000', $warehouseStock->getQuantityOnHand());
	}

	public function testDirectReversalPostingIsBlocked(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$document = $this->document($store)
			->setStatus(InventoryDocumentStatus::POSTED)
			->setPostedAt(new \DateTimeImmutable())
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '2.0000', '5.0000'));
		$reversal = $this->inventoryPostingService->createReversal($document);

		$this->warehouseStockService->expects($this->never())->method('findOrCreate');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Reversal inventory documents can only be posted through cancel flow.');

		$this->inventoryPostingService->post($reversal);
	}

	public function testTransferMovesBalancedPairWithSourceCostSnapshot(): void
	{
		[$store, $sourceWarehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$destinationWarehouse = (new Warehouse())
			->setName('Destination warehouse')
			->setStore($store);
		$sourceStock = $this->warehouseStock($sourceWarehouse, $product, '5.0000', '7.0000');
		$destinationStock = $this->warehouseStock($destinationWarehouse, $product, '1.0000', '2.0000');
		$document = $this->document($store)
			->setType(InventoryDocumentType::TRANSFER)
			->setReason($this->reason($store, InventoryReasonType::TRANSFER))
			->addLine($this->line($product, $sourceWarehouse, InventoryDirection::OUT, '2.0000'))
			->addLine($this->line($product, $destinationWarehouse, InventoryDirection::IN, '2.0000'));

		$this->warehouseStockService->method('findOrCreate')
			->willReturnCallback(static fn (Warehouse $warehouseArg, Product $productArg): WarehouseStock => $warehouseArg === $sourceWarehouse ? $sourceStock : $destinationStock);

		$this->inventoryPostingService->post($document);

		$outLine = $document->getLines()->first();
		$inLine = $document->getLines()->last();

		self::assertSame('3.0000', $sourceStock->getQuantityOnHand());
		self::assertSame('3.0000', $destinationStock->getQuantityOnHand());
		self::assertSame('5.3333', $destinationStock->getAverageCost());
		self::assertSame('7.0000', $outLine->getStockMovements()->first()->getUnitCost());
		self::assertSame('7.0000', $inLine->getStockMovements()->first()->getUnitCost());
	}

	public function testTransferRequiresBalancedPair(): void
	{
		[$store, $sourceWarehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$destinationWarehouse = (new Warehouse())
			->setName('Destination warehouse')
			->setStore($store);
		$document = $this->document($store)
			->setType(InventoryDocumentType::TRANSFER)
			->setReason($this->reason($store, InventoryReasonType::TRANSFER))
			->addLine($this->line($product, $sourceWarehouse, InventoryDirection::OUT, '2.0000'))
			->addLine($this->line($product, $destinationWarehouse, InventoryDirection::IN, '1.0000'));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Transfer inventory document OUT and IN quantities must match.');

		$this->inventoryPostingService->post($document);
	}

	public function testCustomerReturnQuantityCannotExceedShippedQuantity(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$order = (new Order())
			->setStore($store)
			->setNumber('SO-' . uniqid())
			->setStatus(OrderStatus::SHIPPED);
		$orderEntry = (new OrderEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity('5.0000')
			->setShippedQuantity('2.0000')
			->setReturnedQuantity('1.0000');
		$order->addOrderEntry($orderEntry);
		$document = $this->document($store)
			->setType(InventoryDocumentType::CUSTOMER_RETURN)
			->setReason($this->reason($store, InventoryReasonType::RETURN))
			->setOrder($order)
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '2.0000')
				->setOrderEntry($orderEntry));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Customer return quantity cannot exceed shipped quantity that has not already been returned.');

		$this->inventoryPostingService->post($document);
	}

	public function testSupplierReturnQuantityCannotExceedReceivedQuantity(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$purchase = (new Purchase())
			->setStore($store)
			->setNumber('PO-' . uniqid())
			->setStatus(PurchaseStatus::RECEIVED);
		$purchaseEntry = (new PurchaseEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity('5.0000')
			->setReceivedQuantity('2.0000')
			->setReturnedQuantity('1.0000');
		$purchase->addPurchaseEntry($purchaseEntry);
		$document = $this->document($store)
			->setType(InventoryDocumentType::SUPPLIER_RETURN)
			->setReason($this->reason($store, InventoryReasonType::RETURN))
			->setPurchase($purchase)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '2.0000')
				->setPurchaseEntry($purchaseEntry));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Supplier return quantity cannot exceed received quantity that has not already been returned.');

		$this->inventoryPostingService->post($document);
	}

	public function testWriteOffRequiresInventoryReason(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$document = $this->document($store)
			->setType(InventoryDocumentType::WRITE_OFF)
			->setReason(null)
			->addLine($this->line($product, $warehouse, InventoryDirection::OUT, '1.0000'));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Inventory document type "write_off" requires an inventory reason.');

		$this->inventoryPostingService->post($document);
	}

	public function testStockAdjustmentInLineRequiresExplicitCost(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$document = $this->document($store)
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '1.0000'));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Stock adjustment IN lines require an explicit unit cost.');

		$this->inventoryPostingService->post($document);
	}

	public function testCancelPostedPurchaseReceiptDowngradesProgressAndStatus(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$purchase = (new Purchase())
			->setStore($store)
			->setNumber('PO-' . uniqid())
			->setStatus(PurchaseStatus::ORDERED);
		$purchaseEntry = (new PurchaseEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity('5.0000')
			->setUnitCost('4.0000')
			->setUnitCostBase('4.0000')
			->setTotalCost('20.0000')
			->setTotalCostBase('20.0000');
		$purchase->addPurchaseEntry($purchaseEntry);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '0.0000', '0.0000');
		$document = $this->document($store)
			->setType(InventoryDocumentType::PURCHASE_RECEIPT)
			->setPurchase($purchase)
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '5.0000', '4.0000')
				->setPurchaseEntry($purchaseEntry));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);

		$this->inventoryPostingService->post($document);
		$originalBatch = $document->getLines()->first()->getStockMovements()->first()->getWarehouseStockBatch();
		$reversal = $this->inventoryPostingService->cancel($document);
		$reversalLine = $reversal instanceof InventoryDocument ? $reversal->getLines()->first() : null;

		self::assertSame('0.0000', $purchaseEntry->getReceivedQuantity());
		self::assertSame(PurchaseStatus::ORDERED, $purchase->getStatus());
		self::assertSame('0.0000', $warehouseStock->getQuantityOnHand());
		self::assertInstanceOf(WarehouseStockBatch::class, $originalBatch);
		self::assertSame('0.0000', $originalBatch->getRemainingQuantity());
		self::assertInstanceOf(InventoryDocumentLine::class, $reversalLine);
		self::assertSame($originalBatch, $reversalLine->getStockMovements()->first()->getWarehouseStockBatch());
	}

	public function testProductionDocumentUpdatesCompletedQuantity(): void
	{
		[$store, $warehouse, $output] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$output->setCanBeManufactured(true);
		$material = (new Product())
			->setStore($store)
			->setProductKind(ProductKindEnum::MATERIAL)
			->setName('Production material')
			->setCode('production-material-' . uniqid())
			->setCanBeSold(false)
			->setCanBePurchased(true)
			->setCanBeManufactured(false);
		$outputStock = $this->warehouseStock($warehouse, $output, '0.0000', '0.0000');
		$materialStock = $this->warehouseStock($warehouse, $material, '10.0000', '2.0000');
		$productionOrder = (new ProductionOrder())
			->setStore($store)
			->setProduct($output)
			->setWarehouse($warehouse)
			->setPlannedQuantity('3.0000');
		$document = $this->document($store)
			->setType(InventoryDocumentType::PRODUCTION)
			->setProductionOrder($productionOrder)
			->addLine($this->line($material, $warehouse, InventoryDirection::OUT, '6.0000'))
			->addLine($this->line($output, $warehouse, InventoryDirection::IN, '3.0000', '4.0000'));

		$this->warehouseStockService->method('findOrCreate')
			->willReturnCallback(static fn (Warehouse $warehouseArg, Product $productArg): WarehouseStock => $productArg === $material ? $materialStock : $outputStock);

		$this->inventoryPostingService->post($document);

		self::assertSame('3.0000', $productionOrder->getCompletedQuantity());
		self::assertSame('4.0000', $outputStock->getAverageCost());
		self::assertSame('4.0000', $materialStock->getQuantityOnHand());
	}

	public function testPurchaseReceiptAutoFillsBatchSalePriceFromMarkup(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$store->setDefaultMarkupPercent('50.0000');
		$purchase = (new Purchase())
			->setStore($store)
			->setNumber('PO-' . uniqid())
			->setStatus(PurchaseStatus::ORDERED);
		$purchaseEntry = (new PurchaseEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity('5.0000')
			->setUnitCost('4.0000')
			->setUnitCostBase('4.0000');
		$purchase->addPurchaseEntry($purchaseEntry);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '0.0000', '0.0000');
		$document = $this->document($store)
			->setType(InventoryDocumentType::PURCHASE_RECEIPT)
			->setPurchase($purchase)
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '5.0000', '4.0000')
				->setPurchaseEntry($purchaseEntry));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);
		$this->autoCatalogPriceUpdater->expects($this->once())
			->method('updateForPostedDocument')
			->with($document);

		$this->inventoryPostingService->post($document);

		$batch = $document->getLines()->first()->getStockMovements()->first()->getWarehouseStockBatch();
		self::assertInstanceOf(WarehouseStockBatch::class, $batch);
		self::assertSame('6.0000', $batch->getSalePrice());
	}

	public function testPurchaseReceiptKeepsManualSalePrice(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$store->setDefaultMarkupPercent('50.0000');
		$purchase = (new Purchase())
			->setStore($store)
			->setNumber('PO-' . uniqid())
			->setStatus(PurchaseStatus::ORDERED);
		$purchaseEntry = (new PurchaseEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity('5.0000')
			->setUnitCost('4.0000')
			->setUnitCostBase('4.0000')
			->setSalePrice('9.9900')
			->setSalePriceBase('9.9900');
		$purchase->addPurchaseEntry($purchaseEntry);
		$warehouseStock = $this->warehouseStock($warehouse, $product, '0.0000', '0.0000');
		$document = $this->document($store)
			->setType(InventoryDocumentType::PURCHASE_RECEIPT)
			->setPurchase($purchase)
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '5.0000', '4.0000')
				->setPurchaseEntry($purchaseEntry));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);

		$this->inventoryPostingService->post($document);

		$batch = $document->getLines()->first()->getStockMovements()->first()->getWarehouseStockBatch();
		self::assertInstanceOf(WarehouseStockBatch::class, $batch);
		self::assertSame('9.9900', $batch->getSalePrice());
	}

	public function testStockAdjustmentDoesNotAutoFillBatchSalePrice(): void
	{
		[$store, $warehouse, $product] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$store->setDefaultMarkupPercent('50.0000');
		$warehouseStock = $this->warehouseStock($warehouse, $product, '0.0000', '0.0000');
		$document = $this->document($store)
			->addLine($this->line($product, $warehouse, InventoryDirection::IN, '5.0000', '4.0000'));

		$this->warehouseStockService->method('findOrCreate')->willReturn($warehouseStock);

		$this->inventoryPostingService->post($document);

		$batch = $document->getLines()->first()->getStockMovements()->first()->getWarehouseStockBatch();
		self::assertInstanceOf(WarehouseStockBatch::class, $batch);
		self::assertNull($batch->getSalePrice());
	}

	public function testProductionInCostEqualsConsumedMaterialCost(): void
	{
		[$store, $warehouse, $output] = $this->storeWarehouseAndProduct(ProductKindEnum::FINISHED_PRODUCT);
		$output->setCanBeManufactured(true);
		$store->setDefaultMarkupPercent('100.0000');
		$material = (new Product())
			->setStore($store)
			->setProductKind(ProductKindEnum::MATERIAL)
			->setName('Production material')
			->setCode('production-material-' . uniqid())
			->setCanBeSold(false)
			->setCanBePurchased(true)
			->setCanBeManufactured(false);
		$outputStock = $this->warehouseStock($warehouse, $output, '0.0000', '0.0000');
		$materialStock = $this->warehouseStock($warehouse, $material, '10.0000', '3.0000');
		$productionOrder = (new ProductionOrder())
			->setStore($store)
			->setProduct($output)
			->setWarehouse($warehouse)
			->setPlannedQuantity('2.0000');
		// IN line intentionally has no unit price: produced cost must come from consumed materials.
		$document = $this->document($store)
			->setType(InventoryDocumentType::PRODUCTION)
			->setProductionOrder($productionOrder)
			->addLine($this->line($material, $warehouse, InventoryDirection::OUT, '4.0000'))
			->addLine($this->line($output, $warehouse, InventoryDirection::IN, '2.0000'));

		$this->warehouseStockService->method('findOrCreate')
			->willReturnCallback(static fn (Warehouse $warehouseArg, Product $productArg): WarehouseStock => $productArg === $material ? $materialStock : $outputStock);

		$this->inventoryPostingService->post($document);

		// 4 units of material at 3.00 = 12.00 for 2 produced units = 6.00 each.
		self::assertSame('6.0000', $outputStock->getAverageCost());
		$inLine = $document->getLines()->last();
		$batch = $inLine->getStockMovements()->first()->getWarehouseStockBatch();
		self::assertInstanceOf(WarehouseStockBatch::class, $batch);
		self::assertSame('6.0000', $batch->getUnitCost());
		self::assertSame('12.0000', $batch->getSalePrice());
	}

	/**
	 * @return array{Store, Warehouse, Product}
	 */
	private function storeWarehouseAndProduct(ProductKindEnum $productKind): array
	{
		$store = (new Store())
			->setName('Inventory store')
			->setSlug('inventory-store-' . uniqid())
			->setPhone('+380000000000')
			->setEmail('inventory-' . uniqid() . '@example.com');
		$warehouse = (new Warehouse())
			->setName('Inventory warehouse')
			->setStore($store);
		$product = (new Product())
			->setStore($store)
			->setProductKind($productKind)
			->setName('Inventory product')
			->setCode('inventory-product-' . uniqid())
			->setCanBeSold(true)
			->setCanBePurchased(true)
			->setCanBeManufactured(false);

		return [$store, $warehouse, $product];
	}

	private function warehouseStock(Warehouse $warehouse, Product $product, string $quantityOnHand, string $averageCost): WarehouseStock
	{
		return (new WarehouseStock())
			->setWarehouse($warehouse)
			->setProduct($product)
			->setQuantityOnHand($quantityOnHand)
			->setAverageCost($averageCost);
	}

	private function batch(WarehouseStock $warehouseStock, string $quantity, string $unitCost, string $receivedAt): WarehouseStockBatch
	{
		$batch = (new WarehouseStockBatch())
			->setWarehouseStock($warehouseStock)
			->setInitialQuantity($quantity)
			->setRemainingQuantity($quantity)
			->setUnitCost($unitCost)
			->setReceivedAt(new \DateTimeImmutable($receivedAt));

		$warehouseStock->addWarehouseStockBatch($batch);

		return $batch;
	}

	private function document(Store $store): InventoryDocument
	{
		return (new InventoryDocument())
			->setStore($store)
			->setNumber('INV-' . uniqid())
			->setType(InventoryDocumentType::STOCK_ADJUSTMENT)
			->setReason($this->reason($store, InventoryReasonType::STOCK_ADJUSTMENT));
	}

	private function reason(Store $store, InventoryReasonType $type): InventoryReason
	{
		return (new InventoryReason())
			->setStore($store)
			->setName($type->value . '-' . uniqid())
			->setType($type);
	}

	private function line(
		Product $product,
		Warehouse $warehouse,
		InventoryDirection $direction,
		string $quantity,
		?string $unitPriceBase = null,
	): InventoryDocumentLine {
		return (new InventoryDocumentLine())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setDirection($direction)
			->setQuantity($quantity)
			->setUnitPriceBase($unitPriceBase);
	}

	private function assignId(object $entity, int $id): void
	{
		$property = new \ReflectionProperty($entity, 'id');
		$property->setValue($entity, $id);
	}
}
