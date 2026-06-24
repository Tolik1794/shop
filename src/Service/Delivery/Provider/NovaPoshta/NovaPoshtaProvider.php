<?php

namespace App\Service\Delivery\Provider\NovaPoshta;

use App\Enum\ShippingDeclarationStatus;
use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\CityOption;
use App\Service\Delivery\Dto\ConnectionResult;
use App\Service\Delivery\Dto\ContactPersonOption;
use App\Service\Delivery\Dto\CounterpartyOption;
use App\Service\Delivery\Dto\DeliveryDeclarationResult;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\DeliveryTrackingResult;
use App\Service\Delivery\Dto\PriceResult;
use App\Service\Delivery\Dto\ReferenceSyncResult;
use App\Service\Delivery\Dto\ReferenceWarehouseRow;
use App\Service\Delivery\Dto\ScanSheetResult;
use App\Service\Delivery\Dto\WarehouseOption;
use App\Service\Delivery\Dto\WarehouseQuery;
use App\Service\Delivery\Provider\CarrierSettingField;
use App\Service\Delivery\Provider\DeliveryAddressProviderInterface;
use App\Service\Delivery\Provider\DeliveryContactProviderInterface;
use App\Service\Delivery\Provider\DeliveryPricingProviderInterface;
use App\Service\Delivery\Provider\DeliverySenderProviderInterface;
use App\Service\Delivery\Provider\DeliveryProviderInterface;
use App\Service\Delivery\Provider\DeliveryScanSheetProviderInterface;
use App\Service\ExternalApi\ExternalApiRequestContext;
use DateTimeImmutable;

/**
 * Nova Poshta delivery provider (InternetDocument API).
 *
 * Sender references come from the per-store settings (passed through as request
 * options); the recipient city/warehouse refs come from the request recipient
 * attributes, while the recipient counterparty + contact person are created on
 * the fly via Counterparty/save (PrivatePerson, keyed by phone) before the
 * waybill is saved. The API key is read from the encrypted credentials. The
 * adapter normalizes Nova Poshta StatusCode values onto {@see ShippingDeclarationStatus}.
 *
 * Live use requires a real API key and structured recipient city/warehouse refs;
 * resolving free-text recipient addresses to Nova Poshta refs is out of scope for
 * this adapter and should populate the recipient attributes upstream.
 */
