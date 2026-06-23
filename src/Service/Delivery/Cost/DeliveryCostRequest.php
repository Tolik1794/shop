<?php

namespace App\Service\Delivery\Cost;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use App\Enum\DeliveryPayerType;

/**
 * Carrier-neutral input for {@see DeliveryCostCalculator}: the store and carrier,
 * the destination delivery selection (structured carrier refs + recipient snapshot),
 * COD/payer choices and the packages to price (one per sending warehouse).
 *
 * Built equally from the admin order form (packages grouped by each line's warehouse)
 * and from the storefront cart (packages from the origin resolver), so neither
 * presentation layer touches the carrier abstraction directly.
 */
final readonly class DeliveryCostRequest
{
	/**
	 * @param DeliveryCostPackage[] $packages
	 * @param list<string>          $unassignedProductNames products that could not be placed in a package (no warehouse)
	 */
	public function __construct(
		public Store $store,
		public DeliveryCarrier $carrier,
		public array $packages,
		public ?string $cityRef = null,
		public ?string $warehouseRef = null,
		public ?string $cityName = null,
		public ?string $address = null,
		public ?string $recipientName = null,
		public ?string $recipientPhone = null,
		public ?string $recipientEmail = null,
		public ?DeliveryPayerType $payerType = null,
		public bool $codEnabled = false,
		public ?string $currencyCode = null,
		public ?string $reference = null,
		public array $unassignedProductNames = [],
	)
	{
	}
}
