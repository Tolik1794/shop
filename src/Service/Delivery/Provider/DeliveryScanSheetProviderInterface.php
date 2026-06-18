<?php

namespace App\Service\Delivery\Provider;

use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\ScanSheetResult;
use App\Service\ExternalApi\ExternalApiRequestContext;

/**
 * Optional capability of a {@see DeliveryProviderInterface}: grouping a batch of created
 * waybills into a scan sheet / register (реєстр) for handover to the carrier. Providers
 * without this concept do not implement the interface (the UI hides the register action).
 */
interface DeliveryScanSheetProviderInterface
{
	/**
	 * Creates a register for the given carrier waybill references.
	 *
	 * @param string[] $externalRefs carrier-side document references to include
	 */
	public function createScanSheet(array $externalRefs, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): ScanSheetResult;
}
