<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierSendingPoint;
use App\Entity\InventoryDocument;
use App\Entity\Store;
use App\Entity\Warehouse;
use App\Enum\ActiveStatusEnum;
use App\Repository\Delivery\CarrierSendingPointRepository;
use App\Repository\Delivery\CarrierShipmentDefaultsRepository;
use App\Repository\Delivery\CarrierStoreLinkRepository;
use App\Service\Delivery\Dto\SendingPointContext;
use App\Service\Delivery\Exception\ShippingDeclarationException;

/**
 * Resolves the carrier sending point for a shipment and merges it into the carrier-neutral
 * settings the request factory consumes.
 *
 * Every shipment line's warehouse must map to the same enabled {@see CarrierSendingPoint}
 * of the resolved {@see CarrierAccount}. Physical address and operator access come from the
 * warehouse's dispatch location (reused, never duplicated); the sending point adds only the
 * carrier-side refs. Shipment defaults are taken from the store's store↔account link only.
 */
final readonly class SendingPointResolver
{
	public function __construct(
		private CarrierSendingPointRepository $sendingPointRepository,
		private CarrierShipmentDefaultsRepository $defaultsRepository,
		private CarrierStoreLinkRepository $storeLinkRepository,
	)
	{
	}

	public function resolve(InventoryDocument $shipment, CarrierAccount $account): SendingPointContext
	{
		$points = [];

		foreach ($shipment->getLines() as $line) {
			$warehouse = $line->getWarehouse();

			if (!$warehouse instanceof Warehouse) {
				throw ShippingDeclarationException::sendingPointMissing();
			}

			$point = $this->sendingPointRepository->findEnabledForAccountAndWarehouse($account, $warehouse);

			if (!$point instanceof CarrierSendingPoint) {
				throw ShippingDeclarationException::sendingPointMissing();
			}

			$points[$point->getId() ?? spl_object_id($point)] = $point;
		}

		if (count($points) !== 1) {
			throw ShippingDeclarationException::multipleSendingPoints();
		}

		return $this->buildContext($account, reset($points), $shipment->getStore());
	}

	/**
	 * Resolves the sending context for a single warehouse, without an inventory document.
	 *
	 * Used by per-warehouse delivery cost estimation, where one order is shipped as one
	 * package per warehouse. Same enabled/active/store-ownership rules as {@see resolve()},
	 * but scoped to the given warehouse instead of a shipment's lines.
	 */
	public function resolveForWarehouse(Warehouse $warehouse, CarrierAccount $account, ?Store $store): SendingPointContext
	{
		$point = $this->sendingPointRepository->findEnabledForAccountAndWarehouse($account, $warehouse);

		if (!$point instanceof CarrierSendingPoint) {
			throw ShippingDeclarationException::sendingPointMissing();
		}

		return $this->buildContext($account, $point, $store);
	}

	/**
	 * Validates the resolved sending point is active and belongs to the store, then merges
	 * its carrier-neutral settings into a {@see SendingPointContext}.
	 */
	private function buildContext(CarrierAccount $account, CarrierSendingPoint $point, ?Store $store): SendingPointContext
	{
		$warehouse = $point->getWarehouse();

		if ($point->getStatus() !== ActiveStatusEnum::ACTIVE
			|| $warehouse?->getStore()?->getId() !== $store?->getId()
		) {
			throw ShippingDeclarationException::sendingPointUnavailable();
		}

		$settings = $this->buildSettings($account, $point, $store);

		return new SendingPointContext($account, $point, $warehouse, $settings);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function buildSettings(CarrierAccount $account, CarrierSendingPoint $point, ?Store $store): array
	{
		$settings = [];

		// Shipment defaults are configured per store (its store↔account link), so they apply to
		// this store only and never leak to other stores sharing the carrier account.
		if ($store !== null) {
			$link = $this->storeLinkRepository->findOneForStoreAndAccount($store, $account);
			$storeDefaults = $link !== null ? $this->defaultsRepository->findForStoreLink($link) : null;
			if ($storeDefaults !== null) {
				$settings = array_replace($settings, $storeDefaults->toOptions());
			}
		}

		// Sender carrier references.
		$settings['senderRef'] = $account->getExternalSenderRef();
		$settings['senderCityRef'] = $point->getExternalCityRef();
		$settings['senderWarehouseRef'] = $point->getExternalAddressRef();

		// Sender contact: the sending point's default contact. The phone printed on the
		// waybill always comes from a stored contact; when none is set the request factory
		// falls back to the store name/phone.
		$contact = $point->getDefaultContact();
		if ($contact !== null) {
			$settings['senderContactRef'] = $contact->getExternalRef();
			$settings['senderName'] = $contact->getName();
			$settings['senderPhone'] = $contact->getPhone();
			$settings['sendersPhone'] = $contact->getPhone();
		}

		// Physical sender city/address text from the warehouse.
		$warehouse = $point->getWarehouse();
		if ($warehouse !== null) {
			$settings['senderCity'] = $warehouse->getCity();
			$settings['senderAddress'] = $warehouse->getAddress();
		}

		// Drop empty values so provider validation only flags genuinely missing data.
		return array_filter($settings, static fn ($value): bool => $value !== null && $value !== '');
	}
}
