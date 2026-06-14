<?php

namespace App\Service\Delivery\Provider\NovaPoshta;

use App\Enum\ShippingDeclarationStatus;
use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\CityOption;
use App\Service\Delivery\Dto\DeliveryDeclarationResult;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\DeliveryTrackingResult;
use App\Service\Delivery\Dto\WarehouseOption;
use App\Service\Delivery\Dto\WarehouseQuery;
use App\Service\Delivery\Provider\CarrierSettingField;
use App\Service\Delivery\Provider\DeliveryAddressProviderInterface;
use App\Service\Delivery\Provider\DeliveryProviderInterface;
use DateTimeImmutable;

/**
 * Nova Poshta delivery provider (InternetDocument API).
 *
 * Sender references come from the per-store settings (passed through as request
 * options); recipient references come from the request recipient attributes.
 * The API key is read from the encrypted credentials. The adapter normalizes
 * Nova Poshta StatusCode values onto {@see ShippingDeclarationStatus}.
 *
 * Live use requires a real API key and structured recipient references
 * (city/warehouse refs); resolving free-text recipient addresses to Nova Poshta
 * refs is out of scope for this adapter and should populate the recipient
 * attributes upstream.
 */
class NovaPoshtaProvider implements DeliveryProviderInterface, DeliveryAddressProviderInterface
{
	public function __construct(private readonly NovaPoshtaApiClient $client)
	{
	}

	public function getCode(): string
	{
		return 'nova_poshta';
	}

	public function getSettingFields(): array
	{
		return [
			new CarrierSettingField('apiKey', 'delivery.field.api_key', CarrierSettingField::TYPE_PASSWORD, sensitive: true, required: true, section: CarrierSettingField::SECTION_CONNECTION),
			new CarrierSettingField('senderRef', 'delivery.field.np_sender_ref', required: true, help: 'delivery.field.np_ref_help', section: CarrierSettingField::SECTION_CONNECTION),
			new CarrierSettingField('senderContactRef', 'delivery.field.np_sender_contact_ref', required: true, scope: CarrierSettingField::SCOPE_DISPATCH, section: CarrierSettingField::SECTION_DISPATCH),
			new CarrierSettingField('senderCityRef', 'delivery.field.np_sender_city_ref', required: true, scope: CarrierSettingField::SCOPE_DISPATCH, section: CarrierSettingField::SECTION_DISPATCH),
			new CarrierSettingField('senderWarehouseRef', 'delivery.field.np_sender_warehouse_ref', required: true, scope: CarrierSettingField::SCOPE_DISPATCH, section: CarrierSettingField::SECTION_DISPATCH),
			new CarrierSettingField('serviceType', 'delivery.field.np_service_type', help: 'delivery.field.np_service_type_help'),
			new CarrierSettingField('payerType', 'delivery.field.np_payer_type'),
			new CarrierSettingField('paymentMethod', 'delivery.field.np_payment_method'),
			new CarrierSettingField('cargoType', 'delivery.field.np_cargo_type'),
			new CarrierSettingField('defaultWeight', 'delivery.field.np_default_weight'),
			new CarrierSettingField('defaultSeats', 'delivery.field.np_default_seats'),
			new CarrierSettingField('defaultDescription', 'delivery.field.np_default_description'),
		];
	}

	public function createDeclaration(DeliveryShipmentRequest $request, CarrierCredentials $credentials): DeliveryDeclarationResult
	{
		$apiKey = $credentials->require('apiKey');

		$response = $this->client->call($apiKey, 'InternetDocument', 'save', $this->buildSaveProperties($request));

		if (($response['success'] ?? false) !== true) {
			return DeliveryDeclarationResult::failure($this->errorsToString($response), $response);
		}

		$data = $response['data'][0] ?? [];
		$number = isset($data['IntDocNumber']) ? (string) $data['IntDocNumber'] : '';

		return DeliveryDeclarationResult::success(
			externalNumber: $number,
			externalId: isset($data['Ref']) ? (string) $data['Ref'] : null,
			trackingUrl: $number !== '' ? 'https://novaposhta.ua/tracking/?cargo_number=' . $number : null,
			cost: isset($data['CostOnSite']) ? number_format((float) $data['CostOnSite'], 4, '.', '') : null,
			currencyCode: 'UAH',
			estimatedDeliveryDate: $this->parseDate($data['EstimatedDeliveryDate'] ?? null),
			rawResponse: $response,
		);
	}

