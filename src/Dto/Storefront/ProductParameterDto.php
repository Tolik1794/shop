<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class ProductParameterDto implements JsonSerializable
{
	public function __construct(
		private string $name,
		private string $value,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'name' => $this->name,
			'value' => $this->value,
		];
	}
}
