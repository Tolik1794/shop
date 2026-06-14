<?php

namespace App\Service\Delivery\Provider;

use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\CityOption;
use App\Service\Delivery\Dto\WarehouseOption;
use App\Service\Delivery\Dto\WarehouseQuery;

/**
 * Optional capability of a {@see DeliveryProviderInterface}: looking up the
 * carrier's cities and warehouses/postomats for the order address picker.
 *
 * A provider that does not implement this interface simply offers no structured
 * address lookup (the UI falls back to a free-text address).
 */
interface DeliveryAddressProviderInterface
{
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
