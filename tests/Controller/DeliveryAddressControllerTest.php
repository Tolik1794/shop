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
		$city = (new CarrierReferenceCity())->setCarrier($carrier)->setExternalRef($ref)->setName($name);
		$this->entityManager->persist($city);
		$this->entityManager->flush();
	}

	private function cacheWarehouse(DeliveryCarrier $carrier, string $cityRef, string $ref, string $name, string $type): void
	{
		$warehouse = (new CarrierReferenceWarehouse())
			->setCarrier($carrier)
			->setCityRef($cityRef)
			->setExternalRef($ref)
			->setName($name)
			->setType($type);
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
