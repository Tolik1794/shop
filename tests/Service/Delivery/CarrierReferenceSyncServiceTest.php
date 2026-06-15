<?php

namespace App\Tests\Service\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierReferenceCity;
use App\Entity\Delivery\CarrierReferenceSync;
use App\Entity\Delivery\CarrierReferenceWarehouse;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\LegalEntity;
use App\Enum\LegalEntityTypeEnum;
use App\Enum\TaxSystemEnum;
use App\Repository\Delivery\CarrierAccountRepository;
use App\Repository\Delivery\CarrierReferenceCityRepository;
use App\Repository\Delivery\CarrierReferenceSyncRepository;
use App\Repository\Delivery\CarrierReferenceWarehouseRepository;
use App\Service\Delivery\CarrierAddressLookup;
use App\Service\Delivery\CarrierReferenceSyncService;
use App\Service\Delivery\CredentialCipher;
use App\Service\Delivery\Dto\CityOption;
use App\Service\Delivery\Dto\ReferenceSyncResult;
use App\Service\Delivery\Dto\ReferenceWarehouseRow;
use App\Service\Delivery\Dto\WarehouseQuery;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Tests\Tools\Delivery\FakeDeliveryProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CarrierReferenceSyncServiceTest extends KernelTestCase
{
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		self::bootKernel();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	protected function tearDown(): void
	{
		parent::tearDown();
		unset($this->entityManager);
	}

	public function testSyncPopulatesCacheAndBookkeeping(): void
	{
		$carrier = $this->persistCarrier();
		$this->persistAccountWithCredentials($carrier);

		$result = ReferenceSyncResult::success(
			[new CityOption('city-1', 'Kyiv', 'Kyiv region')],
			[new ReferenceWarehouseRow('city-1', 'wh-1', 'Branch #1', ReferenceWarehouseRow::TYPE_BRANCH, '1', 'Main st', '10.000', null)],
		);

		$service = $this->service($carrier->getCode(), $result);
		$service->sync($carrier);

		$cityRepo = $this->entityManager->getRepository(CarrierReferenceCity::class);
		$warehouseRepo = $this->entityManager->getRepository(CarrierReferenceWarehouse::class);
		self::assertSame(1, $cityRepo->countForCarrier($carrier));
		self::assertSame(1, $warehouseRepo->countForCarrier($carrier));

		$sync = $this->entityManager->getRepository(CarrierReferenceSync::class)
			->findOneForCarrierAndKind($carrier, CarrierReferenceSync::KIND_CITIES);
		self::assertNotNull($sync);
		self::assertSame(CarrierReferenceSync::STATUS_OK, $sync->getStatus());
		self::assertSame(1, $sync->getCount());
		self::assertNotNull($sync->getLastSyncedAt());

		// The cache-backed lookup reads what was synced and computes capacity fit.
		$lookup = new CarrierAddressLookup($cityRepo, $warehouseRepo);
		self::assertCount(1, $lookup->searchCities($carrier, 'Kyiv'));

		$fitting = $lookup->listWarehouses($carrier, 'city-1', new WarehouseQuery(weightKg: '5'));
		self::assertCount(1, $fitting);
		self::assertTrue($fitting[0]->fits);

		$tooHeavy = $lookup->listWarehouses($carrier, 'city-1', new WarehouseQuery(weightKg: '50'));
		self::assertFalse($tooHeavy[0]->fits);
	}

	public function testSyncWithoutCredentialsRecordsFailure(): void
	{
		$carrier = $this->persistCarrier();

		$service = $this->service($carrier->getCode(), ReferenceSyncResult::success([], []));
		$service->sync($carrier);

		$sync = $this->entityManager->getRepository(CarrierReferenceSync::class)
			->findOneForCarrierAndKind($carrier, CarrierReferenceSync::KIND_CITIES);
		self::assertNotNull($sync);
		self::assertSame(CarrierReferenceSync::STATUS_FAILED, $sync->getStatus());
	}

	private function service(string $code, ReferenceSyncResult $result): CarrierReferenceSyncService
	{
		$registry = new DeliveryProviderRegistry([new FakeDeliveryProvider($code, null, null, $result)]);

		return new CarrierReferenceSyncService(
			$this->entityManager,
			$registry,
			$this->entityManager->getRepository(CarrierAccount::class),
			$this->entityManager->getRepository(CarrierReferenceCity::class),
			$this->entityManager->getRepository(CarrierReferenceWarehouse::class),
			$this->entityManager->getRepository(CarrierReferenceSync::class),
			new CredentialCipher('test-application-secret-value'),
		);
	}

	private function persistCarrier(): DeliveryCarrier
	{
		$carrier = (new DeliveryCarrier())->setCode('fake-ref-' . uniqid())->setName('Fake carrier');
		$this->entityManager->persist($carrier);
		$this->entityManager->flush();

		return $carrier;
	}

	private function persistAccountWithCredentials(DeliveryCarrier $carrier): CarrierAccount
	{
		$slug = 'ref-le-' . uniqid();
		$legalEntity = (new LegalEntity())
			->setName($slug)
			->setType(LegalEntityTypeEnum::FOP)
			->setTaxNumber(substr(str_replace('.', '', uniqid('', true)), 0, 12))
			->setTaxSystem(TaxSystemEnum::SIMPLIFIED);
		$this->entityManager->persist($legalEntity);

		$account = (new CarrierAccount())
			->setCarrier($carrier)
			->setLegalEntity($legalEntity)
			->setEnabled(true)
			->setIsDefault(true)
			->setCredentials((new CredentialCipher('test-application-secret-value'))->encryptArray(['apiKey' => 'k']));
		$this->entityManager->persist($account);
		$this->entityManager->flush();

		return $account;
	}
}
