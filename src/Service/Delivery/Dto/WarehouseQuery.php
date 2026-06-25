<?php

namespace App\Service\Delivery\Dto;

/**
 * Filter for listing carrier warehouses/postomats of a city. Weight/volume are
 * the order's totals used to compute capacity fit; type narrows branch vs postomat.
 *
 * weightComplete/volumeComplete tell whether every order item has the corresponding
 * measurement: when a dimension is incomplete the totals are understated, so points
 * that impose a limit on that dimension must be treated as unable to accept the order.
 */
final readonly class WarehouseQuery
{
	public const string TYPE_ANY = 'any';
	public const string TYPE_BRANCH = 'branch';
	public const string TYPE_POSTOMAT = 'postomat';

	public function __construct(
		public ?string $query = null,
		public string $type = self::TYPE_ANY,
		public ?string $weightKg = null,
		public ?string $volumeLiters = null,
		public int $limit = 50,
		public bool $weightComplete = true,
		public bool $volumeComplete = true,
	)
	{
	}

	public function wantsPostomat(): bool
	{
		return $this->type === self::TYPE_POSTOMAT;
	}

	public function wantsBranch(): bool
	{
		return $this->type === self::TYPE_BRANCH;
	}
}
