<?php

namespace App\Service\Pricing;

use App\Entity\InventoryDocument;
use App\Entity\Product;
use App\Entity\ProductPrice;
use App\Entity\StockMovement;
use App\Enum\InventoryDirection;
use App\Enum\InventoryDocumentType;
use App\Enum\ProductPriceTypeEnum;
use App\Manager\ProductPriceManager;
use App\Repository\ProductPriceRepository;
use DateTimeImmutable;

/**
 * Creates automatic REGULAR catalog prices from the cost of just-posted purchase receipt
 * or production documents. Prices are written in Store.baseCurrency only. Document
 * cancellation does not roll prices back: prices are history, the next receipt sets a new one.
 */
class AutoCatalogPriceUpdater
{
	public function __construct(
		private readonly ProductPriceManager $productPriceManager,
		private readonly ProductPriceRepository $productPriceRepository,
		private readonly MarkupPricingService $markupPricingService,
	)
	{
	}

	public function updateForPostedDocument(InventoryDocument $document): void
	{
		if (!in_array($document->getType(), [InventoryDocumentType::PURCHASE_RECEIPT, InventoryDocumentType::PRODUCTION], true)) {
			return;
		}

		if (!$document->getStore()?->getBaseCurrency()) {
			return;
		}

		foreach ($this->incomingCostsByProduct($document) as [$product, $unitCostBase]) {
			$this->updateProductPrice($document, $product, $unitCostBase);
		}
	}

	/**
	 * Weighted base-currency cost of received quantities per product, taken from the
	 * stock movements created while posting the document's IN lines.
	 *
	 * @return list<array{Product, string}>
	 */
	private function incomingCostsByProduct(InventoryDocument $document): array
	{
		$totals = [];

		foreach ($document->getLines() as $line) {
			if ($line->getDirection() !== InventoryDirection::IN) {
				continue;
			}

			$product = $line->getProduct();

			if (!$product instanceof Product || $product->getId() === null) {
				continue;
			}

			foreach ($line->getStockMovements() as $movement) {
				if (!$movement instanceof StockMovement) {
					continue;
				}

				$quantity = (float) $movement->getQuantityChange();

				if ($quantity <= 0.00005) {
					continue;
				}

				$productId = $product->getId();
				$totals[$productId] ??= ['product' => $product, 'quantity' => 0.0, 'total' => 0.0];
				$totals[$productId]['quantity'] += $quantity;
				$totals[$productId]['total'] += $quantity * (float) $movement->getUnitCost();
			}
		}

		$costs = [];

		foreach ($totals as $row) {
			if ($row['quantity'] > 0.00005) {
				$costs[] = [$row['product'], number_format($row['total'] / $row['quantity'], 4, '.', '')];
			}
		}

		return $costs;
	}

	private function updateProductPrice(InventoryDocument $document, Product $product, string $unitCostBase): void
	{
		$salePrice = $this->markupPricingService->calculateSalePrice($unitCostBase, $product);

		if ($salePrice === null) {
			return;
		}

		$store = $document->getStore();
		$baseCurrency = $store->getBaseCurrency();
		$validFrom = $document->getPostedAt() ?? new DateTimeImmutable();

		$currentPrice = $this->productPriceRepository->findCurrentRegularPrice($product, $baseCurrency, $validFrom);

		if ($currentPrice?->getPrice() !== null && (float) $currentPrice->getPrice() === (float) $salePrice) {
			return;
		}

		$productPrice = (new ProductPrice())
			->setProduct($product)
			->setStore($store)
			->setCurrency($baseCurrency)
			->setType(ProductPriceTypeEnum::REGULAR)
			->setPrice($salePrice)
			->setValidFrom($validFrom)
			->setCreatedBy($document->getPostedBy())
			->setComment(sprintf(
				'Auto price from %s (cost %s + %s%%)',
				$document->getNumber(),
				$unitCostBase,
				$this->markupPricingService->resolveMarkupPercent($product),
			));

		// Same-timestamp or future-dated manual prices block the auto update; never fail the posting.
		if ($this->productPriceRepository->hasBlockingPriceForNewStart($productPrice)) {
			return;
		}

		$this->productPriceManager->saveWithTimeline($productPrice, auto: true);
	}
}
