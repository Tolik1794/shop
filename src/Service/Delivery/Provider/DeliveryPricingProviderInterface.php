<?php

namespace App\Service\Delivery\Provider;

use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\PriceResult;
use App\Service\ExternalApi\ExternalApiRequestContext;
use DateTimeImmutable;

/**
 * Optional capability of a {@see DeliveryProviderInterface}: estimating delivery price
 * and date for a shipment before a waybill is created. Providers that cannot quote simply
 * do not implement this interface (the UI then offers no estimate).
 *
 * Works only with the carrier-neutral {@see DeliveryShipmentRequest}; carrier-specific
 * fields stay inside the provider.
 */
interface DeliveryPricingProviderInterface
{
	public function getPrice(DeliveryShipmentRequest $request, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): PriceResult;

	public function getDeliveryDate(DeliveryShipmentRequest $request, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): ?DateTimeImmutable;
}
