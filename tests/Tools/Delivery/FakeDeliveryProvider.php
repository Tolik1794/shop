<?php

namespace App\Tests\Tools\Delivery;

use App\Enum\ShippingDeclarationStatus;
use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\DeliveryDeclarationResult;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\DeliveryTrackingResult;
use App\Service\Delivery\Provider\CarrierSettingField;
use App\Service\Delivery\Provider\DeliveryProviderInterface;
use Closure;

/**
 * Test double for {@see DeliveryProviderInterface}. Lives under tests/ so it is
 * never wired into the application container. Behaviour is fully controllable so
 * orchestration logic (success, failure, thrown errors, status mapping) can be
 * exercised without any real carrier API.
 */
final class FakeDeliveryProvider implements DeliveryProviderInterface
{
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
	)
	{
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

	public function createDeclaration(DeliveryShipmentRequest $request, CarrierCredentials $credentials): DeliveryDeclarationResult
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

	public function trackStatus(string $externalNumber, CarrierCredentials $credentials): DeliveryTrackingResult
	{
		++$this->trackCalls;

		return $this->trackResult ?? DeliveryTrackingResult::of(
			ShippingDeclarationStatus::IN_TRANSIT,
			carrierStatus: 'In transit',
			rawResponse: ['number' => $externalNumber],
		);
	}

	public function cancelDeclaration(string $externalId, CarrierCredentials $credentials): DeliveryDeclarationResult
	{
		++$this->cancelCalls;

		return DeliveryDeclarationResult::success(externalNumber: $externalId, externalId: $externalId);
	}
}
