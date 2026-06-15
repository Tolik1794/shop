<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierStoreLink;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\LegalEntity;
use App\Entity\Store;
use App\Repository\Delivery\CarrierAccountRepository;
use App\Repository\Delivery\CarrierStoreLinkRepository;
use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Provider\CarrierSettingField;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Resolves the carrier account a store ships under, exposes its decrypted credentials for
 * API calls, and owns account persistence (credential encryption, store linkage). Keeps
 * the cipher out of controllers and the declaration service.
 *
 * A store may be linked to several accounts of the same carrier (different legal
 * entities); the account flagged default is preferred, otherwise the first enabled link.
 */
final readonly class CarrierAccountManager
{
	public function __construct(
		private EntityManagerInterface $entityManager,
		private CarrierAccountRepository $accountRepository,
		private CarrierStoreLinkRepository $storeLinkRepository,
		private CredentialCipher $cipher,
	)
	{
	}

	/**
	 * The enabled account a store should use for a carrier (default first), or null when
	 * the store is not linked to any enabled account of that carrier.
	 */
	public function resolveForStore(Store $store, DeliveryCarrier $carrier): ?CarrierAccount
	{
		$links = $this->storeLinkRepository->findEnabledForStoreAndCarrier($store, $carrier);

		$resolved = null;
		foreach ($links as $link) {
			$account = $link->getAccount();
			if ($account === null) {
				continue;
			}

			if ($account->isDefault()) {
				return $account;
			}

			$resolved ??= $account;
		}

		return $resolved;
	}

	public function decryptCredentials(CarrierAccount $account): CarrierCredentials
	{
		return new CarrierCredentials($this->cipher->decryptArray($account->getCredentials()));
	}

	/**
	 * Active carriers a store can ship with (has an enabled account for).
	 *
	 * @return \App\Entity\Delivery\DeliveryCarrier[]
	 */
	public function enabledCarriersForStore(Store $store): array
	{
		return $this->storeLinkRepository->findEnabledCarriersForStore($store);
	}

	public function getRepository(): CarrierAccountRepository
	{
		return $this->accountRepository;
	}

	public function getStoreLinkRepository(): CarrierStoreLinkRepository
	{
		return $this->storeLinkRepository;
	}

	/**
	 * The account a store configures for a carrier (its own legal entity's account), or
	 * null when the store has no legal entity or no account yet. The per-account settings
	 * tabs (contacts, sending points, defaults, service mapping) operate on this account.
	 */
	public function resolveStoreAccount(Store $store, DeliveryCarrier $carrier): ?CarrierAccount
	{
		$legalEntity = $store->getLegalEntity();

		return $legalEntity !== null
			? $this->accountRepository->findOneForCarrierAndLegalEntity($carrier, $legalEntity)
			: null;
	}

	/**
	 * Returns or creates (unsaved) the account for a carrier and legal entity, so the edit
	 * form always has an object to bind to.
	 */
	public function findOrCreate(DeliveryCarrier $carrier, LegalEntity $legalEntity): CarrierAccount
	{
		return $this->accountRepository->findOneForCarrierAndLegalEntity($carrier, $legalEntity)
			?? (new CarrierAccount())->setCarrier($carrier)->setLegalEntity($legalEntity);
	}

	/**
	 * Whether the account already has a stored secret for any of the sensitive fields,
	 * for showing a masked "secret on file" marker without ever echoing the value.
	 *
	 * @param CarrierSettingField[] $sensitiveFields
	 */
	public function hasStoredSecret(CarrierAccount $account, array $sensitiveFields): bool
	{
		$stored = $this->cipher->decryptArray($account->getCredentials());

		foreach ($sensitiveFields as $field) {
			if (isset($stored[$field->key]) && $stored[$field->key] !== '') {
				return true;
			}
		}

		return false;
	}

	/**
	 * Applies submitted sensitive credential values to the account, preserving existing
	 * secrets when a field is submitted empty. When the operator lacks the credentials
	 * permission, the stored secrets are left untouched (the form never exposed them).
	 *
	 * @param array<string, mixed>  $values         submitted values keyed by field key
	 * @param CarrierSettingField[] $sensitiveFields
	 */
	public function applyCredentials(CarrierAccount $account, array $values, array $sensitiveFields, bool $canManageCredentials): void
	{
		if (!$canManageCredentials) {
			return;
		}

		$existing = $this->cipher->decryptArray($account->getCredentials());
		$credentials = $existing;

		foreach ($sensitiveFields as $field) {
			$submitted = $values[$field->key] ?? null;
			$value = is_string($submitted) ? trim($submitted) : '';

			if ($value !== '') {
				$credentials[$field->key] = $value;
			}
			// Empty submit keeps the previously stored secret instead of clearing it.
		}

		$account->setCredentials($credentials === [] ? null : $this->cipher->encryptArray($credentials));
	}

	/**
	 * Persists the account and ensures the store is linked to it (multi-store availability).
	 */
	public function save(CarrierAccount $account, Store $store): void
	{
		$account->setUpdatedAt(new DateTimeImmutable());
		$this->entityManager->persist($account);

		$link = $this->storeLinkRepository->findOneForStoreAndAccount($store, $account);
		if ($link === null) {
			$link = (new CarrierStoreLink())->setStore($store)->setAccount($account)->setEnabled($account->isEnabled());
			$this->entityManager->persist($link);
		}

		$this->entityManager->flush();
	}
}
