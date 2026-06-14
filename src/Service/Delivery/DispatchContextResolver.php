<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\InventoryDocument;
use App\Enum\ActiveStatusEnum;
use App\Repository\Delivery\DispatchLocationCarrierRepository;
use App\Service\Delivery\Dto\DispatchContext;
use App\Service\Delivery\Exception\ShippingDeclarationException;

final readonly class DispatchContextResolver
{
	public function __construct(private DispatchLocationCarrierRepository $locationCarrierRepository)
	{
	}

	public function resolve(InventoryDocument $shipment, StoreDeliveryCarrier $storeCarrier): DispatchContext
	{
		$locations = [];

		foreach ($shipment->getLines() as $line) {
			$location = $line->getWarehouse()?->getDispatchLocation();

			if (!$location instanceof DispatchLocation) {
				throw ShippingDeclarationException::dispatchLocationMissing();
			}

			$locations[$location->getId() ?? spl_object_id($location)] = $location;
		}

		if (count($locations) !== 1) {
			throw ShippingDeclarationException::multipleDispatchLocations();
		}

		$location = reset($locations);
		if ($location->getStatus() !== ActiveStatusEnum::ACTIVE
			|| $location->getStore()?->getId() !== $shipment->getStore()?->getId()
			|| $location->getStore()?->getId() !== $storeCarrier->getStore()?->getId()
			|| $location->getContactProfile()?->getStatus() !== ActiveStatusEnum::ACTIVE
		) {
			throw ShippingDeclarationException::dispatchLocationUnavailable();
		}
		$locationCarrier = $this->locationCarrierRepository->findEnabled($location, $storeCarrier);

		if (!$locationCarrier instanceof DispatchLocationCarrier) {
			throw ShippingDeclarationException::dispatchCarrierMissing();
		}

		$settings = array_replace($storeCarrier->getSettings() ?? [], $locationCarrier->getSettings() ?? []);
		$contact = $location->getContactProfile();
		$settings['senderName'] = $contact?->getContactName() ?: $contact?->getName();
		$settings['senderPhone'] = $contact?->getPhone();
		$settings['sendersPhone'] = $contact?->getPhone();
		$settings['senderEmail'] = $contact?->getEmail();
		$settings['senderCity'] = $location->getCity();
		$settings['senderAddress'] = $location->getAddress();

		return new DispatchContext($storeCarrier, $location, $locationCarrier, $settings);
	}
}
