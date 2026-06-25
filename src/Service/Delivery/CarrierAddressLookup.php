<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\CarrierReferenceWarehouse;
use App\Entity\Delivery\DeliveryCarrier;
use App\Repository\Delivery\CarrierReferenceCityRepository;
use App\Repository\Delivery\CarrierReferenceWarehouseRepository;
use App\Service\Delivery\Dto\CityOption;
use App\Service\Delivery\Dto\WarehouseOption;
use App\Service\Delivery\Dto\WarehouseQuery;

/**
 * Reads the locally cached carrier directory (populated by {@see CarrierReferenceSyncService})
 * for the order address picker, so each keystroke search hits the database instead of the
 * carrier API. Capacity fit against the order weight/volume is computed here, mirroring the
 * provider's live filter, so unsuitable points are flagged rather than hidden.
 */
final readonly class CarrierAddressLookup
{
	public function __construct(
		private CarrierReferenceCityRepository $cityRepository,
		private CarrierReferenceWarehouseRepository $warehouseRepository,
	)
	{
	}

	/**
	 * @return CityOption[]
	 */
	public function searchCities(DeliveryCarrier $carrier, string $query): array
	{
		$cities = [];
		foreach ($this->cityRepository->searchByName($carrier, $query) as $city) {
			$cities[] = new CityOption((string) $city->getExternalRef(), (string) $city->getName(), $city->getAreaDescription());
		}

		return $cities;
	}

	/**
	 * Whether the carrier directory has been synced into the local cache. Lets callers
	 * tell "no city matches the query" apart from "directory not synced yet".
	 */
	public function hasCityDirectory(DeliveryCarrier $carrier): bool
	{
		return $this->cityRepository->countForCarrier($carrier) > 0;
	}

	public function hasWarehouseDirectory(DeliveryCarrier $carrier): bool
	{
		return $this->warehouseRepository->countForCarrier($carrier) > 0;
	}

	/**
	 * @return WarehouseOption[]
	 */
	public function listWarehouses(DeliveryCarrier $carrier, string $cityRef, WarehouseQuery $query): array
	{
		$weightLimit = $query->weightKg !== null ? (float) $query->weightKg : null;
		$volumeLimit = $query->volumeLiters !== null ? (float) $query->volumeLiters : null;

		$warehouses = [];
		foreach ($this->warehouseRepository->findForCity($carrier, $cityRef, $query->query, $this->typeFilter($query->type), $query->limit) as $row) {
			$maxWeight = $row->getMaxWeightKg() !== null ? (float) $row->getMaxWeightKg() : null;
			$maxVolume = $row->getMaxVolumeLiters() !== null ? (float) $row->getMaxVolumeLiters() : null;

			$warehouses[] = new WarehouseOption(
				ref: (string) $row->getExternalRef(),
				name: (string) $row->getName(),
				type: $row->getType(),
				number: $row->getNumber(),
				maxWeightKg: $row->getMaxWeightKg(),
				maxVolumeLiters: $row->getMaxVolumeLiters(),
				address: $row->getAddress(),
				fits: $this->dimensionFits($weightLimit, $maxWeight, $query->weightComplete)
					&& $this->dimensionFits($volumeLimit, $maxVolume, $query->volumeComplete),
			);
		}

		return $warehouses;
	}

	/**
	 * Maps the request type to the stored warehouse type so the SQL query can filter it,
	 * or null for "any" (no type restriction).
	 */
	private function typeFilter(string $requested): ?string
	{
		return match ($requested) {
			WarehouseQuery::TYPE_POSTOMAT => CarrierReferenceWarehouse::TYPE_POSTOMAT,
			WarehouseQuery::TYPE_BRANCH => CarrierReferenceWarehouse::TYPE_BRANCH,
			default => null,
		};
	}

	/**
	 * Whether the order fits the point on a single dimension (weight or volume).
	 * A null limit means the point imposes no restriction. When the order measurement
	 * is incomplete we cannot guarantee the fit, so any limited point is rejected.
	 */
	private function dimensionFits(?float $orderValue, ?float $limit, bool $complete): bool
	{
		if ($limit === null) {
			return true;
		}

		if (!$complete) {
			return false;
		}

		if ($orderValue === null) {
			return true;
		}

		return $orderValue <= $limit + 0.0001;
	}
}