class NovaPoshtaProvider implements DeliveryProviderInterface, DeliveryAddressProviderInterface, DeliveryContactProviderInterface, DeliverySenderProviderInterface, DeliveryPricingProviderInterface, DeliveryScanSheetProviderInterface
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

	public function testConnection(CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): ConnectionResult
	{
		$apiKey = $credentials->get('apiKey');
		if ($apiKey === null || $apiKey === '') {
			return ConnectionResult::failure('Nova Poshta API key is missing.');
		}

		// Listing the sender counterparties is a cheap call that requires a valid key.
		$response = $this->client->call($apiKey, 'Counterparty', 'getCounterparties', [
			'CounterpartyProperty' => 'Sender',
			'Page' => '1',
		], $context);

		return ($response['success'] ?? false) === true
			? ConnectionResult::success(null, $response)
			: ConnectionResult::failure($this->errorsToString($response), $response);
	}

	public function syncReferenceData(CarrierCredentials $credentials): ReferenceSyncResult
	{
		$apiKey = $credentials->require('apiKey');

		$cities = $this->fetchAllCities($apiKey);
		if ($cities === null) {
			return ReferenceSyncResult::failure('Nova Poshta city directory request failed.');
		}

		$warehouses = $this->fetchAllWarehouses($apiKey);
		if ($warehouses === null) {
			return ReferenceSyncResult::failure('Nova Poshta warehouse directory request failed.');
		}

		return ReferenceSyncResult::success($cities, $warehouses);
	}

	public function createDeclaration(DeliveryShipmentRequest $request, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryDeclarationResult
	{
		$apiKey = $credentials->require('apiKey');

		// Nova Poshta requires a recipient counterparty + contact person Ref on the waybill. They are
		// not stored on the order, so create (or reuse, by phone) a PrivatePerson recipient on the fly.
		$recipientResponse = $this->client->call($apiKey, 'Counterparty', 'save', $this->buildRecipientProperties($request), $context);
		$recipientData = $recipientResponse['data'][0] ?? [];
		$recipientRef = isset($recipientData['Ref']) ? (string) $recipientData['Ref'] : '';
		$contactRef = isset($recipientData['ContactPerson']['data'][0]['Ref'])
			? (string) $recipientData['ContactPerson']['data'][0]['Ref']
			: '';

		if (($recipientResponse['success'] ?? false) !== true || $recipientRef === '' || $contactRef === '') {
			return DeliveryDeclarationResult::failure($this->errorsToString($recipientResponse), $recipientResponse);
		}

		$response = $this->client->call($apiKey, 'InternetDocument', 'save', $this->buildSaveProperties($request, $recipientRef, $contactRef), $context);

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

	public function trackStatus(string $externalNumber, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryTrackingResult
	{
		$apiKey = $credentials->require('apiKey');

		$response = $this->client->call($apiKey, 'TrackingDocument', 'getStatusDocuments', [
			'Documents' => [['DocumentNumber' => $externalNumber]],
		], $context);

		if (($response['success'] ?? false) !== true) {
			return DeliveryTrackingResult::failure($this->errorsToString($response), $response);
		}

		$data = $response['data'][0] ?? [];

		// An empty row (no document returned) is treated as a transient miss, not a deletion, so a
		// momentary blank Nova Poshta response cannot wrongly flip a live waybill. A genuinely
		// deleted/unknown waybill comes back with an explicit StatusCode (2/3) mapped below.
		if ($data === []) {
			return DeliveryTrackingResult::failure($this->errorsToString($response), $response);
		}

		return DeliveryTrackingResult::of(
			$this->mapStatus(isset($data['StatusCode']) ? (string) $data['StatusCode'] : ''),
			carrierStatus: isset($data['Status']) ? (string) $data['Status'] : null,
			estimatedDeliveryDate: $this->parseDate($data['ScheduledDeliveryDate'] ?? null),
			rawResponse: $response,
		);
	}

	public function cancelDeclaration(string $externalId, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): DeliveryDeclarationResult
	{
		$apiKey = $credentials->require('apiKey');

		$response = $this->client->call($apiKey, 'InternetDocument', 'delete', ['DocumentRefs' => $externalId], $context);

		return ($response['success'] ?? false) === true
			? DeliveryDeclarationResult::success(externalNumber: $externalId, externalId: $externalId, rawResponse: $response)
			: DeliveryDeclarationResult::failure($this->errorsToString($response), $response);
	}

	public function getPrice(DeliveryShipmentRequest $request, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): PriceResult
	{
		$apiKey = $credentials->require('apiKey');

		$properties = array_filter([
			'CitySender' => $request->option('senderCityRef'),
			'CityRecipient' => $request->recipient->attribute('cityRef'),
			'Weight' => $this->weight($request),
			'ServiceType' => $request->option('serviceType', 'WarehouseWarehouse'),
			'Cost' => $request->declaredValue ?? '0',
			'CargoType' => $request->option('cargoType', 'Cargo'),
			'SeatsAmount' => (string) ($request->option('defaultSeats') ?? max(1, count($request->parcels))),
		], static fn ($value): bool => $value !== null && $value !== '');

		$codAmount = $request->option('codAmount');
		if ($codAmount !== null && (float) $codAmount > 0) {
			// getDocumentPrice estimates the COD commission via RedeliveryCalculate.
			// BackwardDeliveryData is the document-creation (save) parameter and triggers
			// RecipientsPhone validation that fails the price estimate.
			$properties['RedeliveryCalculate'] = [
				'CargoType' => 'Money',
				// RedeliveryCalculate.Amount must be a numeric value (not a "6840.00" string);
				// round to whole hryvnia for the COD commission estimate.
				'Amount' => (int) round((float) $codAmount),
			];
		}

		$response = $this->client->call($apiKey, 'InternetDocument', 'getDocumentPrice', $properties, $context);

		if (($response['success'] ?? false) !== true) {
			return PriceResult::failure($this->errorsToString($response), $response);
		}

		$data = $response['data'][0] ?? [];
		if (!isset($data['Cost'])) {
			return PriceResult::failure($this->errorsToString($response), $response);
		}

		return PriceResult::success(
			cost: number_format((float) $data['Cost'], 4, '.', ''),
			currencyCode: 'UAH',
			codFee: $this->parseCodFee($data),
			rawResponse: $response,
		);
	}

	public function getDeliveryDate(DeliveryShipmentRequest $request, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): ?DateTimeImmutable
	{
		$apiKey = $credentials->require('apiKey');

		$properties = array_filter([
			'ServiceType' => $request->option('serviceType', 'WarehouseWarehouse'),
			'CitySender' => $request->option('senderCityRef'),
			'CityRecipient' => $request->recipient->attribute('cityRef'),
			'DateTime' => (new DateTimeImmutable())->format('d.m.Y'),
		], static fn ($value): bool => $value !== null && $value !== '');

		$response = $this->client->call($apiKey, 'InternetDocument', 'getDocumentDeliveryDate', $properties, $context);

		if (($response['success'] ?? false) !== true) {
			return null;
		}

		$data = $response['data'][0] ?? [];
		$value = $data['DeliveryDate']['date'] ?? ($data['DeliveryDate'] ?? null);

		return is_string($value) ? $this->parseDate($value) : null;
	}

	public function createScanSheet(array $externalRefs, CarrierCredentials $credentials, ?ExternalApiRequestContext $context = null): ScanSheetResult
	{
		$apiKey = $credentials->require('apiKey');

		$refs = array_values(array_filter(array_map(static fn ($ref): string => (string) $ref, $externalRefs), static fn (string $ref): bool => $ref !== ''));
		if ($refs === []) {
			return ScanSheetResult::failure('No waybill references to register.');
		}

		$response = $this->client->call($apiKey, 'ScanSheet', 'insertDocuments', [
			'DocumentRefs' => $refs,
			'Date' => (new DateTimeImmutable())->format('d.m.Y'),
		], $context);

		if (($response['success'] ?? false) !== true) {
			return ScanSheetResult::failure($this->errorsToString($response), $response);
		}

		$data = $response['data'][0] ?? $response['data'] ?? [];
		$number = isset($data['Number']) ? (string) $data['Number'] : '';

		return ScanSheetResult::success(
			externalNumber: $number,
			externalRef: isset($data['Ref']) ? (string) $data['Ref'] : null,
			assignedNumbers: $refs,
			rawResponse: $response,
		);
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

	public function listSenderCounterparties(CarrierCredentials $credentials): array
	{
		$apiKey = $credentials->require('apiKey');

		$response = $this->client->call($apiKey, 'Counterparty', 'getCounterparties', [
			'CounterpartyProperty' => 'Sender',
			'Page' => '1',
		]);

		if (($response['success'] ?? false) !== true) {
			return [];
		}

		$senders = [];
		foreach ($response['data'] ?? [] as $row) {
			if (!is_array($row) || !isset($row['Ref'])) {
				continue;
			}

			$name = isset($row['Description']) && (string) $row['Description'] !== ''
				? (string) $row['Description']
				: (string) ($row['CounterpartyFullName'] ?? '');

			$senders[] = new CounterpartyOption((string) $row['Ref'], $name);
		}

		return $senders;
	}

	public function listSenderContacts(string $counterpartyRef, CarrierCredentials $credentials): array
	{
		$apiKey = $credentials->require('apiKey');

		$response = $this->client->call($apiKey, 'Counterparty', 'getCounterpartyContactPersons', [
			'Ref' => $counterpartyRef,
			'Page' => '1',
		]);

		if (($response['success'] ?? false) !== true) {
			return [];
		}

		$contacts = [];
		foreach ($response['data'] ?? [] as $row) {
			if (!is_array($row) || !isset($row['Ref'])) {
				continue;
			}

			$name = isset($row['Description']) && (string) $row['Description'] !== ''
				? (string) $row['Description']
				: trim(sprintf('%s %s %s', $row['LastName'] ?? '', $row['FirstName'] ?? '', $row['MiddleName'] ?? ''));

			$phone = isset($row['Phones']) && (string) $row['Phones'] !== '' ? (string) $row['Phones'] : null;

			$contacts[] = new ContactPersonOption((string) $row['Ref'], $name !== '' ? $name : (string) $row['Ref'], $phone);
		}

		return $contacts;
	}

	/**
	 * Fetches one reference page, retrying transient failures. Returns the row array, or
	 * null when the page keeps failing — callers must abort the sync rather than cache a
	 * partial directory (Nova Poshta throttles long paginations with a success=false page).
	 *
	 * @return array<int, mixed>|null
	 */
	private function fetchReferencePage(string $apiKey, string $method, int $page, int $limit): ?array
	{
		for ($attempt = 1; $attempt <= 3; ++$attempt) {
			$response = $this->client->call($apiKey, 'Address', $method, [
				'Page' => (string) $page,
				'Limit' => (string) $limit,
			]);

			if (($response['success'] ?? false) === true) {
				return is_array($response['data'] ?? null) ? $response['data'] : [];
			}

			if ($attempt < 3) {
				usleep(750_000 * $attempt); // 0.75s, then 1.5s backoff
			}
		}

		return null;
	}

	/**
	 * Pages through the full Nova Poshta city directory for caching.
	 *
	 * @return CityOption[]|null null when a page keeps failing (abort, keep old cache)
	 */
	private function fetchAllCities(string $apiKey): ?array
	{
		$cities = [];
		$page = 1;
		$limit = 500;

		do {
			$rows = $this->fetchReferencePage($apiKey, 'getCities', $page, $limit);
			if ($rows === null) {
				return null;
			}

			foreach ($rows as $row) {
				if (!is_array($row) || !isset($row['Ref'])) {
					continue;
				}

				$cities[] = new CityOption(
					(string) $row['Ref'],
					(string) ($row['Description'] ?? ''),
					isset($row['AreaDescription']) ? (string) $row['AreaDescription'] : null,
				);
			}

			++$page;
		} while (count($rows) >= $limit && $page <= 1000);

		return $cities;
	}

	/**
	 * Pages through the full Nova Poshta warehouse directory for caching.
	 *
	 * @return ReferenceWarehouseRow[]|null null when a page keeps failing (abort, keep old cache)
	 */
	private function fetchAllWarehouses(string $apiKey): ?array
	{
		$warehouses = [];
		$page = 1;
		$limit = 500;

		do {
			$rows = $this->fetchReferencePage($apiKey, 'getWarehouses', $page, $limit);
			if ($rows === null) {
				return null;
			}

			foreach ($rows as $row) {
				if (!is_array($row) || !isset($row['Ref'], $row['CityRef'])) {
					continue;
				}

				$maxWeight = $this->toPositiveFloat($row['PlaceMaxWeightAllowed'] ?? null);
				$maxVolume = $this->dimsToLiters($row['ReceivingLimitationsOnDimensions'] ?? null);

				$warehouses[] = new ReferenceWarehouseRow(
					cityRef: (string) $row['CityRef'],
					ref: (string) $row['Ref'],
					name: (string) ($row['Description'] ?? ''),
					type: $this->warehouseType($row),
					number: isset($row['Number']) ? (string) $row['Number'] : null,
					address: isset($row['ShortAddress']) ? (string) $row['ShortAddress'] : null,
					maxWeightKg: $maxWeight !== null ? number_format($maxWeight, 3, '.', '') : null,
					maxVolumeLiters: $maxVolume !== null ? number_format($maxVolume, 3, '.', '') : null,
				);
			}

			++$page;
		} while (count($rows) >= $limit && $page <= 5000);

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
	 * Converts a Nova Poshta dimension limit (centimeters) to liters; null when unknown.
	 * 1 liter = 1000 cm³, so the cm³ product is divided by 1000.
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

		return $width * $height * $length / 1000.0;
	}

	private function withinLimit(?float $orderValue, ?float $limit): bool
	{
		if ($orderValue === null || $limit === null) {
			return true;
		}

		return $orderValue <= $limit + 0.0001;
	}

	/**
	 * Builds the recipient counterparty (PrivatePerson) payload for Counterparty/save. Nova Poshta
	 * keys private recipients by phone, so repeated generations reuse the same counterparty/contact.
	 *
	 * @return array<string, mixed>
	 */
	private function buildRecipientProperties(DeliveryShipmentRequest $request): array
	{
		$recipient = $request->recipient;
		[$lastName, $firstName, $middleName] = $this->splitFullName($recipient->name);

		return array_filter([
			'CounterpartyProperty' => 'Recipient',
			'CounterpartyType' => 'PrivatePerson',
			'FirstName' => $firstName,
			'LastName' => $lastName,
			'MiddleName' => $middleName,
			'Phone' => $recipient->phone,
		], static fn ($value): bool => $value !== null && $value !== '');
	}

	/**
	 * Splits a recipient full name into [LastName, FirstName, MiddleName] using the Ukrainian
	 * "Прізвище Ім'я По-батькові" order Nova Poshta expects. Both surname and first name are
	 * required by the API, so when only one token is present it is used for both.
	 *
	 * @return array{0: string, 1: string, 2: string}
	 */
	private function splitFullName(?string $name): array
	{
		$parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

		$lastName = $parts[0] ?? '';
		$firstName = $parts[1] ?? $lastName;
		$middleName = $parts[2] ?? '';

		return [$lastName, $firstName, $middleName];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function buildSaveProperties(DeliveryShipmentRequest $request, string $recipientRef, string $contactRef): array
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
			// Recipient: city/warehouse refs from the order; counterparty/contact refs created above.
			'CityRecipient' => $recipient->attribute('cityRef'),
			'Recipient' => $recipientRef,
			'RecipientAddress' => $recipient->attribute('warehouseRef'),
			'ContactRecipient' => $contactRef,
			'RecipientsPhone' => $recipient->phone,
		];

		// Cash on delivery (накладений платіж): recipient pays, money returned to the sender.
		$codAmount = $request->option('codAmount');
		if ($codAmount !== null && (float) $codAmount > 0) {
			$properties['BackwardDeliveryData'] = [[
				'PayerType' => 'Recipient',
				'CargoType' => 'Money',
				'RedeliveryString' => (string) $codAmount,
			]];
		}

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

	/**
	 * @param array<string, mixed> $data
	 */
	private function parseCodFee(array $data): ?string
	{
		foreach (['CostRedelivery', 'RedeliveryCost', 'BackwardDeliveryCost', 'CostOnRedelivery'] as $key) {
			if (isset($data[$key]) && is_numeric($data[$key])) {
				return number_format((float) $data[$key], 4, '.', '');
			}
		}

		return null;
	}

	private function mapStatus(string $statusCode): ShippingDeclarationStatus
	{
		return match ($statusCode) {
			'9', '10', '11', '106' => ShippingDeclarationStatus::DELIVERED,
			'5', '6', '7', '8', '41', '101', '104' => ShippingDeclarationStatus::IN_TRANSIT,
			'102', '103', '111' => ShippingDeclarationStatus::RETURNED,
			'105', '107' => ShippingDeclarationStatus::CANCELED,
			// 2 = Видалено, 3 = Номер не знайдено: the waybill no longer exists at Nova Poshta.
			'2', '3' => ShippingDeclarationStatus::DELETED,
			default => ShippingDeclarationStatus::CREATED,
		};
	}

	private function parseDate(mixed $value): ?DateTimeImmutable
	{
		if (!is_string($value) || trim($value) === '') {
			return null;
		}

		foreach (['Y-m-d H:i:s.u', 'Y-m-d H:i:s', 'd.m.Y H:i:s', 'd.m.Y', 'Y-m-d'] as $format) {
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
		// Prefer real errors; fall back to warnings only when there are no errors, so
		// informational warnings (e.g. "DateTime is set to current") don't pollute the message.
		$errors = array_filter((array) ($response['errors'] ?? []));
		$warnings = array_filter((array) ($response['warnings'] ?? []));
		$messages = $errors !== [] ? $errors : $warnings;

		$messages = array_filter(array_map(static fn ($message): string => is_scalar($message) ? (string) $message : '', $messages));

		return $messages === [] ? 'Nova Poshta request failed.' : implode('; ', $messages);
	}
}
