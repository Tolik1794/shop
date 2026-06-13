<?php

namespace App\Service\Pricing;

use App\Entity\Product;
use App\Entity\ProductionRecipeItem;
use App\Enum\ActiveStatusEnum;
use App\Repository\ProductionRecipeRepository;
use App\Repository\WarehouseStockRepository;

/**
 * Calculates a suggested sale price for a manufactured product from the cost of
 * its default production recipe components.
 *
 * Anti-double-markup rule: components are valued at COST (store-weighted average),
 * never at their own sale prices, and the finished product markup is applied
 * exactly once on top of the component cost total.
 */
class RecipePriceCalculator
{
	public function __construct(
		private readonly ProductionRecipeRepository $productionRecipeRepository,
		private readonly WarehouseStockRepository $warehouseStockRepository,
		private readonly MarkupPricingService $markupPricingService,
	)
	{
	}

	public function calculate(Product $product): RecipePriceResult
	{
		$recipe = $this->productionRecipeRepository->findDefaultForProduct($product);

		if ($recipe === null || $recipe->getStatus() !== ActiveStatusEnum::ACTIVE) {
			return RecipePriceResult::noRecipe();
		}

		$components = [];
		$costBase = 0.0;
		$allCostsKnown = true;

		foreach ($recipe->getItems() as $item) {
			if (!$item instanceof ProductionRecipeItem || !$item->getMaterial() instanceof Product) {
				continue;
			}

			$material = $item->getMaterial();
			$quantity = (float) $item->getQuantity() * (1 + (float) $item->getWastePercent() / 100);
			$unitCost = $this->warehouseStockRepository->getStoreAverageCost($material);
			$costKnown = $unitCost !== null && (float) $unitCost > 0;

			$lineTotal = $costKnown ? $quantity * (float) $unitCost : null;

			if ($costKnown) {
				$costBase += $lineTotal;
			} else {
				$allCostsKnown = false;
			}

			$components[] = new RecipePriceComponent(
				name: (string) $material->getName(),
				code: $material->getCode(),
				quantity: $this->formatNumber($quantity),
				unitCost: $costKnown ? $this->formatNumber((float) $unitCost) : null,
				lineTotal: $lineTotal !== null ? $this->formatNumber($lineTotal) : null,
				costKnown: $costKnown,
			);
		}

		$costBaseFormatted = $this->formatNumber($costBase);

		return new RecipePriceResult(
			hasRecipe: true,
			recipeName: $recipe->getName(),
			components: $components,
			costBase: $costBaseFormatted,
			markupPercent: $this->markupPricingService->resolveMarkupPercent($product),
			price: $allCostsKnown ? $this->markupPricingService->priceFromCost($costBaseFormatted, $product) : null,
		);
	}

	private function formatNumber(float $value): string
	{
		return number_format($value, 4, '.', '');
	}
}