	public function trackStatus(string $externalNumber, CarrierCredentials $credentials): DeliveryTrackingResult
	{
		$apiKey = $credentials->require('apiKey');

		$response = $this->client->call($apiKey, 'TrackingDocument', 'getStatusDocuments', [
			'Documents' => [['DocumentNumber' => $externalNumber]],
		]);

		if (($response['success'] ?? false) !== true) {
			return DeliveryTrackingResult::failure($this->errorsToString($response), $response);
		}

		$data = $response['data'][0] ?? [];

		return DeliveryTrackingResult::of(
			$this->mapStatus(isset($data['StatusCode']) ? (string) $data['StatusCode'] : ''),
			carrierStatus: isset($data['Status']) ? (string) $data['Status'] : null,
			estimatedDeliveryDate: $this->parseDate($data['ScheduledDeliveryDate'] ?? null),
			rawResponse: $response,
		);
	}

	public function cancelDeclaration(string $externalId, CarrierCredentials $credentials): DeliveryDeclarationResult
	{
		$apiKey = $credentials->require('apiKey');

		$response = $this->client->call($apiKey, 'InternetDocument', 'delete', ['DocumentRefs' => $externalId]);

		return ($response['success'] ?? false) === true
			? DeliveryDeclarationResult::success(externalNumber: $externalId, externalId: $externalId, rawResponse: $response)
			: DeliveryDeclarationResult::failure($this->errorsToString($response), $response);
	}

	public function searchCities(string $query, CarrierCredentials $credentials): array
	{
		$apiKey = $credentials->require('apiKey');

		$response = $this->client->call($apiKey, 'Address', 'getCities', [
			'FindByString' => $query,
			'Limit' => '30',
		]);

		if (($response['success'] ?? false) !== true) {
			return [];
		}

		$cities = [];
		foreach ($response['data'] ?? [] as $row) {
			if (!is_array($row) || !isset($row['Ref'])) {
				continue;
			}

			$cities[] = new CityOption(
				(string) $row['Ref'],
				(string) ($row['Description'] ?? ''),
				isset($row['AreaDescription']) ? (string) $row['AreaDescription'] : null,
			);
		}

		return $cities;
	}

