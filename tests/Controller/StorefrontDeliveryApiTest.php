<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierReferenceCity;
use App\Entity\Delivery\CarrierReferenceWarehouse;
use App\Entity\Delivery\CarrierStoreLink;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\LegalEntity;
use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Enum\LegalEntityTypeEnum;
use App\Enum\TaxSystemEnum;
use App\Service\Storefront\StorefrontTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class StorefrontDeliveryApiTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testListsOnlyCarriersEnabledForAuthenticatedStore(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$this->entityManager->flush();

		$payload = $this->get($token, '/api/storefront/v1/delivery/carriers');

		self::assertResponseIsSuccessful();
		$codes = array_column($payload['carriers'], 'code');
		self::assertContains('nova_poshta', $codes);
		$nova = $payload['carriers'][array_search('nova_poshta', $codes, true)];
		self::assertSame(['warehouse', 'postomat', 'courier', 'manual'], $nova['supportedTypes']);
	}

	public function testCitiesReturnCachedOptionsAndAreStoreScoped(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		[, $otherToken] = $this->createStoreWithToken();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$name = 'StorefrontCity' . uniqid();
		$ref = 'storefront-city-' . uniqid();
		$this->cacheCity($carrier, $ref, $name, 'Area');
		$this->entityManager->flush();

		$payload = $this->get($token, '/api/storefront/v1/delivery/carriers/nova_poshta/cities?query=' . urlencode($name));

		self::assertResponseIsSuccessful();
		self::assertSame($ref, $payload['cities'][0]['ref']);
		self::assertSame('Area', $payload['cities'][0]['area']);

		$this->get($otherToken, '/api/storefront/v1/delivery/carriers/nova_poshta/cities?query=' . urlencode($name));
		self::assertResponseStatusCodeSame(404);
	}

	public function testCitiesRejectShortQuery(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$this->enableCarrier($store, $this->novaPoshta());
		$this->entityManager->flush();

		$payload = $this->get($token, '/api/storefront/v1/delivery/carriers/nova_poshta/cities?query=k');

		self::assertResponseStatusCodeSame(422);
		self::assertSame('validation_failed', $payload['code']);
	}

	public function testWarehousesMapTypesFilterAndCapacity(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$cityRef = 'warehouse-city-' . uniqid();
		$this->cacheCity($carrier, $cityRef, 'Warehouse City');
		$branchRef = 'branch-' . uniqid();
		$postomatRef = 'postomat-' . uniqid();
		$this->cacheWarehouse($carrier, $cityRef, $branchRef, 'Branch 1', CarrierReferenceWarehouse::TYPE_BRANCH, '10.000');
		$this->cacheWarehouse($carrier, $cityRef, $postomatRef, 'Postomat 1', CarrierReferenceWarehouse::TYPE_POSTOMAT, '20.000');
		$this->entityManager->flush();

		$payload = $this->get($token, sprintf(
			'/api/storefront/v1/delivery/carriers/nova_poshta/warehouses?cityRef=%s&type=warehouse&weightKg=15',
			urlencode($cityRef),
		));

		self::assertResponseIsSuccessful();
		self::assertCount(1, $payload['warehouses']);
		self::assertSame($branchRef, $payload['warehouses'][0]['ref']);
		self::assertSame('warehouse', $payload['warehouses'][0]['type']);
		self::assertFalse($payload['warehouses'][0]['fits']);

		$postomats = $this->get($token, sprintf(
			'/api/storefront/v1/delivery/carriers/nova_poshta/warehouses?cityRef=%s&type=postomat',
			urlencode($cityRef),
		));
		self::assertSame($postomatRef, $postomats['warehouses'][0]['ref']);
		self::assertSame('postomat', $postomats['warehouses'][0]['type']);
	}

	public function testWarehouseQueryValidationReturns422(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$this->enableCarrier($store, $this->novaPoshta());
		$this->entityManager->flush();

		$payload = $this->get($token, '/api/storefront/v1/delivery/carriers/nova_poshta/warehouses?type=invalid&weightKg=-1');

		self::assertResponseStatusCodeSame(422);
		self::assertSame('validation_failed', $payload['code']);
		self::assertCount(3, $payload['violations']);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function get(string $token, string $uri): array
	{
		$this->client->request('GET', $uri, [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

		return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
	}

	/**
	 * @return array{0: Store, 1: string}
	 */
	private function createStoreWithToken(): array
	{
		$store = $this->persistStore();
		$token = (new StorefrontTokenService())->generate();
		$this->entityManager->persist((new StorefrontIntegration())
			->setPublicId($token->publicId)
			->setName('delivery-' . uniqid())
			->setTokenHash($token->hash)
			->setWebhookSecret('encrypted')
			->setStore($store));
		$this->entityManager->flush();

		return [$store, $token->plaintext];
	}

	private function novaPoshta(): DeliveryCarrier
	{
		return $this->entityManager->getRepository(DeliveryCarrier::class)->findOneBy(['code' => 'nova_poshta'])
			?? throw new \RuntimeException('Nova Poshta carrier must be seeded.');
	}

	private function enableCarrier(Store $store, DeliveryCarrier $carrier): void
	{
		$account = (new CarrierAccount())
			->setCarrier($carrier)
			->setLegalEntity($store->getLegalEntity())
			->setEnabled(true)
			->setIsDefault(true);
		$this->entityManager->persist($account);
		$this->entityManager->persist((new CarrierStoreLink())->setStore($store)->setAccount($account)->setEnabled(true));
	}

	private function cacheCity(DeliveryCarrier $carrier, string $ref, string $name, ?string $area = null): void
	{
		$city = $this->entityManager->getRepository(CarrierReferenceCity::class)
			->findOneBy(['carrier' => $carrier, 'externalRef' => $ref])
			?? (new CarrierReferenceCity())->setCarrier($carrier)->setExternalRef($ref);
		$city
			->setName($name)
			->setAreaDescription($area);
		$this->entityManager->persist($city);
	}

	private function cacheWarehouse(
		DeliveryCarrier $carrier,
		string $cityRef,
		string $ref,
		string $name,
		string $type,
		?string $maxWeight = null,
	): void {
		$warehouse = $this->entityManager->getRepository(CarrierReferenceWarehouse::class)
			->findOneBy(['carrier' => $carrier, 'externalRef' => $ref])
			?? (new CarrierReferenceWarehouse())->setCarrier($carrier)->setExternalRef($ref);
		$warehouse
			->setCityRef($cityRef)
			->setName($name)
			->setType($type)
			->setMaxWeightKg($maxWeight);
		$this->entityManager->persist($warehouse);
	}

	private function persistStore(): Store
	{
		$slug = 'storefront-delivery-' . uniqid();
		$legalEntity = (new LegalEntity())
			->setName('LE-' . $slug)
			->setType(LegalEntityTypeEnum::FOP)
			->setTaxNumber(substr(str_replace('.', '', uniqid('', true)), 0, 12))
			->setTaxSystem(TaxSystemEnum::SIMPLIFIED);
		$this->entityManager->persist($legalEntity);
		$store = (new Store())
			->setName($slug)->setSlug($slug)
			->setPhone('+380000000000')->setEmail($slug . '@example.com')
			->setBaseCurrency($this->persistCurrency())
			->setLegalEntity($legalEntity);
		$this->entityManager->persist($store);

		return $store;
	}

	private function persistCurrency(): Currency
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find('UAH');
		if ($currency instanceof Currency) {
			return $currency;
		}

		$currency = (new Currency())->setCode('UAH')->setName('Ukrainian hryvnia')->setSymbol('UAH')->setDecimalPlaces(2);
		$this->entityManager->persist($currency);

		return $currency;
	}
}
