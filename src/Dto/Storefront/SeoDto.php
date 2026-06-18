<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class SeoDto implements JsonSerializable
{
	public function __construct(
		private ?string $title,
		private ?string $description,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'title' => $this->title,
			'description' => $this->description,
		];
	}
}
