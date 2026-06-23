<?php

namespace App\Service\Delivery\Cost;

use App\Entity\Warehouse;

/**
 * One package of a delivery cost estimate: everything shipped from a single
 * warehouse goes in one parcel set, priced as one carrier shipment. An order
 * spanning several warehouses produces one package per warehouse and the totals
 * are summed by {@see DeliveryCostCalculator}.
 */
final readonly class DeliveryCostPackage
{
	/**
	 * @param DeliveryCostLine[] $lines
	 */
	public function __construct(
		public Warehouse $warehouse,
		public array $lines,
	)
	{
	}
}
