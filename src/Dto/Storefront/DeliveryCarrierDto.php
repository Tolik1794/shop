<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class DeliveryCarrierDto implements JsonSerializable
{
	/**
	 * @param string[] $supportedTypes
	 */
	public function __construct(
		private string $code,
		private string $name,
		private array $supportedTypes,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'code' => $this->code,
			'name' => $this->name,
			'supportedTypes' => $this->supportedTypes,
		];
	}
}
