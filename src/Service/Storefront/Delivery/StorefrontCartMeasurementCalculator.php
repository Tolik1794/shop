<?php

namespace App\Service\Storefront\Delivery;

use App\Entity\Product;
use App\Entity\Store;
use App\Repository\ProductRepository;
use App\Service\Delivery\Measurement\ProductMeasurementCalculator;

final readonly class StorefrontCartMeasurementCalculator
{
	public function __construct(
		private ProductRepository $products,
		private ProductMeasurementCalculator $measurements,
	) {
	}

	/**
	 * @param list<array{publicId: string, quantity: string}> $items
	 *
	 * @return array{weightKg: string, volumeLiters: string, weightComplete: bool, volumeComplete: bool}
	 */
	public function calculate(Store $store, array $items): array
	{
		$products = [];
		foreach ($this->products->findStorefrontByPublicIds($store, array_column($items, 'publicId')) as $product) {
			$products[(string) $product->getPublicId()] = $product;
		}

		$weight = 0.0;
		$volume = 0.0;
		$weightComplete = true;
		$volumeComplete = true;
		foreach ($items as $item) {
			$product = $products[$item['publicId']] ?? null;
			if (!$product instanceof Product) {
				continue;
			}

			$quantity = (float) $item['quantity'];

			// A missing weight/volume understates the total, so flag the dimension as
			// incomplete instead of silently treating it as zero; the validator then
			// blocks points that impose a limit on that dimension.
			$productWeight = $this->measurements->weightKg($product);
			if ($productWeight === null) {
				$weightComplete = false;
			} else {
				$weight += (float) $productWeight * $quantity;
			}

			$productVolume = $this->measurements->volumeLiters($product);
			if ($productVolume === null) {
				$volumeComplete = false;
			} else {
				$volume += (float) $productVolume * $quantity;
			}
		}

		return [
			'weightKg' => number_format($weight, 3, '.', ''),
			'volumeLiters' => number_format($volume, 3, '.', ''),
			'weightComplete' => $weightComplete,
			'volumeComplete' => $volumeComplete,
		];
	}
}
