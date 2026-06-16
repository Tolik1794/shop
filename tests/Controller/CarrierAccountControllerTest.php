<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\Delivery\CarrierAccount;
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

class CarrierAccountControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testConnectionPageRendersTabs(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();

		$this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/connection', $store->getId(), $carrier->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Warehouse');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Delivery carriers');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Nova Poshta');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Connection');
		self::assertSelectorTextContains('.delivery-carrier-tabs', 'Connection');
		self::assertSelectorTextContains('.delivery-carrier-tabs', 'Sending points');
		self::assertSelectorTextContains('body', 'Accounts');
	}

	public function testCreateAccountStoresEncryptedCredential(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/account/new', $store->getId(), $carrier->getId()));
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Warehouse');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Delivery carriers');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Nova Poshta');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Connection');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', $store->getLegalEntity()->getName());
		// The credentials field is present for an operator with the credentials permission.
		self::assertSelectorExists('input[name="carrier_account[apiKey]"]');

		$form = $crawler->filter('form')->form();
		$form['carrier_account[enabled]']->tick();
		$form['carrier_account[externalSenderRef]'] = 'sender-ref-123';
		$form['carrier_account[apiKey]'] = 'secret-api-key';
		$this->client->submit($form);

		self::assertResponseRedirects(sprintf('/admin/store/%d/delivery/carrier/%d/connection', $store->getId(), $carrier->getId()));

		$this->entityManager->clear();
		$account = $this->entityManager->getRepository(CarrierAccount::class)
			->findOneBy(['carrier' => $carrier->getId(), 'legalEntity' => $store->getLegalEntity()->getId()]);

		self::assertNotNull($account);
		self::assertTrue($account->isEnabled());
		self::assertSame('sender-ref-123', $account->getExternalSenderRef());
		// Credentials are stored encrypted (opaque ciphertext), never as plaintext.
		self::assertNotNull($account->getCredentials());
		self::assertStringNotContainsString('secret-api-key', $account->getCredentials());

		// The store is linked to the account (multi-store availability).
		$link = $this->entityManager->getRepository(CarrierStoreLink::class)
			->findOneBy(['store' => $store->getId(), 'account' => $account->getId()]);
		self::assertNotNull($link);
	}

	public function testConnectionRequiresAuthentication(): void
	{
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();

		$this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/connection', $store->getId(), $carrier->getId()));

		self::assertResponseRedirects('/login');
	}

	private function novaPoshta(): DeliveryCarrier
	{
		return $this->entityManager->getRepository(DeliveryCarrier::class)->findOneBy(['code' => 'nova_poshta'])
			?? throw new \RuntimeException('Nova Poshta carrier must be seeded by migration.');
	}

	private function createSuperAdmin(): User
	{
		$email = 'carrier-account-admin-' . uniqid() . '@example.com';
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
		$slug = 'carrier-account-store-' . uniqid();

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
