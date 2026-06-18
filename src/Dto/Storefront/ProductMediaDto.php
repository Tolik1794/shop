<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class ProductMediaDto implements JsonSerializable
{
	public function __construct(
		private string $publicId,
		private string $url,
		private ?string $alt,
		private int $sortOrder,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'publicId' => $this->publicId,
			'url' => $this->url,
			'alt' => $this->alt,
			'sortOrder' => $this->sortOrder,
		];
	}
}
