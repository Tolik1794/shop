<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class ProductRelationDto implements JsonSerializable
{
	public function __construct(
		private string $productPublicId,
		private string $type,
		private int $sortOrder,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'productPublicId' => $this->productPublicId,
			'type' => $this->type,
			'sortOrder' => $this->sortOrder,
		];
	}
}
