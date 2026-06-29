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
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Enum\LegalEntityTypeEnum;
use App\Enum\TaxSystemEnum;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class DeliveryAddressControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testCitiesRequiresAuthentication(): void
	{
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();

		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/cities?q=ky', $store->getId(), $carrier->getId()));

		self::assertResponseRedirects('/login');
	}

	public function testCitiesReturnsCachedResults(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$this->cacheCity($carrier, 'city-ref-1', 'Kyiv');

		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/cities?q=kyiv', $store->getId(), $carrier->getId()));

		self::assertResponseIsSuccessful();
		$payload = json_decode($this->client->getResponse()->getContent(), true);
		self::assertArrayHasKey('results', $payload);
		self::assertSame(['more' => false], $payload['pagination']);
		self::assertSame('city-ref-1', $payload['results'][0]['id']);
	}

	public function testCitiesNotConfiguredCarrierReturnsNotice(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		// No account enabled for the store -> lookup unavailable notice, empty results.

		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/cities?q=kyiv', $store->getId(), $carrier->getId()));

		self::assertResponseIsSuccessful();
		$payload = json_decode($this->client->getResponse()->getContent(), true);
		self::assertSame([], $payload['results']);
		self::assertArrayHasKey('notice', $payload);
	}

	public function testCitiesShortQueryReturnsEmpty(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);

		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/cities?q=k', $store->getId(), $carrier->getId()));

		self::assertResponseIsSuccessful();
		$payload = json_decode($this->client->getResponse()->getContent(), true);
		self::assertSame([], $payload['results']);
	}

	public function testWarehousesWithoutCityRefReturnsEmpty(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);

		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/warehouses?weight=5', $store->getId(), $carrier->getId()));

		self::assertResponseIsSuccessful();
		$payload = json_decode($this->client->getResponse()->getContent(), true);
		self::assertSame([], $payload['results']);
	}

	public function testSendingPointCitiesReturnsCachedResults(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$cityName = 'SenderCity' . uniqid();
		$this->cacheCity($carrier, 'sender-city-ref-1', $cityName);

		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/sending-point/cities?q=%s', $store->getId(), $carrier->getId(), $cityName));

		self::assertResponseIsSuccessful();
		$payload = json_decode($this->client->getResponse()->getContent(), true);
		self::assertSame(['more' => false], $payload['pagination']);
		self::assertSame('sender-city-ref-1', $payload['results'][0]['id']);
	}

	public function testSendingPointWarehousesReturnsBranchesForCity(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$cityRef = 'sender-city-ref-' . uniqid();
		$branchRef = 'branch-ref-' . uniqid();
		$this->cacheWarehouse($carrier, $cityRef, $branchRef, 'Branch 1', CarrierReferenceWarehouse::TYPE_BRANCH);
		$this->cacheWarehouse($carrier, $cityRef, 'postomat-ref-' . uniqid(), 'Postomat 1', CarrierReferenceWarehouse::TYPE_POSTOMAT);

		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/sending-point/warehouses?cityRef=%s', $store->getId(), $carrier->getId(), $cityRef));

		self::assertResponseIsSuccessful();
		$payload = json_decode($this->client->getResponse()->getContent(), true);
		self::assertSame([$branchRef], array_column($payload['results'], 'id'));
		self::assertSame('Branch 1', $payload['results'][0]['text']);
	}

	public function testWarehousesPostomatTypeSurvivesBranchHeavyCity(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$cityRef = 'kyiv-ref-' . uniqid();

		// More branches than the 50-row window, all sorting before the postomat by name.
		// The type filter must run in SQL, otherwise the postomat is sliced out of the window.
		for ($i = 1; $i <= 55; ++$i) {
			$warehouse = (new CarrierReferenceWarehouse())
				->setCarrier($carrier)
				->setCityRef($cityRef)
				->setExternalRef(sprintf('branch-%s-%02d', $cityRef, $i))
				->setName(sprintf('Branch %02d', $i))
				->setType(CarrierReferenceWarehouse::TYPE_BRANCH);
			$this->entityManager->persist($warehouse);
		}
		$postomatRef = 'postomat-' . $cityRef;
		$this->entityManager->persist((new CarrierReferenceWarehouse())
			->setCarrier($carrier)
			->setCityRef($cityRef)
			->setExternalRef($postomatRef)
			->setName('Postomat 1')
			->setType(CarrierReferenceWarehouse::TYPE_POSTOMAT));
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/warehouses?cityRef=%s&type=postomat', $store->getId(), $carrier->getId(), $cityRef));

		self::assertResponseIsSuccessful();
		$payload = json_decode($this->client->getResponse()->getContent(), true);
		self::assertSame([$postomatRef], array_column($payload['results'], 'id'));
	}

	public function testWarehousesOverCapacityWithCompleteDataIsDisabled(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$cityRef = 'cap-ref-' . uniqid();
		$ref = 'postomat-' . $cityRef;
		$this->cacheWarehouse($carrier, $cityRef, $ref, 'Postomat 1', CarrierReferenceWarehouse::TYPE_POSTOMAT, '5.000');

		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/warehouses?cityRef=%s&type=postomat&weight=10', $store->getId(), $carrier->getId(), $cityRef));

		self::assertResponseIsSuccessful();
		$payload = json_decode($this->client->getResponse()->getContent(), true);
		self::assertFalse($payload['results'][0]['fits']);
		self::assertTrue($payload['results'][0]['disabled']);
	}

	public function testWarehousesIncompleteMeasurementBlocksLimitedPoint(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$cityRef = 'cap-ref-' . uniqid();
		$ref = 'postomat-' . $cityRef;
		$this->cacheWarehouse($carrier, $cityRef, $ref, 'Postomat 1', CarrierReferenceWarehouse::TYPE_POSTOMAT, '5.000');

		// No weight sent and the weight measurement is incomplete: the limited point cannot be verified.
		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/warehouses?cityRef=%s&type=postomat&weightComplete=0', $store->getId(), $carrier->getId(), $cityRef));

		self::assertResponseIsSuccessful();
		$payload = json_decode($this->client->getResponse()->getContent(), true);
		self::assertFalse($payload['results'][0]['fits']);
		self::assertTrue($payload['results'][0]['disabled']);
	}

	public function testWarehousesIncompleteMeasurementKeepsUnlimitedPoint(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);
		$cityRef = 'cap-ref-' . uniqid();
		$ref = 'branch-' . $cityRef;
		// No weight/volume limit on the point -> incomplete measurement must not disable it.
		$this->cacheWarehouse($carrier, $cityRef, $ref, 'Branch 1', CarrierReferenceWarehouse::TYPE_BRANCH);

		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/warehouses?cityRef=%s&type=branch&weightComplete=0&volumeComplete=0', $store->getId(), $carrier->getId(), $cityRef));

		self::assertResponseIsSuccessful();
		$payload = json_decode($this->client->getResponse()->getContent(), true);
		self::assertTrue($payload['results'][0]['fits']);
		self::assertFalse($payload['results'][0]['disabled']);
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
		$link = (new CarrierStoreLink())->setStore($store)->setAccount($account)->setEnabled(true);
		$this->entityManager->persist($account);
		$this->entityManager->persist($link);
		$this->entityManager->flush();
	}

	private function cacheCity(DeliveryCarrier $carrier, string $ref, string $name): void
	{
		$city = $this->entityManager->getRepository(CarrierReferenceCity::class)
			->findOneBy(['carrier' => $carrier, 'externalRef' => $ref])
			?? (new CarrierReferenceCity())->setCarrier($carrier)->setExternalRef($ref);
		$city->setName($name);
		$this->entityManager->persist($city);
		$this->entityManager->flush();
	}

	private function cacheWarehouse(DeliveryCarrier $carrier, string $cityRef, string $ref, string $name, string $type, ?string $maxWeightKg = null, ?string $maxVolumeLiters = null): void
	{
		$warehouse = $this->entityManager->getRepository(CarrierReferenceWarehouse::class)
			->findOneBy(['carrier' => $carrier, 'externalRef' => $ref])
			?? (new CarrierReferenceWarehouse())->setCarrier($carrier)->setExternalRef($ref);
		$warehouse
			->setCityRef($cityRef)
			->setName($name)
			->setType($type)
			->setMaxWeightKg($maxWeightKg)
			->setMaxVolumeLiters($maxVolumeLiters);
		$this->entityManager->persist($warehouse);
		$this->entityManager->flush();
	}

	private function createSuperAdmin(): User
	{
		$email = 'delivery-addr-' . uniqid() . '@example.com';
		$user = (new User())
			->setEmail($email)
			->setNickname(str_replace(['@', '.'], '-', $email))
			->setFirstName('Admin')->setLastName('User')
			->setDateOfBirth(new DateTime('1990-01-01'))
			->setPassword('password')
			->setRoles([RoleEnum::ROLE_SUPER_ADMIN->name]);
		$this->entityManager->persist($user);
		$this->entityManager->flush();

		return $user;
	}

	private function persistStore(): Store
	{
		$slug = 'delivery-addr-store-' . uniqid();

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
		$this->entityManager->flush();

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
		$this->entityManager->flush();

		return $currency;
	}
}
