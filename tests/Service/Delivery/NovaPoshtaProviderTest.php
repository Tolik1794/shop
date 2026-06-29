<?php

namespace App\Tests\Service\Delivery;

use App\Enum\ShippingDeclarationStatus;
use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\ShipmentParcel;
use App\Service\Delivery\Dto\ShipmentParty;
use App\Service\Delivery\Dto\WarehouseQuery;
use App\Service\Delivery\Provider\NovaPoshta\NovaPoshtaApiClient;
use App\Service\Delivery\Provider\NovaPoshta\NovaPoshtaProvider;
use App\Service\ExternalApi\ExternalApiPayloadFormatter;
use App\Service\ExternalApi\ExternalApiPayloadRedactor;
use App\Service\ExternalApi\ExternalApiRequestRecorder;
use App\Service\Observability\SentryBreadcrumbRecorder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class NovaPoshtaProviderTest extends TestCase
{
	public function testCreateDeclarationParsesSuccess(): void
	{
		$provider = $this->provider([
			$this->recipientResponse(),
			$this->json([
				'success' => true,
				'data' => [[
					'Ref' => 'ref-1',
					'IntDocNumber' => '59000000000001',
					'CostOnSite' => 75,
					'EstimatedDeliveryDate' => '2026-06-20 00:00:00',
				]],
				'errors' => [],
			]),
		]);

		$result = $provider->createDeclaration($this->request(), $this->credentials());

		self::assertTrue($result->successful);
		self::assertSame('59000000000001', $result->externalNumber);
		self::assertSame('ref-1', $result->externalId);
		self::assertSame('75.0000', $result->cost);
		self::assertNotNull($result->estimatedDeliveryDate);
		self::assertStringContainsString('59000000000001', (string) $result->trackingUrl);
	}

	public function testCreateDeclarationParsesFailure(): void
	{
		$provider = $this->provider([
			$this->recipientResponse(),
			$this->json([
				'success' => false,
				'data' => [],
				'errors' => ['API key is invalid'],
			]),
		]);

		$result = $provider->createDeclaration($this->request(), $this->credentials());

		self::assertFalse($result->successful);
		self::assertStringContainsString('API key is invalid', (string) $result->errorMessage);
	}

	public function testCreateDeclarationFailsWhenRecipientCounterpartyFails(): void
	{
		// Only the Counterparty/save response is provided: the waybill call must not be attempted,
		// otherwise the mock client would error on the missing second response.
		$provider = $this->provider([$this->json([
			'success' => false,
			'data' => [],
			'errors' => ['Recipient phone is invalid'],
		])]);

		$result = $provider->createDeclaration($this->request(), $this->credentials());

		self::assertFalse($result->successful);
		self::assertStringContainsString('Recipient phone is invalid', (string) $result->errorMessage);
	}

	public function testTrackStatusMapsCarrierStatusCode(): void
	{
		$provider = $this->provider([$this->json([
			'success' => true,
			'data' => [['StatusCode' => '9', 'Status' => 'Доставлено']],
		])]);

		$result = $provider->trackStatus('59000000000001', $this->credentials());

		self::assertTrue($result->successful);
		self::assertSame(ShippingDeclarationStatus::DELIVERED, $result->status);
		self::assertSame('Доставлено', $result->carrierStatus);
	}

	public function testTrackStatusMapsInTransit(): void
	{
		$provider = $this->provider([$this->json(['success' => true, 'data' => [['StatusCode' => '5']]])]);

		$result = $provider->trackStatus('59000000000001', $this->credentials());

		self::assertSame(ShippingDeclarationStatus::IN_TRANSIT, $result->status);
	}

	public function testTrackStatusMapsDeletedWaybill(): void
	{
		// Nova Poshta returns StatusCode 3 (number not found) / 2 (deleted) for a removed waybill.
		$provider = $this->provider([$this->json([
			'success' => true,
			'data' => [['StatusCode' => '3', 'Status' => 'Номер не знайдено']],
		])]);

		$result = $provider->trackStatus('59000000000001', $this->credentials());

		self::assertTrue($result->successful);
		self::assertSame(ShippingDeclarationStatus::DELETED, $result->status);
	}

	public function testTrackStatusEmptyDataIsFailure(): void
	{
		// An empty row must not flip a live waybill to a deleted state.
		$provider = $this->provider([$this->json(['success' => true, 'data' => []])]);

		$result = $provider->trackStatus('59000000000001', $this->credentials());

		self::assertFalse($result->successful);
		self::assertNull($result->status);
	}

	public function testCancelDeclaration(): void
	{
		$provider = $this->provider([$this->json(['success' => true, 'data' => [['Ref' => 'ref-1']]])]);

		$result = $provider->cancelDeclaration('ref-1', $this->credentials());

		self::assertTrue($result->successful);
	}

	public function testMissingApiKeyThrowsBeforeHttp(): void
	{
		// Empty response set: if an HTTP call were attempted the mock would fail.
		$provider = $this->provider([]);

		$this->expectException(RuntimeException::class);
		$provider->createDeclaration($this->request(), new CarrierCredentials([]));
	}

	public function testGetPriceSendsCodAmountAndParsesCodFee(): void
	{
		$requests = [];
		$client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
			$requests[] = json_decode((string) ($options['body'] ?? ''), true, flags: JSON_THROW_ON_ERROR);

			return new MockResponse(json_encode([
				'success' => true,
				'data' => [['Cost' => 85, 'CostRedelivery' => 12.5]],
				'errors' => [],
			], JSON_THROW_ON_ERROR), ['http_code' => 200]);
		});
		$provider = new NovaPoshtaProvider(new NovaPoshtaApiClient($client, $this->requestRecorder()));

		$result = $provider->getPrice($this->request(['codAmount' => '100.0000']), $this->credentials());

		self::assertTrue($result->successful);
		self::assertSame('85.0000', $result->cost);
		self::assertSame('12.5000', $result->codFee);
		self::assertSame('getDocumentPrice', $requests[0]['calledMethod'] ?? null);
		// COD commission is estimated via RedeliveryCalculate (BackwardDeliveryData is the
		// save-only parameter that triggers RecipientsPhone validation on price estimates).
		self::assertArrayNotHasKey('BackwardDeliveryData', $requests[0]['methodProperties'] ?? []);
		self::assertSame('Money', $requests[0]['methodProperties']['RedeliveryCalculate']['CargoType'] ?? null);
		// Amount must be a numeric value (not a "100.0000" string) or NP rejects it as "Amount is incorrect".
		self::assertSame(100, $requests[0]['methodProperties']['RedeliveryCalculate']['Amount'] ?? null);
	}

	public function testGetPriceFailureMessagePrefersErrorsOverWarnings(): void
	{
		$provider = $this->provider([$this->json([
			'success' => false,
			'data' => [],
			'errors' => ['RecipientsPhone is empty'],
			'warnings' => ['DateTime is set to current'],
		])]);

		$result = $provider->getPrice($this->request(), $this->credentials());

		self::assertFalse($result->successful);
		self::assertSame('RecipientsPhone is empty', $result->errorMessage);
		self::assertStringNotContainsString('DateTime is set to current', (string) $result->errorMessage);
	}

	public function testSearchCitiesParsesResults(): void
	{
		$provider = $this->provider([$this->json([
			'success' => true,
			'data' => [
				['Ref' => 'city-1', 'Description' => 'Київ', 'AreaDescription' => 'Київська'],
				['Ref' => 'city-2', 'Description' => 'Львів', 'AreaDescription' => 'Львівська'],
			],
		])]);

		$cities = $provider->searchCities('ки', $this->credentials());

		self::assertCount(2, $cities);
		self::assertSame('city-1', $cities[0]->ref);
		self::assertSame('Київ', $cities[0]->name);
		self::assertSame('Київ (Київська)', $cities[0]->label());
	}

	public function testListWarehousesFlagsCapacityFitAndFiltersType(): void
	{
		$provider = $this->provider([$this->json([
			'success' => true,
			'data' => [
				// Nova Poshta reports receiving dimensions in centimeters.
				[
					'Ref' => 'wh-1', 'Description' => 'Відділення №1', 'Number' => '1',
					'CategoryOfWarehouse' => 'Branch', 'PlaceMaxWeightAllowed' => '1000',
					'ReceivingLimitationsOnDimensions' => ['Width' => '40', 'Height' => '40', 'Length' => '40'],
				],
				[
					'Ref' => 'pm-1', 'Description' => 'Поштомат №1', 'Number' => '10',
					'CategoryOfWarehouse' => 'Postomat', 'PlaceMaxWeightAllowed' => '20',
					'ReceivingLimitationsOnDimensions' => ['Width' => '40', 'Height' => '40', 'Length' => '60'],
				],
			],
		])]);

		// Order: 30 kg — fits the branch (1000) but not the postomat (20).
		$query = new WarehouseQuery(type: WarehouseQuery::TYPE_ANY, weightKg: '30', volumeLiters: '5');
		$warehouses = $provider->listWarehouses('city-1', $query, $this->credentials());

		self::assertCount(2, $warehouses);
		$byRef = [];
		foreach ($warehouses as $warehouse) {
			$byRef[$warehouse->ref] = $warehouse;
		}

		self::assertTrue($byRef['wh-1']->fits, 'branch fits 30 kg');
		self::assertFalse($byRef['pm-1']->fits, 'postomat 20 kg limit cannot fit 30 kg');
		self::assertTrue($byRef['pm-1']->isPostomat());
	}

	public function testListWarehousesPostomatTypeFilter(): void
	{
		$provider = $this->provider([$this->json([
			'success' => true,
			'data' => [
				['Ref' => 'wh-1', 'Description' => 'Відділення', 'CategoryOfWarehouse' => 'Branch'],
				['Ref' => 'pm-1', 'Description' => 'Поштомат', 'CategoryOfWarehouse' => 'Postomat'],
			],
		])]);

		$warehouses = $provider->listWarehouses('city-1', new WarehouseQuery(type: WarehouseQuery::TYPE_POSTOMAT), $this->credentials());

		self::assertCount(1, $warehouses);
		self::assertSame('pm-1', $warehouses[0]->ref);
	}

	public function testListSenderContactsParsesContactPersons(): void
	{
		$provider = $this->provider([$this->json([
			'success' => true,
			'data' => [
				['Ref' => 'contact-1', 'Description' => 'Іваненко Іван', 'Phones' => '380671111111'],
				['Ref' => 'contact-2', 'LastName' => 'Петренко', 'FirstName' => 'Петро', 'MiddleName' => ''],
			],
		])]);

		$contacts = $provider->listSenderContacts('sender-ref', $this->credentials());

		self::assertCount(2, $contacts);
		self::assertSame('contact-1', $contacts[0]->ref);
		self::assertSame('Іваненко Іван', $contacts[0]->name);
		self::assertSame('380671111111', $contacts[0]->phone);
		self::assertSame('Іваненко Іван · 380671111111', $contacts[0]->label());
		// Name assembled from parts when Description is absent.
		self::assertSame('Петренко Петро', $contacts[1]->name);
		self::assertNull($contacts[1]->phone);
	}

	public function testListSenderContactsReturnsEmptyOnFailure(): void
	{
		$provider = $this->provider([$this->json([
			'success' => false,
			'data' => [],
			'errors' => ['Counterparty Ref is invalid'],
		])]);

		self::assertSame([], $provider->listSenderContacts('sender-ref', $this->credentials()));
	}

	public function testListSenderCounterpartiesParsesSenders(): void
	{
		$provider = $this->provider([$this->json([
			'success' => true,
			'data' => [
				['Ref' => 'sender-1', 'Description' => 'ТОВ «Магазин»'],
				['Ref' => 'sender-2', 'CounterpartyFullName' => 'ФОП Іваненко'],
			],
		])]);

		$senders = $provider->listSenderCounterparties($this->credentials());

		self::assertCount(2, $senders);
		self::assertSame('sender-1', $senders[0]->ref);
		self::assertSame('ТОВ «Магазин»', $senders[0]->name);
		// Name falls back to CounterpartyFullName when Description is absent.
		self::assertSame('ФОП Іваненко', $senders[1]->name);
	}

	public function testListSenderCounterpartiesReturnsEmptyOnFailure(): void
	{
		$provider = $this->provider([$this->json([
			'success' => false,
			'data' => [],
			'errors' => ['API key is invalid'],
		])]);

		self::assertSame([], $provider->listSenderCounterparties($this->credentials()));
	}

	/**
	 * @param MockResponse[] $responses
	 */
	private function provider(array $responses): NovaPoshtaProvider
	{
		return new NovaPoshtaProvider(new NovaPoshtaApiClient(new MockHttpClient($responses), $this->requestRecorder()));
	}

	private function requestRecorder(): ExternalApiRequestRecorder
	{
		return new ExternalApiRequestRecorder(
			$this->createMock(EntityManagerInterface::class),
			new ExternalApiPayloadRedactor(),
			new ExternalApiPayloadFormatter(),
			new SentryBreadcrumbRecorder(),
		);
	}

	private function credentials(): CarrierCredentials
	{
		return new CarrierCredentials(['apiKey' => 'test-key']);
	}

	/**
	 * @param array<string, mixed> $options
	 */
	private function request(array $options = []): DeliveryShipmentRequest
	{
		return new DeliveryShipmentRequest(
			sender: new ShipmentParty(name: 'Shop', phone: '+380500000000'),
			recipient: new ShipmentParty(name: 'Іваненко Іван', phone: '+380671111111', attributes: ['cityRef' => 'city-1', 'warehouseRef' => 'wh-1']),
			parcels: [new ShipmentParcel('Goods', '1', '0.5', '100.0000')],
			declaredValue: '100.0000',
			currencyCode: 'UAH',
			reference: 'SHP-1',
			options: ['senderCityRef' => 'sender-city', 'senderRef' => 'sender-ref', ...$options],
		);
	}

	/**
	 * Successful Counterparty/save response: the recipient counterparty + contact created before
	 * the waybill (Recipient Ref and nested ContactPerson Ref).
	 */
	private function recipientResponse(): MockResponse
	{
		return $this->json([
			'success' => true,
			'data' => [[
				'Ref' => 'recipient-ref-1',
				'ContactPerson' => ['success' => true, 'data' => [['Ref' => 'contact-ref-1']]],
			]],
		]);
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function json(array $payload): MockResponse
	{
		return new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR), ['response_headers' => ['content-type' => 'application/json']]);
	}
}
