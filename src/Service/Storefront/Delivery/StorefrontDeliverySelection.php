<?php

namespace App\Service\Storefront\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Enum\DeliveryAddressType;

final readonly class StorefrontDeliverySelection
{
	public function __construct(
		public DeliveryAddressType $type,
		public ?DeliveryCarrier $carrier,
		public ?string $cityRef = null,
		public ?string $cityName = null,
		public ?string $warehouseRef = null,
		public ?string $warehouseName = null,
		public ?string $address = null,
	) {
	}
}
