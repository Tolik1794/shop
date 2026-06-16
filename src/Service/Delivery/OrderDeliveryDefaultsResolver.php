<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use App\Enum\DeliveryPayerType;
use App\Repository\Delivery\CarrierShipmentDefaultsRepository;

/**
 * Resolves the carrier shipment defaults that apply to an order, so the order edit
 * form can show the effective default delivery payer when the operator may not
 * override it. Reuses the same store↔account link resolution as declaration time.
 */
class OrderDeliveryDefaultsResolver
{
	public function __construct(
		private readonly CarrierAccountManager $accountManager,
		private readonly CarrierShipmentDefaultsRepository $defaultsRepository,
	)
	{
	}

	public function resolveDefaultPayer(Store $store, ?DeliveryCarrier $carrier): ?DeliveryPayerType
	{
		if (!$carrier instanceof DeliveryCarrier) {
			return null;
		}

		$account = $this->accountManager->resolveStoreAccount($store, $carrier);
		if ($account === null) {
			return null;
		}

		$link = $this->accountManager->getStoreLinkRepository()->findOneForStoreAndAccount($store, $account);
		if ($link === null) {
			return null;
		}

		$payerType = $this->defaultsRepository->findForStoreLink($link)?->getPayerType();

		return $payerType !== null ? DeliveryPayerType::tryFrom($payerType) : null;
	}
}
