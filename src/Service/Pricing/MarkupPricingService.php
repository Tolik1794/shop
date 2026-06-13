<?php

namespace App\Service\Pricing;

use App\Entity\Category;
use App\Entity\Product;

/**
 * Calculates automatic sale prices from a base-currency cost and markup settings.
 *
 * Markup resolution order: nearest category markupPercent up the category chain,
 * then Store.defaultMarkupPercent. When nothing is configured, auto pricing is off.
 */
class MarkupPricingService
{
	private const string DEFAULT_ROUNDING_STEP = '0.01';

	public function resolveMarkupPercent(Product $product): ?string
	{
		$category = $product->getCategory();

		while ($category instanceof Category) {
			if ($category->getMarkupPercent() !== null) {
				return $category->getMarkupPercent();
			}

			$category = $category->getParent();
		}

		return $product->getStore()?->getDefaultMarkupPercent();
	}

	public function calculateSalePrice(string $unitCostBase, Product $product): ?string
	{
		if (!$product->isAutoPricing()) {
			return null;
		}

		return $this->priceFromCost($unitCostBase, $product);
	}

	/**
	 * Computes cost + markup regardless of the product autoPricing flag.
	 * Used by explicit, user-requested recalculations.
	 */
	public function priceFromCost(string $unitCostBase, Product $product): ?string
	{
		$cost = (float)$unitCostBase;

		if ($cost <= 0) {
			return null;
		}

		$markupPercent = $this->resolveMarkupPercent($product);

		if ($markupPercent === null) {
			return null;
		}

		$price = $cost * (1 + (float)$markupPercent / 100);

		$step = (float)($product->getStore()?->getAutoPriceRoundingStep() ?? self::DEFAULT_ROUNDING_STEP);

		if ($step <= 0) {
			$step = (float)self::DEFAULT_ROUNDING_STEP;
		}

		$price = round($price / $step) * $step;

		return number_format($price, 4, '.', '');
	}
}
