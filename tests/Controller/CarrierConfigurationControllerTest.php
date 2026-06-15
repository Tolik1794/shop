<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierContact;
use App\Entity\Delivery\CarrierSendingPoint;
use App\Entity\Delivery\CarrierStoreLink;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\LegalEntity;
use App\Entity\Store;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Entity\Warehouse;
use App\Enum\LegalEntityTypeEnum;
use App\Enum\TaxSystemEnum;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class CarrierConfigurationControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testTabsRedirectToConnectionWhenNoAccount(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();

		$this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/contacts', $store->getId(), $carrier->getId()));

		self::assertResponseRedirects(sprintf('/admin/store/%d/delivery/carrier/%d/connection', $store->getId(), $carrier->getId()));
	}

	public function testCreateContactAndSendingPoint(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->persistAccount($store, $carrier);
		$warehouse = $this->persistWarehouse($store);

		// Contacts tab renders and persists a contact.
		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/contact/new', $store->getId(), $carrier->getId()));
		self::assertResponseIsSuccessful();
		$form = $crawler->filter('form')->form();
		$form['carrier_contact[name]'] = 'Warehouse desk';
		$form['carrier_contact[phone]'] = '+380501234567';
		$form['carrier_contact[externalRef]'] = 'contact-ref-1';
		$this->client->submit($form);
		self::assertResponseRedirects(sprintf('/admin/store/%d/delivery/carrier/%d/contacts', $store->getId(), $carrier->getId()));

		$this->entityManager->clear();
		$contact = $this->entityManager->getRepository(CarrierContact::class)->findOneBy(['externalRef' => 'contact-ref-1']);
		self::assertNotNull($contact);
		self::assertSame('Warehouse desk', $contact->getName());

		// Sending points tab persists a point bound to the warehouse.
		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/sending-point/new', $store->getId(), $carrier->getId()));
		self::assertResponseIsSuccessful();
		$form = $crawler->filter('form')->form();
		$form['carrier_sending_point[warehouse]'] = (string) $warehouse->getId();
		$form['carrier_sending_point[externalCityRef]'] = 'city-ref-1';
		$form['carrier_sending_point[externalAddressRef]'] = 'wh-ref-1';
		$form['carrier_sending_point[enabled]']->tick();
		$this->client->submit($form);
		self::assertResponseRedirects(sprintf('/admin/store/%d/delivery/carrier/%d/sending-points', $store->getId(), $carrier->getId()));

		$this->entityManager->clear();
		$point = $this->entityManager->getRepository(CarrierSendingPoint::class)->findOneBy(['externalAddressRef' => 'wh-ref-1']);
		self::assertNotNull($point);
		self::assertSame('city-ref-1', $point->getExternalCityRef());
		self::assertTrue($point->isEnabled());
	}

	public function testDefaultsPersist(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->persistAccount($store, $carrier);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/defaults', $store->getId(), $carrier->getId()));
		self::assertResponseIsSuccessful();
		$form = $crawler->filter('form')->form();
		$form['carrier_shipment_defaults[serviceType]'] = 'WarehouseWarehouse';
		$form['carrier_shipment_defaults[seats]'] = '2';
		$this->client->submit($form);
		self::assertResponseRedirects(sprintf('/admin/store/%d/delivery/carrier/%d/defaults', $store->getId(), $carrier->getId()));
	}

	public function testServiceMappingPersists(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->persistAccount($store, $carrier);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/service-mapping/new', $store->getId(), $carrier->getId()));
		self::assertResponseIsSuccessful();
		$form = $crawler->filter('form')->form();
		$form['carrier_service_mapping[internalMethod]'] = 'warehouse';
		$form['carrier_service_mapping[carrierServiceCode]'] = 'WarehouseWarehouse';
		$this->client->submit($form);
		self::assertResponseRedirects(sprintf('/admin/store/%d/delivery/carrier/%d/service-mapping', $store->getId(), $carrier->getId()));

		$this->entityManager->clear();
		$mapping = $this->entityManager->getRepository(\App\Entity\Delivery\CarrierServiceMapping::class)
			->findOneBy(['carrierServiceCode' => 'WarehouseWarehouse']);
		self::assertNotNull($mapping);
	}

	public function testReferencesTabRenders(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();

		$this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/references', $store->getId(), $carrier->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.delivery-carrier-tabs', 'References');
	}

	private function novaPoshta(): DeliveryCarrier
	{
		return $this->entityManager->getRepository(DeliveryCarrier::class)->findOneBy(['code' => 'nova_poshta'])
			?? throw new \RuntimeException('Nova Poshta carrier must be seeded by migration.');
	}

	private function persistAccount(Store $store, DeliveryCarrier $carrier): CarrierAccount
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

		return $account;
	}

	private function persistWarehouse(Store $store): Warehouse
	{
		$warehouse = (new Warehouse())->setStore($store)->setName('WH-' . uniqid());
		$this->entityManager->persist($warehouse);
		$this->entityManager->flush();

		return $warehouse;
	}

	private function createSuperAdmin(): User
	{
		$email = 'carrier-config-admin-' . uniqid() . '@example.com';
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
		$slug = 'carrier-config-store-' . uniqid();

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
