<?php

namespace App\Service\Delivery\Dto;

/**
 * Immutable result of a carrier reference-data sync: the normalized cities and
 * warehouses to cache locally. The orchestration layer persists these into
 * {@see \App\Entity\Delivery\CarrierReferenceCity} / {@see \App\Entity\Delivery\CarrierReferenceWarehouse}.
 */
final readonly class ReferenceSyncResult
{
	/**
	 * @param CityOption[]            $cities
	 * @param ReferenceWarehouseRow[] $warehouses
	 */
	private function __construct(
		public bool $successful,
		public array $cities = [],
		public array $warehouses = [],
		public ?string $errorMessage = null,
	)
	{
	}

	/**
	 * @param CityOption[]            $cities
	 * @param ReferenceWarehouseRow[] $warehouses
	 */
	public static function success(array $cities, array $warehouses): self
	{
		return new self(successful: true, cities: $cities, warehouses: $warehouses);
	}

	public static function failure(string $errorMessage): self
	{
		return new self(successful: false, errorMessage: $errorMessage);
	}
}
