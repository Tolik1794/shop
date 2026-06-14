<?php

namespace App\Service\Delivery\Dto;

/**
 * A carrier warehouse or postomat option for the address picker.
 *
 * {@see fits} is whether the order (by weight/volume) fits this point's capacity;
 * unsuitable points are still returned (shown flagged) per product decision.
 */
final readonly class WarehouseOption
{
	public const string TYPE_BRANCH = 'branch';
	public const string TYPE_POSTOMAT = 'postomat';

	public function __construct(
		public string $ref,
		public string $name,
		public string $type = self::TYPE_BRANCH,
		public ?string $number = null,
		public ?string $maxWeightKg = null,
		public ?string $maxVolumeLiters = null,
		public ?string $address = null,
		public bool $fits = true,
	)
	{
	}

	public function isPostomat(): bool
	{
		return $this->type === self::TYPE_POSTOMAT;
	}
}
