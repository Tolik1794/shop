<?php

namespace App\Tests\Service\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierSendingPoint;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\Warehouse;
use App\Enum\ActiveStatusEnum;
use App\Repository\Delivery\CarrierAccountRepository;
use App\Repository\Delivery\CarrierSendingPointRepository;
use App\Repository\Delivery\CarrierShipmentDefaultsRepository;
use App\Repository\Delivery\CarrierStoreLinkRepository;
use App\Service\Delivery\CarrierAccountManager;
use App\Service\Delivery\Cost\DeliveryCostCalculator;
use App\Service\Delivery\Cost\DeliveryCostLine;
use App\Service\Delivery\Cost\DeliveryCostPackage;
use App\Service\Delivery\Cost\DeliveryCostRequest;
use App\Service\Delivery\CredentialCipher;
use App\Service\Delivery\DeliveryShipmentRequestFactory;
use App\Service\Delivery\Measurement\ProductMeasurementCalculator;
use App\Service\Delivery\Provider\DeliveryProviderInterface;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Service\Delivery\SendingPointResolver;
use App\Tests\Tools\Delivery\FakeDeliveryProvider;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class DeliveryCostCalculatorTest extends TestCase
{
	private Store $store;
	private DeliveryCarrier $carrier;
	private CarrierAccount $account;

	protected function setUp(): void
	{
		$this->store = new Store();
		$this->carrier = (new DeliveryCarrier())->setCode('fake')->setName('Fake');
		$this->account = new CarrierAccount();
	}

	public function testSumsPricedPackagesAcrossWarehouses(): void
	{
		$calculator = $this->calculator(new FakeDeliveryProvider());

		$quote = $calculator->calculate($this->request([
			$this->package('WH Kyiv', $this->product('Box', '1.000')),
			$this->package('WH Lviv', $this->product('Bag', '0.500')),
		]));

		self::assertTrue($quote->successful);
		// FakeDeliveryProvider quotes 42.0000 per package.
		self::assertSame('84.00', $quote->totalCost);
		self::assertSame('UAH', $quote->currencyCode);
		self::assertSame('14.00', $quote->codFee);
		self::assertCount(2, $quote->packages);
		self::assertSame('7.0000', $quote->packages[0]->codFee);
		self::assertSame([], $quote->warnings);
	}

	public function testMissingWeightProducesWarningAndPartialEstimate(): void
	{
		$calculator = $this->calculator(new FakeDeliveryProvider());

		$quote = $calculator->calculate($this->request([
			$this->package('WH Kyiv', $this->product('Box', '1.000')),
			$this->package('WH Lviv', $this->product('No weight', null)),
		]));

		self::assertFalse($quote->successful);
		self::assertSame('42.00', $quote->totalCost); // only the priceable package
		self::assertNotEmpty($quote->warnings);
	}

	public function testNoDestinationCityYieldsWarning(): void
	{
		$calculator = $this->calculator(new FakeDeliveryProvider());

		$quote = $calculator->calculate($this->request(
			[$this->package('WH Kyiv', $this->product('Box', '1.000'))],
			cityRef: null,
		));

		self::assertFalse($quote->successful);
		self::assertNull($quote->totalCost);
		self::assertSame(['delivery.cost.warning.no_destination'], $quote->warnings);
	}

	public function testCarrierWithoutPricingYieldsWarning(): void
	{
		// A provider that does not implement the pricing capability.
		$provider = $this->createMock(DeliveryProviderInterface::class);
		$provider->method('getCode')->willReturn('fake');
		$calculator = $this->calculator($provider);

		$quote = $calculator->calculate($this->request([
			$this->package('WH Kyiv', $this->product('Box', '1.000')),
		]));

		self::assertFalse($quote->successful);
		self::assertSame(['delivery.cost.warning.carrier_no_pricing'], $quote->warnings);
	}

	public function testUnassignedProductsAreWarned(): void
	{
		$calculator = $this->calculator(new FakeDeliveryProvider());

		$quote = $calculator->calculate($this->request(
			[$this->package('WH Kyiv', $this->product('Box', '1.000'))],
			unassigned: ['Loose item'],
		));

		self::assertFalse($quote->successful);
		self::assertContains('delivery.cost.warning.no_warehouse', $quote->warnings);
	}

	/**
	 * @param DeliveryCostPackage[] $packages
	 */
	private function request(array $packages, ?string $cityRef = 'city-1', array $unassigned = []): DeliveryCostRequest
	{
		return new DeliveryCostRequest(
			store: $this->store,
			carrier: $this->carrier,
			packages: $packages,
			cityRef: $cityRef,
			warehouseRef: 'wh-1',
			cityName: 'Kyiv',
			codEnabled: true,
			currencyCode: 'UAH',
			unassignedProductNames: $unassigned,
		);
	}

	private function package(string $warehouseName, Product $product): DeliveryCostPackage
	{
		$warehouse = (new Warehouse())
			->setName($warehouseName)
			->setStore($this->store)
			->setCity('Kyiv')
			->setAddress('Somewhere 1');

		return new DeliveryCostPackage($warehouse, [
			new DeliveryCostLine($product, '2', '100.00'),
		]);
	}

	private function product(string $name, ?string $weight): Product
	{
		return (new Product())
			->setName($name)
			->setWeight($weight)
			->setLengthCm('10')
			->setWidthCm('10')
			->setHeightCm('10');
	}

	private function calculator(DeliveryProviderInterface $provider): DeliveryCostCalculator
	{
		$registry = $this->createMock(DeliveryProviderRegistry::class);
		$registry->method('getOrNull')->willReturn($provider);

		$productMeasurement = new ProductMeasurementCalculator();

		return new DeliveryCostCalculator(
			$registry,
			$this->accountManager(),
			$this->sendingPointResolver(),
			new DeliveryShipmentRequestFactory($productMeasurement),
			$productMeasurement,
			$this->translator(),
		);
	}

	private function accountManager(): CarrierAccountManager
	{
		$storeLinks = $this->createMock(CarrierStoreLinkRepository::class);
		$storeLinks->method('findEnabledForStoreAndCarrier')->willReturnCallback(
			fn (): array => [(new \App\Entity\Delivery\CarrierStoreLink())->setStore($this->store)->setAccount($this->account)],
		);
		$storeLinks->method('findOneForStoreAndAccount')->willReturn(null);

		$cipher = $this->createMock(CredentialCipher::class);
		$cipher->method('decryptArray')->willReturn([]);

		return new CarrierAccountManager(
			$this->createMock(EntityManagerInterface::class),
			$this->createMock(CarrierAccountRepository::class),
			$storeLinks,
			$cipher,
		);
	}

	private function sendingPointResolver(): SendingPointResolver
	{
		$points = $this->createMock(CarrierSendingPointRepository::class);
		$points->method('findEnabledForAccountAndWarehouse')->willReturnCallback(
			static fn (CarrierAccount $account, Warehouse $warehouse): CarrierSendingPoint => (new CarrierSendingPoint())
				->setStatus(ActiveStatusEnum::ACTIVE)
				->setWarehouse($warehouse)
				->setExternalCityRef('sender-city')
				->setExternalAddressRef('sender-wh'),
		);

		return new SendingPointResolver(
			$points,
			$this->createMock(CarrierShipmentDefaultsRepository::class),
			$this->createMock(CarrierStoreLinkRepository::class),
		);
	}

	private function translator(): TranslatorInterface
	{
		$translator = $this->createMock(TranslatorInterface::class);
		$translator->method('trans')->willReturnArgument(0);

		return $translator;
	}
}
