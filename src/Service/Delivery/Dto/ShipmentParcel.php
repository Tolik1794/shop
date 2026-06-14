<?php

namespace App\Service\Delivery\Dto;

/**
 * A single line/place of a shipment (one product position), carrier-neutral.
 * Money amounts are decimal strings to avoid float drift.
 */
final readonly class ShipmentParcel
{
	/**
	 * @param array<string, mixed> $attributes
	 */
	public function __construct(
		public string $description,
		public string $quantity,
		public ?string $weight = null,
		public ?string $declaredValue = null,
		public array $attributes = [],
	)
	{
	}
}
