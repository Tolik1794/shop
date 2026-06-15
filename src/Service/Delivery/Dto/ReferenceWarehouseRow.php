<?php

namespace App\Service\Delivery\Dto;

/**
 * A carrier-neutral warehouse/postomat row returned by reference sync for caching. Unlike
 * {@see WarehouseOption} (address-picker view), it carries the owning {@see cityRef} so the
 * orchestration layer can persist it against a city without re-querying the carrier.
 */
final readonly class ReferenceWarehouseRow
{
	public const string TYPE_BRANCH = 'branch';
	public const string TYPE_POSTOMAT = 'postomat';

	public function __construct(
		public string $cityRef,
		public string $ref,
		public string $name,
		public string $type = self::TYPE_BRANCH,
		public ?string $number = null,
		public ?string $address = null,
		public ?string $maxWeightKg = null,
		public ?string $maxVolumeLiters = null,
	)
	{
	}
}
