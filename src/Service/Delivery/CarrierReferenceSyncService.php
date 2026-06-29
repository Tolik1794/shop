<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\CarrierReferenceCity;
use App\Entity\Delivery\CarrierReferenceSync;
use App\Entity\Delivery\CarrierReferenceWarehouse;
use App\Entity\Delivery\DeliveryCarrier;
use App\Repository\Delivery\CarrierAccountRepository;
use App\Repository\Delivery\CarrierReferenceCityRepository;
use App\Repository\Delivery\CarrierReferenceSyncRepository;
use App\Repository\Delivery\CarrierReferenceWarehouseRepository;
use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\ReferenceSyncResult;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Refreshes the local cache of a carrier's city/warehouse directory from its API, so the
 * order address picker reads the cache instead of issuing a live request per search.
 *
 * Carrier directories are large; the single outbound sync runs through the provider's
 * {@see \App\Service\Delivery\Provider\DeliveryAddressProviderInterface::syncReferenceData()}
 * and is invoked from a console command (cron), never per page request. Credentials are
 * account-independent here — any enabled account of the carrier that has a key is used.
 */
final class CarrierReferenceSyncService
{
	private const int BATCH_SIZE = 500;

	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly DeliveryProviderRegistry $providerRegistry,
		private readonly CarrierAccountRepository $accountRepository,
		private readonly CarrierReferenceCityRepository $cityRepository,
		private readonly CarrierReferenceWarehouseRepository $warehouseRepository,
		private readonly CarrierReferenceSyncRepository $syncRepository,
		private readonly CredentialCipher $cipher,
	)
	{
	}

	/**
	 * Syncs both directories for a carrier. Returns a human-readable summary; the per-kind
	 * bookkeeping lives on {@see CarrierReferenceSync}.
	 */
	public function sync(DeliveryCarrier $carrier): string
	{
		$provider = $this->providerRegistry->getAddressProvider($carrier->getCode() ?? '');
		if ($provider === null) {
			$this->recordFailure($carrier, 'Carrier has no address directory integration.');

			return 'No address integration for ' . $carrier->getName() . '.';
		}

		$account = $this->accountRepository->findOneWithCredentials($carrier);
		if ($account === null) {
			$this->recordFailure($carrier, 'No enabled account with credentials to authenticate the sync.');

			return 'No credentials available for ' . $carrier->getName() . '.';
		}

		$credentials = new CarrierCredentials($this->cipher->decryptArray($account->getCredentials()));
		$result = $provider->syncReferenceData($credentials);

		if (!$result->successful) {
			$this->recordFailure($carrier, $result->errorMessage ?? 'Reference sync failed.');

			return 'Sync failed for ' . $carrier->getName() . ': ' . ($result->errorMessage ?? 'unknown error');
		}

		return $this->persist($carrier, $result);
	}

	private function persist(DeliveryCarrier $carrier, ReferenceSyncResult $result): string
	{
		// Replace both directories inside one transaction: clear then re-insert in batches so a
		// mid-sync failure rolls back to the previous complete cache instead of leaving a partial
		// or duplicated directory. The unique (carrier, external_ref) index is the last-resort
		// guard against duplicate rows.
		return $this->entityManager->wrapInTransaction(function () use ($carrier, $result): string {
			$this->cityRepository->deleteForCarrier($carrier);
			$cityCount = 0;
			foreach ($result->cities as $city) {
				$entity = (new CarrierReferenceCity())
					->setCarrier($carrier)
					->setExternalRef($city->ref)
					->setName($city->name)
					->setAreaDescription($city->area);
				$this->entityManager->persist($entity);

				if ((++$cityCount % self::BATCH_SIZE) === 0) {
					$this->entityManager->flush();
				}
			}
			$this->entityManager->flush();

			$this->warehouseRepository->deleteForCarrier($carrier);
			$warehouseCount = 0;
			foreach ($result->warehouses as $warehouse) {
				$entity = (new CarrierReferenceWarehouse())
					->setCarrier($carrier)
					->setExternalRef($warehouse->ref)
					->setCityRef($warehouse->cityRef)
					->setName($warehouse->name)
					->setType($warehouse->type)
					->setNumber($warehouse->number)
					->setAddress($warehouse->address)
					->setMaxWeightKg($warehouse->maxWeightKg)
					->setMaxVolumeLiters($warehouse->maxVolumeLiters);
				$this->entityManager->persist($entity);

				if ((++$warehouseCount % self::BATCH_SIZE) === 0) {
					$this->entityManager->flush();
				}
			}
			$this->entityManager->flush();

			$this->recordSuccess($carrier, CarrierReferenceSync::KIND_CITIES, $cityCount);
			$this->recordSuccess($carrier, CarrierReferenceSync::KIND_WAREHOUSES, $warehouseCount);

			return sprintf('%s: %d cities, %d warehouses cached.', $carrier->getName(), $cityCount, $warehouseCount);
		});
	}

	private function recordSuccess(DeliveryCarrier $carrier, string $kind, int $count): void
	{
		$this->bookkeeping($carrier, $kind)
			->setStatus(CarrierReferenceSync::STATUS_OK)
			->setCount($count)
			->setMessage(null)
			->setLastSyncedAt(new DateTimeImmutable());
		$this->entityManager->flush();
	}

	private function recordFailure(DeliveryCarrier $carrier, string $message): void
	{
		foreach ([CarrierReferenceSync::KIND_CITIES, CarrierReferenceSync::KIND_WAREHOUSES] as $kind) {
			$this->bookkeeping($carrier, $kind)
				->setStatus(CarrierReferenceSync::STATUS_FAILED)
				->setMessage($message);
		}
		$this->entityManager->flush();
	}

	private function bookkeeping(DeliveryCarrier $carrier, string $kind): CarrierReferenceSync
	{
		$sync = $this->syncRepository->findOneForCarrierAndKind($carrier, $kind);

		if ($sync === null) {
			$sync = (new CarrierReferenceSync())->setCarrier($carrier)->setKind($kind);
			$this->entityManager->persist($sync);
		}

		return $sync;
	}
}
