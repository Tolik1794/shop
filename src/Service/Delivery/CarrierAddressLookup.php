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
		foreach ($this->warehouseRepository->findForCity($carrier, $cityRef, $query->query, $query->limit) as $row) {
			if (!$this->matchesType($row->getType(), $query->type)) {
				continue;
			}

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
				fits: $this->withinLimit($weightLimit, $maxWeight) && $this->withinLimit($volumeLimit, $maxVolume),
			);
		}

		return $warehouses;
	}

	private function matchesType(string $type, string $requested): bool
	{
		return match ($requested) {
			WarehouseQuery::TYPE_POSTOMAT => $type === CarrierReferenceWarehouse::TYPE_POSTOMAT,
			WarehouseQuery::TYPE_BRANCH => $type === CarrierReferenceWarehouse::TYPE_BRANCH,
			default => true,
		};
	}

	private function withinLimit(?float $orderValue, ?float $limit): bool
	{
		if ($orderValue === null || $limit === null) {
			return true;
		}

		return $orderValue <= $limit + 0.0001;
	}
}
