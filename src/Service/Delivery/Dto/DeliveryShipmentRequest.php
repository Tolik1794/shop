<?php

namespace App\Service\Delivery\Dto;

/**
 * Carrier-neutral request to create a shipping declaration.
 *
 * Built by {@see \App\Service\Delivery\DeliveryShipmentRequestFactory} from a
 * SALE_SHIPMENT inventory document, its order and the store carrier settings.
 * {@see options} carries provider-specific settings (service type, payer, etc.)
 * straight from the store carrier configuration.
 */
final readonly class DeliveryShipmentRequest
{
	/**
	 * @param ShipmentParcel[]     $parcels
	 * @param array<string, mixed> $options
	 */
	public function __construct(
		public ShipmentParty $sender,
		public ShipmentParty $recipient,
		public array $parcels,
		public ?string $declaredValue = null,
		public ?string $currencyCode = null,
		public ?string $reference = null,
		public array $options = [],
	)
	{
	}

	public function option(string $key, mixed $default = null): mixed
	{
		return $this->options[$key] ?? $default;
	}
}
