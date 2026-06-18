<?php

namespace App\Service\Delivery\Provider\Ukrposhta;

use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\ConnectionResult;
use App\Service\Delivery\Dto\DeliveryDeclarationResult;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\DeliveryTrackingResult;
use App\Service\Delivery\Provider\CarrierSettingField;
use App\Service\Delivery\Provider\DeliveryProviderInterface;
use App\Service\ExternalApi\ExternalApiRequestContext;

/**
 * Skeleton Ukrposhta provider — a universality check, not a live integration.
 *
 * It implements only the core {@see DeliveryProviderInterface}; it intentionally does NOT
 * implement the optional address / pricing / scan-sheet capabilities, proving the core and
 * the settings UI need nothing carrier-specific to onboard a carrier. Its credential schema
 * uses Ukrposhta-specific fields (bearer + counterparty token) that never leak into the
 * core: they live only inside the encrypted credential blob and this adapter.
 *
 * Adding a real carrier therefore reduces to: a new driver implementing this interface,
 * a credentials schema, and a catalog row — no changes to pages or the orchestration core.
 */
class UkrposhtaProvider implements DeliveryProviderInterface
{
	private const string NOT_IMPLEMENTED = 'Ukrposhta integration is not implemented yet.';

	public function getCode(): string
	{
		return 'ukrposhta';
	}

	public function getSettingFields(): array
	{
		return [
			new CarrierSettingField('bearerToken', 'delivery.field.ukr_bearer', CarrierSettingField::TYPE_PASSWORD, sensitive: true, required: true, section: CarrierSettingField::SECTION_CONNECTION),
			new CarrierSettingField('counterpartyToken', 'delivery.field.ukr_counterparty_token', CarrierSettingField::TYPE_PASSWORD, sensitive: true, required: true, section: CarrierSettingField::SECTION_CONNECTION),
			new CarrierSettingField('senderRef', 'delivery.field.ukr_sender_ref', required: true, section: CarrierSettingField::SECTION_CONNECTION),
		];
	}

	public function testConnection(CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): ConnectionResult
	{
		return ConnectionResult::failure(self::NOT_IMPLEMENTED);
	}

	public function createDeclaration(DeliveryShipmentRequest $request, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryDeclarationResult
	{
		return DeliveryDeclarationResult::failure(self::NOT_IMPLEMENTED);
	}

	public function trackStatus(string $externalNumber, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryTrackingResult
	{
		return DeliveryTrackingResult::failure(self::NOT_IMPLEMENTED);
	}

	public function cancelDeclaration(string $externalId, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryDeclarationResult
	{
		return DeliveryDeclarationResult::failure(self::NOT_IMPLEMENTED);
	}
}
