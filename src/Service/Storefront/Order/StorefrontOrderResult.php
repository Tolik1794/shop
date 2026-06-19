<?php

namespace App\Service\Storefront\Order;

use App\Entity\Order;

final readonly class StorefrontOrderResult
{
	public function __construct(
		public Order $order,
		public bool $replayed,
	) {
	}
}
