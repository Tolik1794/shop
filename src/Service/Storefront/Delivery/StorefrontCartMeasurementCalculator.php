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
	 * @return array{weightKg: string, volumeLiters: string}
	 */
	public function calculate(Store $store, array $items): array
	{
		$products = [];
		foreach ($this->products->findStorefrontByPublicIds($store, array_column($items, 'publicId')) as $product) {
			$products[(string) $product->getPublicId()] = $product;
		}

		$weight = 0.0;
		$volume = 0.0;
		foreach ($items as $item) {
			$product = $products[$item['publicId']] ?? null;
			if (!$product instanceof Product) {
				continue;
			}

			$quantity = (float) $item['quantity'];
			$weight += (float) ($this->measurements->weightKg($product) ?? '0') * $quantity;
			$volume += (float) ($this->measurements->volumeLiters($product) ?? '0') * $quantity;
		}

		return [
			'weightKg' => number_format($weight, 3, '.', ''),
			'volumeLiters' => number_format($volume, 3, '.', ''),
		];
	}
}
