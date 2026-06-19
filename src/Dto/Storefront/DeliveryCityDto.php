<?php

namespace App\Dto\Storefront;

use App\Service\Delivery\Dto\CityOption;
use JsonSerializable;

final readonly class DeliveryCityDto implements JsonSerializable
{
	public function __construct(private CityOption $city)
	{
	}

	public function jsonSerialize(): array
	{
		return [
			'ref' => $this->city->ref,
			'name' => $this->city->name,
			'area' => $this->city->area,
		];
	}
}
