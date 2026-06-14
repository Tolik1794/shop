<?php

namespace App\Service\Delivery\Measurement;

use App\Entity\Product;

/**
 * Derives shipping weight and volume from a product's physical parameters.
 * Volume is computed from dimensions (cm): L·W·H / 1000 = liters.
 */
class ProductMeasurementCalculator
{
	public function weightKg(Product $product): ?string
	{
		$weight = $product->getWeight();

		return $weight === null || $weight === '' ? null : $weight;
	}

	public function volumeLiters(Product $product): ?string
	{
		$length = $product->getLengthCm();
		$width = $product->getWidthCm();
		$height = $product->getHeightCm();

		if ($length === null || $width === null || $height === null) {
			return null;
		}

		$liters = ((float) $length * (float) $width * (float) $height) / 1000.0;

		return number_format($liters, 3, '.', '');
	}

	public function hasWeight(Product $product): bool
	{
		return $this->weightKg($product) !== null;
	}

	public function hasVolume(Product $product): bool
	{
		return $this->volumeLiters($product) !== null;
	}
}
