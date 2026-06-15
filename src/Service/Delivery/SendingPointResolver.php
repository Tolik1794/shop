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
 * carrier-side refs. Shipment defaults merge account -> sending point -> store link override.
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

		$point = reset($points);
		$warehouse = $point->getWarehouse();

		if ($point->getStatus() !== ActiveStatusEnum::ACTIVE
			|| $warehouse?->getStore()?->getId() !== $shipment->getStore()?->getId()
		) {
			throw ShippingDeclarationException::sendingPointUnavailable();
		}

		$dispatchLocation = $warehouse?->getDispatchLocation();
		$settings = $this->buildSettings($account, $point, $shipment->getStore());

		return new SendingPointContext($account, $point, $dispatchLocation, $settings);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function buildSettings(CarrierAccount $account, CarrierSendingPoint $point, ?Store $store): array
	{
		$settings = [];

		// Shipment defaults: account base -> sending point override -> store-level override.
		$accountDefaults = $this->defaultsRepository->findForAccount($account);
		if ($accountDefaults !== null) {
			$settings = array_replace($settings, $accountDefaults->toOptions());
		}

		$pointDefaults = $this->defaultsRepository->findForSendingPoint($point);
		if ($pointDefaults !== null) {
			$settings = array_replace($settings, $pointDefaults->toOptions());
		}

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

		// Sender contact: the sending point's default contact, falling back to the
		// warehouse dispatch location's operational contact profile. The phone printed on
		// the waybill always comes from a stored contact, never entered by hand.
		$contact = $point->getDefaultContact();
		$location = $point->getWarehouse()?->getDispatchLocation();

		if ($contact !== null) {
			$settings['senderContactRef'] = $contact->getExternalRef();
			$settings['senderName'] = $contact->getName();
			$settings['senderPhone'] = $contact->getPhone();
			$settings['sendersPhone'] = $contact->getPhone();
		} elseif ($location?->getContactProfile() !== null) {
			$profile = $location->getContactProfile();
			$settings['senderName'] = $profile->getContactName() ?: $profile->getName();
			$settings['senderPhone'] = $profile->getPhone();
			$settings['sendersPhone'] = $profile->getPhone();
			$settings['senderEmail'] = $profile->getEmail();
		}

		// Physical sender city/address text from the warehouse dispatch location.
		if ($location !== null) {
			$settings['senderCity'] = $location->getCity();
			$settings['senderAddress'] = $location->getAddress();
		}

		// Drop empty values so provider validation only flags genuinely missing data.
		return array_filter($settings, static fn ($value): bool => $value !== null && $value !== '');
	}
}
