<?php

namespace App\Tests\Service\Delivery;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Delivery\ShippingDeclaration;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\StoreContactProfile;
use App\Entity\InventoryDocument;
use App\Entity\InventoryDocumentLine;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\Warehouse;
use App\Enum\InventoryDirection;
use App\Enum\InventoryDocumentStatus;
use App\Enum\InventoryDocumentType;
use App\Enum\ShippingDeclarationStatus;
use App\Repository\Delivery\ShippingDeclarationRepository;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\Delivery\CredentialCipher;
use App\Service\Delivery\DeliveryShipmentRequestFactory;
use App\Service\Delivery\DispatchAccessChecker;
use App\Service\Delivery\DispatchContextResolver;
use App\Service\Delivery\Dto\DeliveryDeclarationResult;
use App\Service\Delivery\Exception\DeclarationAlreadyExistsException;
use App\Service\Delivery\Exception\ShippingDeclarationException;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Service\Delivery\ShippingDeclarationService;
use App\Service\Delivery\StoreDeliveryCarrierManager;
use App\Tests\Tools\Delivery\FakeDeliveryProvider;
use App\Security\PermissionCatalog;
use App\Security\PermissionChecker;
use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ShippingDeclarationServiceTest extends KernelTestCase
{
	private EntityManagerInterface $entityManager;
	private DeliveryCarrier $carrier;

	protected function setUp(): void
	{
		self::bootKernel();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		// Reuse the catalog carrier seeded by the migration (code matches the fake provider).
		$this->carrier = $this->entityManager->getRepository(DeliveryCarrier::class)->findOneBy(['code' => 'nova_poshta'])
			?? $this->persistCarrier();
	}

	protected function tearDown(): void
	{
		parent::tearDown();
		unset($this->entityManager, $this->carrier);
	}

	public function testGenerateCreatesDeclaration(): void
	{
		$store = $this->persistStore();
		$this->persistStoreCarrier($store, enabled: true);
		$shipment = $this->persistShipment($store);

		$declaration = $this->service()->generate($shipment, $this->carrier);

		self::assertSame(ShippingDeclarationStatus::CREATED, $declaration->getStatus());
		self::assertNotNull($declaration->getExternalNumber());
		self::assertSame($shipment, $declaration->getInventoryDocument());
		self::assertSame('50.0000', $declaration->getCost());
		self::assertNotNull($declaration->getRecipientSnapshot());
	}

	public function testGenerateIsIdempotentPerShipment(): void
	{
		$store = $this->persistStore();
		$this->persistStoreCarrier($store, enabled: true);
		$shipment = $this->persistShipment($store);
		$service = $this->service();

		$service->generate($shipment, $this->carrier);

		$this->expectException(DeclarationAlreadyExistsException::class);
		$service->generate($shipment, $this->carrier);
	}

	public function testGenerateRejectsDisabledCarrier(): void
	{
		$store = $this->persistStore();
		$this->persistStoreCarrier($store, enabled: false);
		$shipment = $this->persistShipment($store);

		$this->expectException(ShippingDeclarationException::class);
		$this->service()->generate($shipment, $this->carrier);
	}

	public function testGenerateRejectsNonShipmentDocument(): void
	{
		$store = $this->persistStore();
		$this->persistStoreCarrier($store, enabled: true);
		$shipment = $this->persistShipment($store, type: InventoryDocumentType::WRITE_OFF);

		$this->expectException(ShippingDeclarationException::class);
		$this->service()->generate($shipment, $this->carrier);
	}

	public function testProviderFailureMarksDeclarationFailed(): void
	{
		$store = $this->persistStore();
		$this->persistStoreCarrier($store, enabled: true);
		$shipment = $this->persistShipment($store);

		$service = $this->service(static fn (): DeliveryDeclarationResult => DeliveryDeclarationResult::failure('carrier down'));
		$declaration = $service->generate($shipment, $this->carrier);

		self::assertSame(ShippingDeclarationStatus::FAILED, $declaration->getStatus());
		self::assertSame('carrier down', $declaration->getErrorMessage());
		self::assertNull($declaration->getExternalNumber());
	}

	public function testBulkIsolatesSuccessesSkipsAndFailures(): void
	{
		$store = $this->persistStore();
		$this->persistStoreCarrier($store, enabled: true);

		$ok = $this->persistShipment($store);
		$already = $this->persistShipment($store);
		$failing = $this->persistShipment($store, number: 'SHP-FAILME-' . uniqid());

		// Fail only the shipment whose reference carries the marker.
		$service = $this->service(static function ($request): DeliveryDeclarationResult {
			return str_contains((string) $request->reference, 'FAILME')
				? DeliveryDeclarationResult::failure('rejected')
				: DeliveryDeclarationResult::success(externalNumber: 'TTN-' . uniqid(), cost: '50.0000', currencyCode: 'UAH');
		});

		// Pre-create an active declaration so the bulk run skips it.
		$service->generate($already, $this->carrier);

		$result = $service->generateBulk([$ok, $already, $failing], $this->carrier);

		self::assertSame(1, $result->createdCount(), 'one fresh shipment should succeed');
		self::assertSame([$already->getId()], $result->skipped);
		self::assertArrayHasKey($failing->getId(), $result->failed);
		self::assertSame('rejected', $result->failed[$failing->getId()]);
	}

	public function testCancelMarksDeclarationCanceled(): void
	{
		$store = $this->persistStore();
		$this->persistStoreCarrier($store, enabled: true);
		$shipment = $this->persistShipment($store);
		$service = $this->service();

		$declaration = $service->generate($shipment, $this->carrier);
		$canceled = $service->cancel($declaration);

		self::assertSame(ShippingDeclarationStatus::CANCELED, $canceled->getStatus());
		self::assertNotNull($canceled->getCanceledAt());
		// The slot is free again: a new declaration can be generated.
		self::assertNull($this->declarationRepository()->findActiveForInventoryDocument($shipment));
	}

	private function service(?Closure $createHandler = null): ShippingDeclarationService
	{
		$registry = new DeliveryProviderRegistry([new FakeDeliveryProvider('nova_poshta', $createHandler)]);

		return new ShippingDeclarationService(
			$this->entityManager,
			new ConcurrencyGuard($this->entityManager),
			$this->declarationRepository(),
			$this->storeCarrierManager(),
			new DispatchContextResolver($this->entityManager->getRepository(DispatchLocationCarrier::class)),
			new DispatchAccessChecker(new PermissionChecker(new PermissionCatalog())),
			new DeliveryShipmentRequestFactory(new \App\Service\Delivery\Measurement\ProductMeasurementCalculator()),
			$registry,
		);
	}

	private function declarationRepository(): ShippingDeclarationRepository
	{
		return $this->entityManager->getRepository(ShippingDeclaration::class);
	}

	private function storeCarrierManager(): StoreDeliveryCarrierManager
	{
		return new StoreDeliveryCarrierManager(
			$this->entityManager,
			$this->entityManager->getRepository(StoreDeliveryCarrier::class),
			new CredentialCipher('test-application-secret-value'),
		);
	}

	private function persistCarrier(): DeliveryCarrier
	{
		$carrier = (new DeliveryCarrier())->setCode('nova_poshta')->setName('Nova Poshta');
		$this->entityManager->persist($carrier);
		$this->entityManager->flush();

		return $carrier;
	}

	private function persistStoreCarrier(Store $store, bool $enabled): StoreDeliveryCarrier
	{
		$storeCarrier = (new StoreDeliveryCarrier())
			->setStore($store)
			->setCarrier($this->carrier)
			->setEnabled($enabled)
			->setSettings(['senderCity' => 'Kyiv']);

		$this->entityManager->persist($storeCarrier);
		$this->entityManager->flush();

		return $storeCarrier;
	}

	private function persistShipment(
		Store $store,
		InventoryDocumentType $type = InventoryDocumentType::SALE_SHIPMENT,
		?string $number = null,
	): InventoryDocument
	{
		$category = (new Category())->setStore($store)->setName('Cat-' . uniqid())->setLevel(1);
		$unit = (new Unit())->setStore($store)->setCode('pcs-' . uniqid())->setName('pcs')->setPrecision(0);
		$product = (new Product())
			->setStore($store)->setCategory($category)->setUnit($unit)
			->setName('Product')->setCode('SKU-' . uniqid())
			->setCanBeSold(true)->setCanBePurchased(false)->setCanBeManufactured(false);
		$warehouse = (new Warehouse())->setStore($store)->setName('WH-' . uniqid());
		$storeCarrier = $this->entityManager->getRepository(StoreDeliveryCarrier::class)->findOneBy(['store' => $store, 'carrier' => $this->carrier]);
		$contact = (new StoreContactProfile())->setStore($store)->setName('Contact-' . uniqid())->setPhone($store->getPhone());
		$location = (new DispatchLocation())->setStore($store)->setName('Dispatch-' . uniqid())->setCity('Kyiv')->setContactProfile($contact);
		$warehouse->setDispatchLocation($location);
		$locationCarrier = (new DispatchLocationCarrier())->setDispatchLocation($location)->setStoreDeliveryCarrier($storeCarrier)->setSettings(['senderCityRef' => 'city-ref']);

		$document = (new InventoryDocument())
			->setStore($store)
			->setNumber($number ?? 'SHP-' . uniqid())
			->setType($type)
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

		foreach ([$category, $unit, $product, $contact, $location, $locationCarrier, $warehouse, $document] as $entity) {
			$this->entityManager->persist($entity);
		}

		$this->entityManager->flush();

		return $document;
	}

	private function persistStore(): Store
	{
		$slug = 'delivery-store-' . uniqid();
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
