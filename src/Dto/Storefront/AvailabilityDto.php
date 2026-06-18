<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class AvailabilityDto implements JsonSerializable
{
	public function __construct(
		private string $status,
		private string $availableQuantity,
		private bool $canBackorder,
		private bool $canManufacture,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'status' => $this->status,
			'availableQuantity' => $this->availableQuantity,
			'canBackorder' => $this->canBackorder,
			'canManufacture' => $this->canManufacture,
		];
	}
}
