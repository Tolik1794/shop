<?php

namespace App\Service\Delivery\Dto;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierSendingPoint;
use App\Entity\Delivery\DispatchLocation;

/**
 * Resolved sending context for a shipment: the carrier account, the carrier sending point
 * and the merged carrier-neutral {@see settings} (sender refs + shipment defaults) the
 * request factory turns into a {@see DeliveryShipmentRequest}.
 *
 * {@see dispatchLocation} is the physical dispatch location of the sending point's
 * warehouse, retained for operator access checks and historical declaration linkage.
 */
final readonly class SendingPointContext
{
	/** @param array<string, mixed> $settings */
	public function __construct(
		public CarrierAccount $account,
		public CarrierSendingPoint $sendingPoint,
		public ?DispatchLocation $dispatchLocation,
		public array $settings,
	)
	{
	}
}
