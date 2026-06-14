<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class StoreDeliveryCarrierControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testIndexRequiresAuthentication(): void
	{
		$store = $this->persistStore();

		$this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/', $store->getId()));

		self::assertResponseRedirects('/login');
	}

	public function testIndexListsCatalogCarriers(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();

		$this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', 'Nova Poshta');
		self::assertSelectorTextContains('thead', 'API status');
		self::assertSelectorTextContains('thead', 'Configured locations');
		self::assertSelectorTextContains('thead', 'Configuration issues');
		self::assertSelectorTextContains('.delivery-navigation', 'Dispatch locations');
		self::assertSelectorExists('#menu-warehouse #menu-delivery');
	}

	public function testConfigureEnablesCarrier(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();

		$crawler = $this->client->request(
			'GET',
			sprintf('/admin/store/%d/delivery/carrier/%d/configure', $store->getId(), $carrier->getId()),
		);
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__title', 'Nova Poshta');
		self::assertSelectorTextContains('.navbar-page-header__subtitle', 'Carrier availability and API settings for this store.');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Delivery carriers');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Nova Poshta');
		self::assertSelectorTextContains('body', 'Overview');
		self::assertSelectorTextContains('body', 'API connection');
		self::assertSelectorTextContains('body', 'Default settings');
		self::assertSelectorTextContains('body', 'Dispatch locations');
		self::assertSelectorExists('.form-actions');

		$form = $crawler->filter('form')->form();
		$form['store_delivery_carrier[enabled]']->tick();
		$this->client->submit($form);

		self::assertResponseRedirects(sprintf('/admin/store/%d/delivery/carrier/', $store->getId()));

		$this->entityManager->clear();
		$storeCarrier = $this->entityManager->getRepository(\App\Entity\Delivery\StoreDeliveryCarrier::class)
			->findOneBy(['store' => $store->getId(), 'carrier' => $carrier->getId()]);

		self::assertNotNull($storeCarrier);
		self::assertTrue($storeCarrier->isEnabled());
	}

	private function novaPoshta(): DeliveryCarrier
	{
		return $this->entityManager->getRepository(DeliveryCarrier::class)->findOneBy(['code' => 'nova_poshta'])
			?? throw new \RuntimeException('Nova Poshta carrier must be seeded by migration.');
	}

	private function createSuperAdmin(): User
	{
		$email = 'delivery-admin-' . uniqid() . '@example.com';
		$user = (new User())
			->setEmail($email)
			->setNickname(str_replace(['@', '.'], '-', $email))
			->setFirstName('Admin')
			->setLastName('User')
			->setDateOfBirth(new DateTime('1990-01-01'))
			->setPassword('password')
			->setRoles([RoleEnum::ROLE_SUPER_ADMIN->name]);

		$this->entityManager->persist($user);
		$this->entityManager->flush();

		return $user;
	}

	private function persistStore(): Store
	{
		$slug = 'delivery-carrier-store-' . uniqid();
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
