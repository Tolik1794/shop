<?php

namespace App\Tests\Service\Delivery;

use App\Entity\Currency;
use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierStoreLink;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Delivery\ShippingDeclaration;
use App\Entity\LegalEntity;
use App\Entity\InventoryDocument;
use App\Entity\Store;
use App\Enum\InventoryDocumentType;
use App\Enum\LegalEntityTypeEnum;
use App\Enum\ShippingDeclarationStatus;
use App\Enum\TaxSystemEnum;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\Delivery\CarrierAccountManager;
use App\Service\Delivery\CredentialCipher;
use App\Service\Delivery\Dto\DeliveryTrackingResult;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Service\Delivery\ShippingStatusUpdater;
use App\Tests\Tools\Delivery\FakeDeliveryProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ShippingStatusUpdaterTest extends KernelTestCase
{
	private EntityManagerInterface $entityManager;
	private DeliveryCarrier $carrier;

	protected function setUp(): void
	{
		self::bootKernel();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$this->carrier = $this->entityManager->getRepository(DeliveryCarrier::class)->findOneBy(['code' => 'nova_poshta']);
	}

	protected function tearDown(): void
	{
		parent::tearDown();
		unset($this->entityManager, $this->carrier);
	}

	public function testRefreshUpdatesTrackableDeclaration(): void
	{
		$store = $this->persistStore();
		$this->enableCarrier($store);
		$declaration = $this->persistDeclaration($store, ShippingDeclarationStatus::CREATED);

		$updater = $this->updater(DeliveryTrackingResult::of(ShippingDeclarationStatus::DELIVERED, 'Delivered'));

		self::assertTrue($updater->refresh($declaration));
		self::assertSame(ShippingDeclarationStatus::DELIVERED, $declaration->getStatus());
		self::assertNotNull($declaration->getLastStatusCheckedAt());
	}

	public function testRefreshSkipsNonTrackableDeclaration(): void
	{
		$store = $this->persistStore();
		$this->enableCarrier($store);
		$declaration = $this->persistDeclaration($store, ShippingDeclarationStatus::DELIVERED);

		$updater = $this->updater(DeliveryTrackingResult::of(ShippingDeclarationStatus::DELIVERED, 'Delivered'));

		self::assertFalse($updater->refresh($declaration), 'a delivered declaration is no longer polled');
	}

	private function updater(DeliveryTrackingResult $trackResult): ShippingStatusUpdater
	{
		$registry = new DeliveryProviderRegistry([new FakeDeliveryProvider('nova_poshta', null, $trackResult)]);

		return new ShippingStatusUpdater(
			$this->entityManager,
			new ConcurrencyGuard($this->entityManager),
			$this->entityManager->getRepository(ShippingDeclaration::class),
			new CarrierAccountManager(
				$this->entityManager,
				$this->entityManager->getRepository(CarrierAccount::class),
				$this->entityManager->getRepository(CarrierStoreLink::class),
				new CredentialCipher('test-application-secret-value'),
			),
			$registry,
		);
	}

	private function persistDeclaration(Store $store, ShippingDeclarationStatus $status): ShippingDeclaration
	{
		$document = (new InventoryDocument())
			->setStore($store)
			->setNumber('SHP-' . uniqid())
			->setType(InventoryDocumentType::SALE_SHIPMENT)
			->setCurrency($this->persistCurrency());
		$this->entityManager->persist($document);

		$declaration = (new ShippingDeclaration())
			->setStore($store)
			->setInventoryDocument($document)
			->setCarrier($this->carrier)
			->setStatus($status)
			->setExternalNumber('TTN-' . uniqid());
		$this->entityManager->persist($declaration);
		$this->entityManager->flush();

		return $declaration;
	}

	private function enableCarrier(Store $store): void
	{
		$account = (new CarrierAccount())
			->setCarrier($this->carrier)
			->setLegalEntity($store->getLegalEntity())
			->setEnabled(true)
			->setIsDefault(true)
			->setCredentials((new CredentialCipher('test-application-secret-value'))->encryptArray(['apiKey' => 'test-key']));
		$link = (new CarrierStoreLink())->setStore($store)->setAccount($account)->setEnabled(true);
		$this->entityManager->persist($account);
		$this->entityManager->persist($link);
		$this->entityManager->flush();
	}

	private function persistStore(): Store
	{
		$slug = 'status-store-' . uniqid();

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
