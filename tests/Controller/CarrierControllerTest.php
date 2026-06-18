<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\Store;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class CarrierControllerTest extends WebTestCase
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
		self::assertSelectorTextContains('thead', 'Integration');
		// Without an account the store sees the carrier as not configured.
		self::assertSelectorTextContains('tbody', 'Not configured');
		self::assertSelectorExists('#menu-warehouse a[href$="/delivery/carrier/"]');
	}

	private function createSuperAdmin(): User
	{
		$email = 'carrier-list-admin-' . uniqid() . '@example.com';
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
		$slug = 'carrier-list-store-' . uniqid();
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
