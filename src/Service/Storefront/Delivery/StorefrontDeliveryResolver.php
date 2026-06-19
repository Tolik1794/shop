<?php

namespace App\Service\Storefront\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use App\Repository\Delivery\CarrierStoreLinkRepository;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;

final readonly class StorefrontDeliveryResolver
{
	public function __construct(
		private CarrierStoreLinkRepository $storeLinks,
		private DeliveryProviderRegistry $providers,
	) {
	}

	/**
	 * @return DeliveryCarrier[]
	 */
	public function enabledCarriers(Store $store): array
	{
		return $this->storeLinks->findEnabledCarriersForStore($store);
	}

	public function resolveEnabledCarrier(Store $store, string $code): ?DeliveryCarrier
	{
		foreach ($this->enabledCarriers($store) as $carrier) {
			if ($carrier->getCode() === $code) {
				return $carrier;
			}
		}

		return null;
	}

	/**
	 * @return string[]
	 */
	public function supportedTypes(DeliveryCarrier $carrier): array
	{
		return $this->providers->getAddressProvider((string) $carrier->getCode()) !== null
			? ['warehouse', 'postomat', 'courier', 'manual']
			: ['manual'];
	}
}
