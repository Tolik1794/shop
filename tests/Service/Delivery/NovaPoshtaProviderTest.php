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
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class NovaPoshtaProviderTest extends TestCase
{
	public function testCreateDeclarationParsesSuccess(): void
	{
		$provider = $this->provider([$this->json([
			'success' => true,
			'data' => [[
				'Ref' => 'ref-1',
				'IntDocNumber' => '59000000000001',
				'CostOnSite' => 75,
				'EstimatedDeliveryDate' => '2026-06-20 00:00:00',
			]],
			'errors' => [],
		])]);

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
		$provider = $this->provider([$this->json([
			'success' => false,
			'data' => [],
			'errors' => ['API key is invalid'],
		])]);

		$result = $provider->createDeclaration($this->request(), $this->credentials());

		self::assertFalse($result->successful);
		self::assertStringContainsString('API key is invalid', (string) $result->errorMessage);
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

	/**
	 * @param MockResponse[] $responses
	 */
	private function provider(array $responses): NovaPoshtaProvider
	{
		return new NovaPoshtaProvider(new NovaPoshtaApiClient(new MockHttpClient($responses)));
	}

	private function credentials(): CarrierCredentials
	{
		return new CarrierCredentials(['apiKey' => 'test-key']);
	}

	private function request(): DeliveryShipmentRequest
	{
		return new DeliveryShipmentRequest(
			sender: new ShipmentParty(name: 'Shop', phone: '+380500000000'),
			recipient: new ShipmentParty(name: 'Customer', phone: '+380671111111', attributes: ['cityRef' => 'city-1', 'warehouseRef' => 'wh-1']),
			parcels: [new ShipmentParcel('Goods', '1', '0.5', '100.0000')],
			declaredValue: '100.0000',
			currencyCode: 'UAH',
			reference: 'SHP-1',
			options: ['senderCityRef' => 'sender-city', 'senderRef' => 'sender-ref'],
		);
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function json(array $payload): MockResponse
	{
		return new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR), ['response_headers' => ['content-type' => 'application/json']]);
	}
}