	public function listWarehouses(string $cityRef, WarehouseQuery $query, CarrierCredentials $credentials): array
	{
		$apiKey = $credentials->require('apiKey');

		$properties = ['CityRef' => $cityRef, 'Limit' => (string) $query->limit];
		if ($query->query !== null && $query->query !== '') {
			$properties['FindByString'] = $query->query;
		}

		$response = $this->client->call($apiKey, 'Address', 'getWarehouses', $properties);

		if (($response['success'] ?? false) !== true) {
			return [];
		}

		$weightLimit = $query->weightKg !== null ? (float) $query->weightKg : null;
		$volumeLimit = $query->volumeLiters !== null ? (float) $query->volumeLiters : null;

		$warehouses = [];
		foreach ($response['data'] ?? [] as $row) {
			if (!is_array($row) || !isset($row['Ref'])) {
				continue;
			}

			$type = $this->warehouseType($row);
			if (!$this->matchesType($type, $query->type)) {
				continue;
			}

			$maxWeight = $this->toPositiveFloat($row['PlaceMaxWeightAllowed'] ?? null);
			$maxVolume = $this->dimsToLiters($row['ReceivingLimitationsOnDimensions'] ?? null);

			$warehouses[] = new WarehouseOption(
				ref: (string) $row['Ref'],
				name: (string) ($row['Description'] ?? ''),
				type: $type,
				number: isset($row['Number']) ? (string) $row['Number'] : null,
				maxWeightKg: $maxWeight !== null ? number_format($maxWeight, 3, '.', '') : null,
				maxVolumeLiters: $maxVolume !== null ? number_format($maxVolume, 3, '.', '') : null,
				address: isset($row['ShortAddress']) ? (string) $row['ShortAddress'] : null,
				fits: $this->withinLimit($weightLimit, $maxWeight) && $this->withinLimit($volumeLimit, $maxVolume),
			);
		}

		return $warehouses;
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function warehouseType(array $row): string
	{
		$category = isset($row['CategoryOfWarehouse']) ? (string) $row['CategoryOfWarehouse'] : '';

		return strcasecmp($category, 'Postomat') === 0 ? WarehouseOption::TYPE_POSTOMAT : WarehouseOption::TYPE_BRANCH;
	}

	private function matchesType(string $type, string $requested): bool
	{
		return match ($requested) {
			WarehouseQuery::TYPE_POSTOMAT => $type === WarehouseOption::TYPE_POSTOMAT,
			WarehouseQuery::TYPE_BRANCH => $type === WarehouseOption::TYPE_BRANCH,
			default => true,
		};
	}

	private function toPositiveFloat(mixed $value): ?float
	{
		if ($value === null || $value === '') {
			return null;
		}

		$float = (float) $value;

		return $float > 0 ? $float : null;
	}

	/**
	 * Converts a Nova Poshta dimension limit (meters) to liters; null when unknown.
	 */
	private function dimsToLiters(mixed $dims): ?float
	{
		if (!is_array($dims)) {
			return null;
		}

		$width = $this->toPositiveFloat($dims['Width'] ?? null);
		$height = $this->toPositiveFloat($dims['Height'] ?? null);
		$length = $this->toPositiveFloat($dims['Length'] ?? null);

		if ($width === null || $height === null || $length === null) {
			return null;
		}

		return $width * $height * $length * 1000.0;
	}

	private function withinLimit(?float $orderValue, ?float $limit): bool
	{
		if ($orderValue === null || $limit === null) {
			return true;
		}

		return $orderValue <= $limit + 0.0001;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function buildSaveProperties(DeliveryShipmentRequest $request): array
	{
		$recipient = $request->recipient;

		$properties = [
			'PayerType' => $request->option('payerType', 'Recipient'),
			'PaymentMethod' => $request->option('paymentMethod', 'Cash'),
			'CargoType' => $request->option('cargoType', 'Cargo'),
			'ServiceType' => $request->option('serviceType', 'WarehouseWarehouse'),
			'Weight' => $this->weight($request),
			'SeatsAmount' => (string) ($request->option('defaultSeats') ?? max(1, count($request->parcels))),
			'Description' => $this->description($request),
			'Cost' => $request->declaredValue ?? '0',
			'DateTime' => (new DateTimeImmutable())->format('d.m.Y'),
			// Sender (from store carrier settings).
			'CitySender' => $request->option('senderCityRef'),
			'Sender' => $request->option('senderRef'),
			'SenderAddress' => $request->option('senderWarehouseRef'),
			'ContactSender' => $request->option('senderContactRef'),
			'SendersPhone' => $request->option('sendersPhone'),
			// Recipient (from order; Nova Poshta refs expected in recipient attributes).
			'CityRecipient' => $recipient->attribute('cityRef'),
			'Recipient' => $recipient->attribute('recipientRef'),
			'RecipientAddress' => $recipient->attribute('warehouseRef'),
			'ContactRecipient' => $recipient->attribute('contactRef'),
			'RecipientsPhone' => $recipient->phone,
		];

		// Drop empty values so Nova Poshta validation reports only genuinely missing data.
		return array_filter($properties, static fn ($value): bool => $value !== null && $value !== '');
	}

	private function weight(DeliveryShipmentRequest $request): string
	{
		$total = 0.0;
		foreach ($request->parcels as $parcel) {
			$total += (float) ($parcel->weight ?? 0);
		}

		if ($total > 0) {
			return number_format($total, 3, '.', '');
		}

		return (string) ($request->option('defaultWeight') ?? '0.5');
	}

	private function description(DeliveryShipmentRequest $request): string
	{
		$first = $request->parcels[0]->description ?? null;

		return $first ?? (string) ($request->option('defaultDescription') ?? 'Goods');
	}

	private function mapStatus(string $statusCode): ShippingDeclarationStatus
	{
		return match ($statusCode) {
			'9', '10', '11', '106' => ShippingDeclarationStatus::DELIVERED,
			'5', '6', '7', '8', '41', '101', '104' => ShippingDeclarationStatus::IN_TRANSIT,
			'102', '103', '111' => ShippingDeclarationStatus::RETURNED,
			'105', '107' => ShippingDeclarationStatus::CANCELED,
			default => ShippingDeclarationStatus::CREATED,
		};
	}

	private function parseDate(mixed $value): ?DateTimeImmutable
	{
		if (!is_string($value) || trim($value) === '') {
			return null;
		}

		foreach (['Y-m-d H:i:s', 'd.m.Y H:i:s', 'd.m.Y', 'Y-m-d'] as $format) {
			$date = DateTimeImmutable::createFromFormat($format, trim($value));
			if ($date instanceof DateTimeImmutable) {
				return $date;
			}
		}

		return null;
	}

	/**
	 * @param array<string, mixed> $response
	 */
	private function errorsToString(array $response): string
	{
		$errors = $response['errors'] ?? [];
		$warnings = $response['warnings'] ?? [];
		$messages = array_merge(is_array($errors) ? $errors : [], is_array($warnings) ? $warnings : []);

		$messages = array_filter(array_map(static fn ($message): string => is_scalar($message) ? (string) $message : '', $messages));

		return $messages === [] ? 'Nova Poshta request failed.' : implode('; ', $messages);
	}
}
