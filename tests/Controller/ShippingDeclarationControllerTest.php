<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierStoreLink;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\InventoryDocument;
use App\Entity\InventoryDocumentLine;
use App\Entity\LegalEntity;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Entity\Warehouse;
use App\Enum\InventoryDirection;
use App\Enum\InventoryDocumentStatus;
use App\Enum\InventoryDocumentType;
use App\Enum\LegalEntityTypeEnum;
use App\Enum\TaxSystemEnum;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ShippingDeclarationControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testShipmentShowRendersGenerateSection(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$this->enableNovaPoshta($store);
		$shipment = $this->persistShipment($store);

		$this->client->request('GET', sprintf('/admin/store/%d/inventory-document/?id=%d', $store->getId(), $shipment->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('select[name="carrier"]');
	}

	public function testGenerateWithoutProviderFailsGracefully(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$this->enableNovaPoshta($store);
		$shipment = $this->persistShipment($store);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/inventory-document/?id=%d', $store->getId(), $shipment->getId()));
		$form = $crawler->filter('form[action$="/declaration"]')->form();

		// No 500: the missing Nova Poshta adapter is reported as a flash, not a crash.
		$this->client->followRedirects();
		$this->client->submit($form);

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.alert-danger');
	}

	public function testBulkRequiresAuthentication(): void
	{
		$store = $this->persistStore();

		$this->client->request('POST', sprintf('/admin/store/%d/delivery/declaration/bulk', $store->getId()));

		self::assertResponseRedirects('/login');
	}

	private function enableNovaPoshta(Store $store): void
	{
		$carrier = $this->entityManager->getRepository(DeliveryCarrier::class)->findOneBy(['code' => 'nova_poshta']);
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

	private function persistShipment(Store $store): InventoryDocument
	{
		$category = (new Category())->setStore($store)->setName('Cat-' . uniqid())->setLevel(1);
		$unit = (new Unit())->setStore($store)->setCode('pcs-' . uniqid())->setName('pcs')->setPrecision(0);
		$product = (new Product())
			->setStore($store)->setCategory($category)->setUnit($unit)
			->setName('Product')->setCode('SKU-' . uniqid())
			->setCanBeSold(true)->setCanBePurchased(false)->setCanBeManufactured(false);
		$warehouse = (new Warehouse())->setStore($store)->setName('WH-' . uniqid());

		$document = (new InventoryDocument())
			->setStore($store)
			->setNumber('SHP-' . uniqid())
			->setType(InventoryDocumentType::SALE_SHIPMENT)
			->setStatus(InventoryDocumentStatus::DRAFT)
			->setCurrency($this->persistCurrency())
			->setTotalAmount('50.0000');

		$document->addLine((new InventoryDocumentLine())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setDirection(InventoryDirection::OUT)
			->setQuantity('1.0000')
			->setUnitPrice('50.0000')
			->setTotalPrice('50.0000'));

		foreach ([$category, $unit, $product, $warehouse, $document] as $entity) {
			$this->entityManager->persist($entity);
		}

		$this->entityManager->flush();

		return $document;
	}

	private function createSuperAdmin(): User
	{
		$email = 'declaration-admin-' . uniqid() . '@example.com';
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
		$slug = 'declaration-store-' . uniqid();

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
