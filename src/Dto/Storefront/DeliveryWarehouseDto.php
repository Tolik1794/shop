<?php

namespace App\Dto\Storefront;

use App\Service\Delivery\Dto\WarehouseOption;
use JsonSerializable;

final readonly class DeliveryWarehouseDto implements JsonSerializable
{
	public function __construct(private WarehouseOption $warehouse)
	{
	}

	public function jsonSerialize(): array
	{
		return [
			'ref' => $this->warehouse->ref,
			'name' => $this->warehouse->name,
			'type' => $this->warehouse->isPostomat() ? 'postomat' : 'warehouse',
			'number' => $this->warehouse->number,
			'address' => $this->warehouse->address,
			'fits' => $this->warehouse->fits,
		];
	}
}
