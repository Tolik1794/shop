<?php

namespace App\Service\Delivery\Measurement;

use App\Entity\Product;

/**
 * Aggregated shipping measurement of an order: total weight (kg) and volume
 * (liters), plus the products whose physical parameters are incomplete (so the
 * UI can warn that capacity filtering may be inaccurate).
 */
final readonly class OrderMeasurement
{
	/**
	 * @param list<Product> $missing products lacking weight or dimensions
	 */
	public function __construct(
		public string $totalWeightKg,
		public string $totalVolumeLiters,
		public array $missing = [],
	)
	{
	}

	public function hasMissing(): bool
	{
		return $this->missing !== [];
	}

	/**
	 * @return list<string> product names with incomplete measurements
	 */
	public function missingProductNames(): array
	{
		return array_values(array_filter(array_map(
			static fn (Product $product): string => (string) $product->getName(),
			$this->missing,
		)));
	}
}
