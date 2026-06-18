<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class UnitDto implements JsonSerializable
{
	public function __construct(
		private string $code,
		private string $name,
		private int $precision,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'code' => $this->code,
			'name' => $this->name,
			'precision' => $this->precision,
		];
	}
}
