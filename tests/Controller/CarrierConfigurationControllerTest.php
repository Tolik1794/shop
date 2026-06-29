<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierContact;
use App\Entity\Delivery\CarrierReferenceCity;
use App\Entity\Delivery\CarrierReferenceWarehouse;
use App\Entity\Delivery\CarrierSendingPoint;
use App\Entity\Delivery\CarrierShipmentDefaults;
use App\Entity\Delivery\CarrierStoreLink;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\LegalEntity;
use App\Entity\Store;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Entity\Warehouse;
use App\Enum\CarrierSendingPointType;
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
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Warehouse');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Delivery carriers');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Nova Poshta');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Contacts');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Add contact');
		self::assertSelectorCount(2, '.form-segmented-choice input[name="carrier_contact[status]"]');
		self::assertSelectorCount(2, '.form-segmented-choice > label.btn');
		self::assertSelectorNotExists('.form-segmented-choice .form-check');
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
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Sending points');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Add sending point');
		self::assertSelectorExists('[data-delivery-sending-point-target~="citySelect"]');
		self::assertSelectorExists('[data-delivery-sending-point-target~="warehouseSelect"]');
		self::assertSelectorExists('[data-delivery-sending-point-target~="addressRef"]');
		self::assertSelectorCount(2, '.form-segmented-choice input[name="carrier_sending_point[status]"]');
		self::assertSelectorCount(2, '.form-segmented-choice > label.btn');
		self::assertSelectorNotExists('.form-segmented-choice .form-check');
		self::assertSelectorTextContains('label[for="carrier-sending-point-city"]', 'Sender city Ref');
		self::assertSelectorTextContains('label[for="carrier-sending-point-warehouse"]', 'Nova Poshta branch');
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

	public function testEditSendingPointShowsReadableSelectedRefs(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$account = $this->persistAccount($store, $carrier);
		$warehouse = $this->persistWarehouse($store);
		$this->cacheCity($carrier, 'city-ref-readable', 'Kyiv');
		$this->cacheWarehouse($carrier, 'city-ref-readable', 'warehouse-ref-readable', 'Branch 12');
		$point = (new CarrierSendingPoint())
			->setAccount($account)
			->setWarehouse($warehouse)
			->setType(CarrierSendingPointType::CARRIER_BRANCH)
			->setExternalCityRef('city-ref-readable')
			->setExternalAddressRef('warehouse-ref-readable');
		$this->entityManager->persist($point);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/sending-point/%d/edit', $store->getId(), $carrier->getId(), $point->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Warehouse');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Delivery carriers');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Nova Poshta');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Sending points');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', $warehouse->getName());
		self::assertSelectorTextContains('#carrier-sending-point-city option[selected]', 'Kyiv');
		self::assertSelectorTextContains('#carrier-sending-point-warehouse option[selected]', 'Branch 12');
	}

	public function testDefaultsPersist(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->persistAccount($store, $carrier);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/defaults', $store->getId(), $carrier->getId()));
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Warehouse');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Delivery carriers');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Nova Poshta');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Shipment defaults');
		self::assertSelectorExists('select[name="carrier_shipment_defaults[serviceType]"] option[value="WarehouseWarehouse"]');
		self::assertSelectorExists('select[name="carrier_shipment_defaults[payerType]"] option[value="Recipient"]');
		self::assertSelectorExists('select[name="carrier_shipment_defaults[paymentMethod]"] option[value="Cash"]');
		self::assertSelectorExists('select[name="carrier_shipment_defaults[cargoType]"] option[value="Cargo"]');
		$form = $crawler->filter('form')->form();
		$form['carrier_shipment_defaults[serviceType]'] = 'DoorsDoors';
		$form['carrier_shipment_defaults[payerType]'] = 'Sender';
		$form['carrier_shipment_defaults[paymentMethod]'] = 'NonCash';
		$form['carrier_shipment_defaults[cargoType]'] = 'Documents';
		$form['carrier_shipment_defaults[seats]'] = '2';
		$this->client->submit($form);
		self::assertResponseRedirects(sprintf('/admin/store/%d/delivery/carrier/%d/defaults', $store->getId(), $carrier->getId()));

		$this->entityManager->clear();
		$defaults = $this->entityManager->getRepository(CarrierShipmentDefaults::class)->findOneBy([
			'serviceType' => 'DoorsDoors',
			'payerType' => 'Sender',
			'paymentMethod' => 'NonCash',
			'cargoType' => 'Documents',
		]);
		self::assertNotNull($defaults);
	}

	public function testServiceMappingPersists(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$carrier = $this->novaPoshta();
		$this->persistAccount($store, $carrier);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/delivery/carrier/%d/service-mapping/new', $store->getId(), $carrier->getId()));
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Warehouse');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Delivery carriers');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Nova Poshta');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Service mapping');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Add mapping');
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
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Warehouse');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Delivery carriers');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Nova Poshta');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'References');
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

	private function cacheCity(DeliveryCarrier $carrier, string $ref, string $name): void
	{
		$city = $this->entityManager->getRepository(CarrierReferenceCity::class)
			->findOneBy(['carrier' => $carrier, 'externalRef' => $ref])
			?? (new CarrierReferenceCity())->setCarrier($carrier)->setExternalRef($ref);
		$city->setName($name);
		$this->entityManager->persist($city);
		$this->entityManager->flush();
	}

	private function cacheWarehouse(DeliveryCarrier $carrier, string $cityRef, string $ref, string $name): void
	{
		$warehouse = $this->entityManager->getRepository(CarrierReferenceWarehouse::class)
			->findOneBy(['carrier' => $carrier, 'externalRef' => $ref])
			?? (new CarrierReferenceWarehouse())->setCarrier($carrier)->setExternalRef($ref);
		$warehouse
			->setCityRef($cityRef)
			->setName($name)
			->setType(CarrierReferenceWarehouse::TYPE_BRANCH);
		$this->entityManager->persist($warehouse);
		$this->entityManager->flush();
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
