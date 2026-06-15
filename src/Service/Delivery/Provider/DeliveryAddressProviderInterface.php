<?php

namespace App\Service\Delivery\Provider;

use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\CityOption;
use App\Service\Delivery\Dto\ReferenceSyncResult;
use App\Service\Delivery\Dto\WarehouseOption;
use App\Service\Delivery\Dto\WarehouseQuery;

/**
 * Optional capability of a {@see DeliveryProviderInterface}: looking up the
 * carrier's cities and warehouses/postomats for the order address picker.
 *
 * A provider that does not implement this interface simply offers no structured
 * address lookup (the UI falls back to a free-text address).
 *
 * All methods here hit the live carrier API. The order address picker does NOT call them
 * directly; it reads the locally cached reference data (populated from
 * {@see syncReferenceData}) via the orchestration layer, because carrier directories are
 * large. {@see searchCities}/{@see listWarehouses} remain available for sync and fallback.
 */
interface DeliveryAddressProviderInterface
{
	/**
	 * Pulls the carrier's full city/warehouse directory for caching. The orchestration
	 * layer persists the normalized result; nothing here writes to the database.
	 */
	public function syncReferenceData(CarrierCredentials $credentials): ReferenceSyncResult;

	/**
	 * @return CityOption[]
	 */
	public function searchCities(string $query, CarrierCredentials $credentials): array;

	/**
	 * Warehouses/postomats of a city. ALL matching points are returned; each is
	 * flagged via {@see WarehouseOption::$fits} against the query weight/volume.
	 *
	 * @return WarehouseOption[]
	 */
	public function listWarehouses(string $cityRef, WarehouseQuery $query, CarrierCredentials $credentials): array;
}
