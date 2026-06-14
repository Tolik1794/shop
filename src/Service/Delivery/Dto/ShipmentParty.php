<?php

namespace App\Service\Delivery\Dto;

/**
 * A sender or recipient of a shipment, in carrier-neutral form.
 *
 * Provider-specific identifiers (e.g. a carrier warehouse/counterparty ref)
 * live in {@see attributes} so the abstraction stays universal.
 */
final readonly class ShipmentParty
{
	/**
	 * @param array<string, mixed> $attributes
	 */
	public function __construct(
		public ?string $name = null,
		public ?string $phone = null,
		public ?string $email = null,
		public ?string $city = null,
		public ?string $address = null,
		public array $attributes = [],
	)
	{
	}

	public function attribute(string $key, mixed $default = null): mixed
	{
		return $this->attributes[$key] ?? $default;
	}
}
