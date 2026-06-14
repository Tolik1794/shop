<?php

namespace App\Service\Delivery\Measurement;

use App\Entity\OrderEntry;

/**
 * Sums product weight and volume across order entries (quantity-weighted) to
 * produce the order's total shipping measurement used for carrier capacity
 * filtering. Products with incomplete parameters are reported, not guessed.
 */
class OrderMeasurementCalculator
{
	public function __construct(private readonly ProductMeasurementCalculator $productMeasurement)
	{
	}

	/**
	 * @param iterable<OrderEntry> $entries
	 */
	public function calculate(iterable $entries): OrderMeasurement
	{
		$weight = 0.0;
		$volume = 0.0;
		$missing = [];
		$missingIds = [];

		foreach ($entries as $entry) {
			$product = $entry->getProduct();

			if ($product === null) {
				continue;
			}

			$quantity = (float) ($entry->getQuantity() ?? '0');
			$productWeight = $this->productMeasurement->weightKg($product);
			$productVolume = $this->productMeasurement->volumeLiters($product);

			if ($productWeight === null || $productVolume === null) {
				$id = $product->getId();
				if ($id === null || !in_array($id, $missingIds, true)) {
					$missing[] = $product;
					$missingIds[] = $id;
				}
			}

			if ($productWeight !== null) {
				$weight += (float) $productWeight * $quantity;
			}

			if ($productVolume !== null) {
				$volume += (float) $productVolume * $quantity;
			}
		}

		return new OrderMeasurement(
			number_format($weight, 3, '.', ''),
			number_format($volume, 3, '.', ''),
			$missing,
		);
	}
}
