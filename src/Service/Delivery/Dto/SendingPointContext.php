<?php

namespace App\Service\Delivery\Dto;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierSendingPoint;
use App\Entity\Warehouse;

/**
 * Resolved sending context for a shipment: the carrier account, the carrier sending point
 * and the merged carrier-neutral {@see settings} (sender refs + shipment defaults) the
 * request factory turns into a {@see DeliveryShipmentRequest}.
 *
 * {@see warehouse} is the physical sending warehouse, retained for operator access checks
 * (its responsibles) and historical declaration linkage.
 */
final readonly class SendingPointContext
{
	/** @param array<string, mixed> $settings */
	public function __construct(
		public CarrierAccount $account,
		public CarrierSendingPoint $sendingPoint,
		public ?Warehouse $warehouse,
		public array $settings,
	)
	{
	}
}
