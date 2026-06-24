<?php

namespace App\Tests\Tools\Delivery;

use App\Enum\ShippingDeclarationStatus;
use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\ConnectionResult;
use App\Service\Delivery\Dto\DeliveryDeclarationResult;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\DeliveryTrackingResult;
use App\Service\Delivery\Dto\PriceResult;
use App\Service\Delivery\Dto\ReferenceSyncResult;
use App\Service\Delivery\Dto\ScanSheetResult;
use App\Service\Delivery\Dto\WarehouseQuery;
use App\Service\Delivery\Provider\CarrierSettingField;
use App\Service\Delivery\Provider\DeliveryAddressProviderInterface;
use App\Service\Delivery\Provider\DeliveryPricingProviderInterface;
use App\Service\Delivery\Provider\DeliveryProviderInterface;
use App\Service\Delivery\Provider\DeliveryScanSheetProviderInterface;
use App\Service\ExternalApi\ExternalApiRequestContext;
use Closure;
use DateTimeImmutable;

/**
 * Test double for {@see DeliveryProviderInterface} (and the address capability). Lives
 * under tests/ so it is never wired into the application container. Behaviour is fully
 * controllable so orchestration logic (success, failure, thrown errors, status mapping,
 * reference sync) can be exercised without any real carrier API.
 */
final class FakeDeliveryProvider implements DeliveryProviderInterface, DeliveryAddressProviderInterface, DeliveryPricingProviderInterface, DeliveryScanSheetProviderInterface
{
	public int $scanSheetCalls = 0;

	public int $createCalls = 0;
	public int $trackCalls = 0;
	public int $cancelCalls = 0;
	public ?DeliveryShipmentRequest $lastRequest = null;
	public ?CarrierCredentials $lastCredentials = null;

	/**
	 * @param Closure(DeliveryShipmentRequest, CarrierCredentials): DeliveryDeclarationResult|null $createHandler
	 */
	public function __construct(
		private readonly string $code = 'fake',
		private readonly ?Closure $createHandler = null,
		private readonly ?DeliveryTrackingResult $trackResult = null,
		private readonly ?ReferenceSyncResult $syncResult = null,
	)
	{
	}

	public function syncReferenceData(CarrierCredentials $credentials): ReferenceSyncResult
	{
		return $this->syncResult ?? ReferenceSyncResult::success([], []);
	}

	public function searchCities(string $query, CarrierCredentials $credentials): array
	{
		return [];
	}

	public function listWarehouses(string $cityRef, WarehouseQuery $query, CarrierCredentials $credentials): array
	{
		return [];
	}

	public function getPrice(DeliveryShipmentRequest $request, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): PriceResult
	{
		$codFee = $request->option('codAmount') !== null ? '7.0000' : null;

		return PriceResult::success('42.0000', 'UAH', $codFee);
	}

	public function getDeliveryDate(DeliveryShipmentRequest $request, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): ?DateTimeImmutable
	{
		return new DateTimeImmutable('2026-01-20');
	}

	public function createScanSheet(array $externalRefs, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): ScanSheetResult
	{
		++$this->scanSheetCalls;

		return ScanSheetResult::success('SS-' . count($externalRefs), 'ss-ref', $externalRefs);
	}

	public function getCode(): string
	{
		return $this->code;
	}

	public function getSettingFields(): array
	{
		return [
			new CarrierSettingField('apiKey', 'delivery.field.api_key', CarrierSettingField::TYPE_PASSWORD, sensitive: true, required: true),
			new CarrierSettingField('senderCity', 'delivery.field.sender_city'),
		];
	}

	public function testConnection(CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): ConnectionResult
	{
		return $credentials->has('apiKey')
			? ConnectionResult::success()
			: ConnectionResult::failure('Missing API key.');
	}

	public function createDeclaration(DeliveryShipmentRequest $request, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryDeclarationResult
	{
		++$this->createCalls;
		$this->lastRequest = $request;
		$this->lastCredentials = $credentials;

		if ($this->createHandler !== null) {
			return ($this->createHandler)($request, $credentials);
		}

		$number = sprintf('FAKE%010d', $this->createCalls);

		return DeliveryDeclarationResult::success(
			externalNumber: $number,
			externalId: 'ref-' . $number,
			trackingUrl: 'https://tracking.example/' . $number,
			cost: '50.0000',
			currencyCode: 'UAH',
			rawResponse: ['number' => $number],
		);
	}

	public function trackStatus(string $externalNumber, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryTrackingResult
	{
		++$this->trackCalls;

		return $this->trackResult ?? DeliveryTrackingResult::of(
			ShippingDeclarationStatus::IN_TRANSIT,
			carrierStatus: 'In transit',
			rawResponse: ['number' => $externalNumber],
		);
	}

	public function cancelDeclaration(string $externalId, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryDeclarationResult
	{
		++$this->cancelCalls;

		return DeliveryDeclarationResult::success(externalNumber: $externalId, externalId: $externalId);
	}
}
