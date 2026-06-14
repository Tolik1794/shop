<?php

namespace App\Service\Delivery\Dto;

/**
 * A carrier city/settlement option for the address picker. {@see ref} is the
 * carrier identifier used to list warehouses; {@see name}/{@see area} are display.
 */
final readonly class CityOption
{
	public function __construct(
		public string $ref,
		public string $name,
		public ?string $area = null,
	)
	{
	}

	public function label(): string
	{
		return $this->area !== null && $this->area !== ''
			? sprintf('%s (%s)', $this->name, $this->area)
			: $this->name;
	}
}
