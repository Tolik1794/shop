<?php

namespace App\Service\Delivery\Dto;

use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\StoreDeliveryCarrier;

final readonly class DispatchContext
{
	/** @param array<string, mixed> $settings */
	public function __construct(
		public StoreDeliveryCarrier $storeCarrier,
		public DispatchLocation $location,
		public DispatchLocationCarrier $locationCarrier,
		public array $settings,
	)
	{
	}
}
