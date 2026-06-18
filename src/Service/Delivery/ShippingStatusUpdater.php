<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\ShippingDeclaration;
use App\Repository\Delivery\ShippingDeclarationRepository;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Service\ExternalApi\ExternalApiRequestContext;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;

/**
 * Refreshes carrier-side status for declarations. The carrier API call runs
 * outside the database transaction; the result is persisted under a row lock.
 * Driven by a console command (polling) and a manual refresh action.
 */
class ShippingStatusUpdater
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly ConcurrencyGuard $concurrencyGuard,
		private readonly ShippingDeclarationRepository $declarationRepository,
		private readonly CarrierAccountManager $carrierAccountManager,
		private readonly DeliveryProviderRegistry $providerRegistry,
	)
	{
	}

	/**
	 * Refreshes one declaration. Returns true when the stored status changed.
	 */
	public function refresh(ShippingDeclaration $declaration): bool
	{
		$carrier = $declaration->getCarrier();
		$store = $declaration->getStore();
		$externalNumber = $declaration->getExternalNumber();

		if ($carrier === null || $store === null || $externalNumber === null || !$declaration->getStatus()->isTrackable()) {
			return false;
		}

		$provider = $this->providerRegistry->getOrNull($carrier->getCode() ?? '');
		$account = $this->carrierAccountManager->resolveForStore($store, $carrier);

		if ($provider === null || $account === null) {
			return false;
		}

		$credentials = $this->carrierAccountManager->decryptCredentials($account);

		try {
			$shipment = $declaration->getInventoryDocument();
			$order = $shipment?->getOrder();
			$result = $provider->trackStatus($externalNumber, $credentials, new ExternalApiRequestContext(
				store: $store,
				relatedEntityType: 'shipping_declaration',
				relatedEntityId: $declaration->getId(),
				relatedEntityLabel: 'TTN ' . $externalNumber,
				metadata: [
					'inventory_document_id' => $shipment?->getId(),
					'inventory_document_number' => $shipment?->getNumber(),
					'order_id' => $order?->getId(),
					'order_number' => $order?->getNumber(),
				],
			));
		} catch (Throwable) {
			// Transient carrier/network errors must not break a polling batch.
			$this->touchCheckedAt($declaration);

			return false;
		}

		if (!$result->successful || $result->status === null) {
			$this->touchCheckedAt($declaration);

			return false;
		}

		$previousStatus = $declaration->getStatus();

		$this->entityManager->wrapInTransaction(function () use ($declaration, $result): void {
			$this->concurrencyGuard->lock($declaration);

			$declaration
				->setStatus($result->status)
				->setEstimatedDeliveryDate($result->estimatedDeliveryDate ?? $declaration->getEstimatedDeliveryDate())
				->setLastResponse($result->rawResponse)
				->setLastStatusCheckedAt(new DateTimeImmutable())
				->setUpdatedAt(new DateTimeImmutable());

			$this->entityManager->flush();
		});

		return $declaration->getStatus() !== $previousStatus;
	}

	/**
	 * Polls all trackable declarations and returns how many changed status.
	 */
	public function refreshTrackable(int $limit = 100): int
	{
		$changed = 0;

		foreach ($this->declarationRepository->findTrackable($limit) as $declaration) {
			if ($this->refresh($declaration)) {
				++$changed;
			}
		}

		return $changed;
	}

	private function touchCheckedAt(ShippingDeclaration $declaration): void
	{
		$this->entityManager->wrapInTransaction(function () use ($declaration): void {
			$this->concurrencyGuard->lock($declaration);
			$declaration->setLastStatusCheckedAt(new DateTimeImmutable());
			$this->entityManager->flush();
		});
	}
}
