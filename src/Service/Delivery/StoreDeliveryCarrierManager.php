<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\Store;
use App\Repository\Delivery\StoreDeliveryCarrierRepository;
use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Provider\CarrierSettingField;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Owns the lifecycle of per-store carrier configuration: encrypting credentials
 * on save and decrypting them for API calls. Keeps the cipher out of controllers,
 * forms and the declaration service.
 */
class StoreDeliveryCarrierManager
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly StoreDeliveryCarrierRepository $repository,
		private readonly CredentialCipher $cipher,
	)
	{
	}

	public function getRepository(): StoreDeliveryCarrierRepository
	{
		return $this->repository;
	}

	public function findEnabled(Store $store, DeliveryCarrier $carrier): ?StoreDeliveryCarrier
	{
		$storeCarrier = $this->repository->findOneForStoreAndCarrier($store, $carrier);

		return $storeCarrier !== null && $storeCarrier->isEnabled() ? $storeCarrier : null;
	}

	/**
	 * Returns or creates (unsaved) the configuration row for a store/carrier pair,
	 * so the edit form always has an object to bind to.
	 */
	public function findOrCreate(Store $store, DeliveryCarrier $carrier): StoreDeliveryCarrier
	{
		return $this->repository->findOneForStoreAndCarrier($store, $carrier)
			?? (new StoreDeliveryCarrier())->setStore($store)->setCarrier($carrier);
	}

	public function decryptCredentials(StoreDeliveryCarrier $storeCarrier): CarrierCredentials
	{
		return new CarrierCredentials($this->cipher->decryptArray($storeCarrier->getCredentials()));
	}

	/**
	 * Splits submitted field values into encrypted credentials and plain settings
	 * according to the provider field schema, preserving existing secret values
	 * when a sensitive field is submitted empty (so keys are not wiped on edit).
	 *
	 * @param array<string, mixed>  $values
	 * @param CarrierSettingField[] $fields
	 */
	public function applyConfiguration(StoreDeliveryCarrier $storeCarrier, array $values, array $fields): void
	{
		$existingCredentials = $this->cipher->decryptArray($storeCarrier->getCredentials());
		$credentials = [];
		$settings = $storeCarrier->getSettings() ?? [];

		foreach ($fields as $field) {
			$submitted = $values[$field->key] ?? null;

			if ($field->sensitive) {
				$value = is_string($submitted) ? trim($submitted) : '';
				// Empty submit keeps the previously stored secret instead of clearing it.
				$credentials[$field->key] = $value !== '' ? $value : ($existingCredentials[$field->key] ?? null);

				if ($credentials[$field->key] === null) {
					unset($credentials[$field->key]);
				}

				continue;
			}

			$settings[$field->key] = is_string($submitted) ? trim($submitted) : $submitted;
		}

		$storeCarrier->setCredentials($credentials === [] ? null : $this->cipher->encryptArray($credentials));
		$storeCarrier->setSettings($settings === [] ? null : $settings);
	}

	/**
	 * Current plain (non-sensitive) settings plus a masked marker for whether each
	 * sensitive field already has a stored value, for pre-filling the edit form.
	 *
	 * @param CarrierSettingField[] $fields
	 *
	 * @return array<string, mixed>
	 */
	public function formValues(StoreDeliveryCarrier $storeCarrier, array $fields): array
	{
		$settings = $storeCarrier->getSettings() ?? [];
		$storedCredentials = $this->cipher->decryptArray($storeCarrier->getCredentials());
		$values = [];

		foreach ($fields as $field) {
			// Never echo secrets back into the form; only signal that a value exists.
			$values[$field->key] = $field->sensitive ? '' : ($settings[$field->key] ?? null);
		}

		return $values + ['__hasSecret' => array_filter(
			array_map(static fn (CarrierSettingField $f): bool => $f->sensitive && isset($storedCredentials[$f->key]), $fields),
		) !== []];
	}

	public function save(StoreDeliveryCarrier $storeCarrier): void
	{
		$storeCarrier->setUpdatedAt(new DateTimeImmutable());
		$this->entityManager->persist($storeCarrier);
		$this->entityManager->flush();
	}
}
