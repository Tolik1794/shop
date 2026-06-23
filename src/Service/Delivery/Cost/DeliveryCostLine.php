<?php

namespace App\Service\Delivery\Cost;

use App\Entity\Product;

/**
 * One product position inside a delivery cost package: the product, its quantity
 * and the line total used as the parcel's declared value (and to derive the
 * package's cash-on-delivery amount). Carrier-neutral.
 */
final readonly class DeliveryCostLine
{
	public function __construct(
		public Product $product,
		public string $quantity,
		public ?string $lineTotal = null,
	)
	{
	}
}
