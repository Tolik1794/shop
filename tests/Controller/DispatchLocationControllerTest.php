<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Delivery\StoreContactProfile;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\Store;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class DispatchLocationControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testNewLocationUsesBasicAdminFormLayout(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();

		$this->client->request('GET', sprintf('/admin/store/%d/delivery/dispatch/location/new', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__title', 'New dispatch location');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Dispatch locations');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'New');
		self::assertSelectorExists('main.content[data-controller~="select-two"]');
		self::assertSelectorExists('form[data-select-two-target~="form"]');
		self::assertSelectorExists('#delivery-contact-modal');
		self::assertSelectorExists('.form-actions');
	}

	public function testEditLocationUsesEntityNameAsFormContext(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$location = (new DispatchLocation())
			->setStore($store)
			->setName('Kyiv warehouse')
			->setCity('Kyiv');
		$this->entityManager->persist($location);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/delivery/dispatch/location/%d/edit', $store->getId(), $location->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__title', 'Edit dispatch location');
		self::assertSelectorTextContains('.navbar-page-header__subtitle', 'Kyiv warehouse');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Kyiv warehouse');
		self::assertSelectorTextContains('.form-actions', 'Kyiv warehouse');
	}

	public function testLocationFormSavesCarrierSettingsWithMainInformation(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$contact = (new StoreContactProfile())->setStore($store)->setName('Sender')->setPhone('+380501112233');
		$carrier = $this->entityManager->getRepository(DeliveryCarrier::class)->findOneBy(['code' => 'nova_poshta']);
		self::assertInstanceOf(DeliveryCarrier::class, $carrier);
		$storeCarrier = (new StoreDeliveryCarrier())->setStore($store)->setCarrier($carrier)->setEnabled(true);
		$this->entityManager->persist($contact);
		$this->entityManager->persist($storeCarrier);
		$this->entityManager->flush();

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/delivery/dispatch/location/new', $store->getId()));
		$form = $crawler->filter('form[name="dispatch_location"]')->form();
		$form['dispatch_location[name]'] = 'Kyiv dispatch';
		$form['dispatch_location[city]'] = 'Kyiv';
		$form['dispatch_location[contactProfile]']->select((string) $contact->getId());
		$form[sprintf('dispatch_location[carrier_%d_enabled]', $storeCarrier->getId())]->tick();
		$form[sprintf('dispatch_location[carrier_%d_senderContactRef]', $storeCarrier->getId())] = 'contact-ref';
		$form[sprintf('dispatch_location[carrier_%d_senderCityRef]', $storeCarrier->getId())] = 'city-ref';
		$form[sprintf('dispatch_location[carrier_%d_senderWarehouseRef]', $storeCarrier->getId())] = 'warehouse-ref';
		$this->client->submit($form);

		self::assertResponseRedirects(sprintf('/admin/store/%d/delivery/dispatch/', $store->getId()));
		$this->entityManager->clear();
		$location = $this->entityManager->getRepository(DispatchLocation::class)->findOneBy(['store' => $store, 'name' => 'Kyiv dispatch']);
		self::assertInstanceOf(DispatchLocation::class, $location);
		$mapping = $this->entityManager->getRepository(DispatchLocationCarrier::class)->findOneBy(['dispatchLocation' => $location]);
		self::assertInstanceOf(DispatchLocationCarrier::class, $mapping);
		self::assertTrue($mapping->isEnabled());
		self::assertSame('warehouse-ref', $mapping->getSettings()['senderWarehouseRef']);
	}

	public function testContactEditProvidesJsonForInlineModal(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$contact = (new StoreContactProfile())->setStore($store)->setName('Sender')->setPhone('+380501112233');
		$this->entityManager->persist($contact);
		$this->entityManager->flush();

		$this->client->request(
			'GET',
			sprintf('/admin/store/%d/delivery/dispatch/contact/%d/edit', $store->getId(), $contact->getId()),
			server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json'],
		);

		self::assertResponseIsSuccessful();
		$data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
		self::assertSame($contact->getId(), $data['id']);
		self::assertSame('Sender', $data['name']);
	}

	private function createSuperAdmin(): User
	{
		$email = 'dispatch-location-admin-' . uniqid() . '@example.com';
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
		$slug = 'dispatch-location-store-' . uniqid();
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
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

		$currency = (new Currency())
			->setCode('UAH')
			->setName('Ukrainian hryvnia')
			->setSymbol('UAH')
			->setDecimalPlaces(2);
		$this->entityManager->persist($currency);
		$this->entityManager->flush();

		return $currency;
	}
}
