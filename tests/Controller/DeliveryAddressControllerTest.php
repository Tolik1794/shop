<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\Store;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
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

	public function testCitiesReturnsSelect2Shape(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->enableCarrier($store, $carrier);

		// No API key configured -> provider call fails gracefully -> empty results, valid shape.
		$this->client->request('GET', sprintf('/api/admin/store/%d/delivery/carrier/%d/cities?q=kyiv', $store->getId(), $carrier->getId()));

		self::assertResponseIsSuccessful();
		$payload = json_decode($this->client->getResponse()->getContent(), true);
		self::assertArrayHasKey('results', $payload);
		self::assertArrayHasKey('pagination', $payload);
		self::assertArrayHasKey('notice', $payload);
		self::assertSame(['more' => false], $payload['pagination']);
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

	private function novaPoshta(): DeliveryCarrier
	{
		return $this->entityManager->getRepository(DeliveryCarrier::class)->findOneBy(['code' => 'nova_poshta'])
			?? throw new \RuntimeException('Nova Poshta carrier must be seeded.');
	}

	private function enableCarrier(Store $store, DeliveryCarrier $carrier): void
	{
		$storeCarrier = (new StoreDeliveryCarrier())
			->setStore($store)
			->setCarrier($carrier)
			->setEnabled(true)
			->setSettings(['senderCity' => 'Kyiv']);
		$this->entityManager->persist($storeCarrier);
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
		$store = (new Store())
			->setName($slug)->setSlug($slug)
			->setPhone('+380000000000')->setEmail($slug . '@example.com')
			->setBaseCurrency($this->persistCurrency());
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
