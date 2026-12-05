<?php

namespace App\Service\Inventory;

use App\Entity\InventoryDocument;
use App\Entity\InventoryDocumentLine;
use App\Entity\InventoryReason;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\User\User;
use App\Entity\Warehouse;
use App\Enum\InventoryDirection;
use App\Enum\InventoryDocumentStatus;
use App\Enum\InventoryDocumentType;
use App\Exception\ConcurrencyConflictException;
use App\Repository\WarehouseStockRepository;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\InventoryPostingService;
use Doctrine\ORM\EntityManagerInterface;

class WriteOffAdjustmentUseCase
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly InventoryPostingService $inventoryPostingService,
		private readonly ConcurrencyGuard $concurrencyGuard,
		private readonly WarehouseStockRepository $warehouseStockRepository,
	)
	{
	}

	public function createWriteOffDraft(
		Store $store,
		Product $product,
		Warehouse $warehouse,
		string $quantity,
		InventoryReason $reason,
		?string $number = null,
		?User $actor = null,
	): InventoryDocument
	{
		return $this->createDraft(
			$store,
			InventoryDocumentType::WRITE_OFF,
			$reason,
			[
				$this->line($product, $warehouse, InventoryDirection::OUT, $quantity, null),
			],
			$number ?? $this->number('WOF'),
			$actor,
		);
	}

	public function editableWriteOffLine(InventoryDocument $document, User $actor): ?InventoryDocumentLine
	{
		if ($document->getType() !== InventoryDocumentType::WRITE_OFF
			|| $document->getStatus() !== InventoryDocumentStatus::DRAFT
			|| $actor->getId() === null
			|| $document->getCreatedBy()?->getId() !== $actor->getId()
			|| $document->getLines()->count() !== 1
		) {
			return null;
		}

		$line = $document->getLines()->first();
		$storeId = $document->getStore()?->getId();

		return $storeId !== null
			&& $line->getDirection() === InventoryDirection::OUT
			&& $line->getProduct()?->getStore()?->getId() === $storeId
			&& $line->getWarehouse()?->getStore()?->getId() === $storeId
			? $line
			: null;
	}

	public function availableQuantity(InventoryDocumentLine $line): string
	{
		$stock = $this->warehouseStockRepository->findOneByProductAndWarehouse($line->getProduct(), $line->getWarehouse());

		return bcsub($stock?->getQuantityOnHand() ?? '0', $stock?->getReservedQuantity() ?? '0', 4);
	}

	public function updateWriteOffQuantity(InventoryDocument $document, User $actor, string $quantity, mixed $version): void
	{
		$this->entityManager->wrapInTransaction(function () use ($document, $actor, $quantity, $version): void {
			$this->concurrencyGuard->lock($document);
			$this->concurrencyGuard->assertSubmittedVersion($document, $version);

			$line = $this->editableWriteOffLine($document, $actor);
			if ($line === null) {
				throw new ConcurrencyConflictException();
			}

			$line->setQuantity($quantity);
			$document->setUpdatedAt(new \DateTimeImmutable())->setUpdatedBy($actor);
		});
	}

	/**
	 * @param list<array{product: Product, warehouse: Warehouse, direction: InventoryDirection, quantity: string, unitCost?: string|null}> $lines
	 */
	public function createStockAdjustmentDraft(
		Store $store,
		InventoryReason $reason,
		array $lines,
		?string $number = null,
	): InventoryDocument
	{
		$documentLines = [];

		foreach ($lines as $line) {
			$documentLines[] = $this->line(
				$line['product'],
				$line['warehouse'],
				$line['direction'],
				$line['quantity'],
				$line['unitCost'] ?? null,
			);
		}

		return $this->createDraft($store, InventoryDocumentType::STOCK_ADJUSTMENT, $reason, $documentLines, $number ?? $this->number('ADJ'));
	}

	public function createAndPost(InventoryDocument $document): InventoryDocument
	{
		$this->inventoryPostingService->post($document);

		return $document;
	}

	/**
	 * @param list<InventoryDocumentLine> $lines
	 */
	private function createDraft(
		Store $store,
		InventoryDocumentType $type,
		InventoryReason $reason,
		array $lines,
		string $number,
		?User $actor = null,
	): InventoryDocument
	{
		$document = (new InventoryDocument())
			->setStore($store)
			->setNumber($number)
			->setType($type)
			->setCreatedBy($actor)
			->setReason($reason);

		foreach ($lines as $line) {
			$document->addLine($line);
		}

		$this->entityManager->persist($document);
		$this->entityManager->flush();

		return $document;
	}

	private function line(
		Product $product,
		Warehouse $warehouse,
		InventoryDirection $direction,
		string $quantity,
		?string $unitCost,
	): InventoryDocumentLine
	{
		$line = (new InventoryDocumentLine())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setDirection($direction)
			->setQuantity($quantity);

		if ($unitCost !== null) {
			$line->setUnitPriceBase($unitCost);
		}

		return $line;
	}

	private function number(string $prefix): string
	{
		return sprintf('%s-%s', $prefix, (new \DateTimeImmutable())->format('YmdHis'));
	}
}
