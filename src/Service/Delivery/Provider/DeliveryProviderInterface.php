<?php

namespace App\Service\Delivery\Provider;

use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\ConnectionResult;
use App\Service\Delivery\Dto\DeliveryDeclarationResult;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\DeliveryTrackingResult;
use App\Service\ExternalApi\ExternalApiRequestContext;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Adapter for a single transport carrier's API. Each provider is auto-registered
 * under the "app.delivery_provider" tag and resolved by {@see DeliveryProviderRegistry}
 * using {@see getCode()} (matching DeliveryCarrier.code, e.g. "nova_poshta").
 *
 * Implementations must be side-effect free except for the outbound HTTP call and
 * must not touch the database or transactions — the orchestration layer owns those.
 */
#[AutoconfigureTag('app.delivery_provider')]
interface DeliveryProviderInterface
{
	/** Stable provider code matching DeliveryCarrier.code. */
	public function getCode(): string;

	/**
	 * Configuration fields the provider needs, driving the per-store config form.
	 *
	 * @return CarrierSettingField[]
	 */
	public function getSettingFields(): array;

	/**
	 * Verifies the supplied credentials against the carrier (no side effects beyond the
	 * outbound check). Drives the "Test connection" button in the settings UI.
	 */
	public function testConnection(CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): ConnectionResult;

	/** Creates a waybill/declaration at the carrier. */
	public function createDeclaration(DeliveryShipmentRequest $request, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryDeclarationResult;

	/** Fetches the current shipment status from the carrier by waybill number. */
	public function trackStatus(string $externalNumber, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryTrackingResult;

	/** Cancels a previously created declaration at the carrier. */
	public function cancelDeclaration(string $externalId, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryDeclarationResult;
}
