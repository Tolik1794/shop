<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class ProductResolveResultDto implements JsonSerializable
{
	/**
	 * @param ProductDto[] $products
	 * @param string[]     $missingProductIds
	 */
	public function __construct(
		private array $products,
		private array $missingProductIds,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'products' => $this->products,
			'missingProductIds' => array_values($this->missingProductIds),
		];
	}
}
