<?php

namespace App\Service\Delivery;

use App\Entity\Currency;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\ShippingDeclaration;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\InventoryDocument;
use App\Entity\User\User;
use App\Enum\InventoryDocumentStatus;
use App\Enum\InventoryDocumentType;
use App\Enum\ShippingDeclarationStatus;
use App\Repository\Delivery\ShippingDeclarationRepository;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\Delivery\Dto\BulkDeclarationResult;
use App\Service\Delivery\Dto\DeliveryDeclarationResult;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\ShipmentParty;
use App\Service\Delivery\Exception\DeclarationAlreadyExistsException;
use App\Service\Delivery\Exception\ShippingDeclarationException;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;

/**
 * Orchestrates generation, bulk generation and cancellation of shipping
 * declarations through carrier providers.
 *
 * The external HTTP call never runs inside a database transaction. A declaration
 * is generated in three steps:
 *   1. short transaction: lock the shipment, enforce idempotency, reserve a
 *      PENDING declaration row;
 *   2. carrier API call outside any transaction;
 *   3. short transaction: lock the declaration and persist the result.
 * This avoids holding row locks across network I/O while keeping the
 * one-active-declaration-per-shipment invariant.
 */
class ShippingDeclarationService
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly ConcurrencyGuard $concurrencyGuard,
		private readonly ShippingDeclarationRepository $declarationRepository,
		private readonly StoreDeliveryCarrierManager $storeCarrierManager,
		private readonly DispatchContextResolver $dispatchContextResolver,
		private readonly DispatchAccessChecker $dispatchAccessChecker,
		private readonly DeliveryShipmentRequestFactory $requestFactory,
		private readonly DeliveryProviderRegistry $providerRegistry,
	)
	{
	}

	public function generate(InventoryDocument $shipment, DeliveryCarrier $carrier, ?User $actor = null): ShippingDeclaration
	{
		// Resolves (and validates the existence of) the provider before any writes.
		$provider = $this->providerRegistry->get($carrier->getCode() ?? '');

		$storeCarrier = $this->resolveStoreCarrier($shipment, $carrier);
		$this->assertShippable($shipment);
		$dispatchContext = $this->dispatchContextResolver->resolve($shipment, $storeCarrier);
		$this->dispatchAccessChecker->assertCanOperate($actor, $dispatchContext->location);

		// Throw outside the transaction: an exception inside wrapInTransaction closes
		// the EntityManager, which would abort the rest of a bulk run.
		$declaration = $this->reserveDeclaration($shipment, $carrier, $dispatchContext->location, $actor)
			?? throw new DeclarationAlreadyExistsException();

		$request = $this->requestFactory->build($shipment, $dispatchContext);
		$credentials = $this->storeCarrierManager->decryptCredentials($storeCarrier);

		try {
			$result = $provider->createDeclaration($request, $credentials);
		} catch (Throwable $exception) {
			$result = DeliveryDeclarationResult::failure($exception->getMessage());
		}

		return $this->finalizeDeclaration($declaration, $request, $result);
	}

	/**
	 * Generates declarations for many shipments with one carrier. Each shipment is
	 * isolated: a failure or conflict on one never aborts the others.
	 *
	 * @param iterable<InventoryDocument> $shipments
	 */
	public function generateBulk(iterable $shipments, DeliveryCarrier $carrier, ?User $actor = null): BulkDeclarationResult
	{
		$created = [];
		$skipped = [];
		$failed = [];

		foreach ($shipments as $shipment) {
			$shipmentId = $shipment->getId() ?? 0;

			try {
				$declaration = $this->generate($shipment, $carrier, $actor);

				if ($declaration->getStatus() === ShippingDeclarationStatus::CREATED) {
					$created[] = $declaration;
				} else {
					$failed[$shipmentId] = $declaration->getErrorMessage() ?? 'Carrier rejected the declaration.';
				}
			} catch (DeclarationAlreadyExistsException) {
				$skipped[] = $shipmentId;
			} catch (Throwable $exception) {
				$failed[$shipmentId] = $exception->getMessage();
			}
		}

		return new BulkDeclarationResult($created, $skipped, $failed);
	}

	public function cancel(ShippingDeclaration $declaration, ?User $actor = null): ShippingDeclaration
	{
		if (!$declaration->getStatus()->isCancelable()) {
			throw new ShippingDeclarationException('This declaration can no longer be canceled.');
		}

		if ($declaration->getDispatchLocation() !== null) {
			$this->dispatchAccessChecker->assertCanOperate($actor, $declaration->getDispatchLocation());
		} else {
			$this->dispatchAccessChecker->assertCanOperateLegacy($actor);
		}

		$carrier = $declaration->getCarrier();
		$store = $declaration->getStore();
		$provider = $carrier !== null ? $this->providerRegistry->getOrNull($carrier->getCode() ?? '') : null;
		$storeCarrier = $carrier !== null && $store !== null
			? $this->storeCarrierManager->getRepository()->findOneForStoreAndCarrier($store, $carrier)
			: null;

		// Best-effort carrier-side cancel; only attempted when we can authenticate.
		if ($provider !== null && $storeCarrier !== null && $declaration->getExternalId() !== null) {
			$credentials = $this->storeCarrierManager->decryptCredentials($storeCarrier);
			$result = $provider->cancelDeclaration($declaration->getExternalId(), $credentials);

			if (!$result->successful) {
				throw new ShippingDeclarationException($result->errorMessage ?? 'Carrier refused to cancel the declaration.');
			}
		}

		return $this->entityManager->wrapInTransaction(function () use ($declaration, $actor): ShippingDeclaration {
			$this->concurrencyGuard->lock($declaration);

			$declaration
				->setStatus(ShippingDeclarationStatus::CANCELED)
				->setCanceledAt(new DateTimeImmutable())
				->setCanceledBy($actor)
				->setUpdatedAt(new DateTimeImmutable());

			$this->entityManager->flush();

			return $declaration;
		});
	}

	private function resolveStoreCarrier(InventoryDocument $shipment, DeliveryCarrier $carrier): StoreDeliveryCarrier
	{
		$store = $shipment->getStore();

		$storeCarrier = $store !== null ? $this->storeCarrierManager->findEnabled($store, $carrier) : null;

		return $storeCarrier ?? throw ShippingDeclarationException::carrierNotEnabled();
	}

	private function assertShippable(InventoryDocument $shipment): void
	{
		if ($shipment->getType() !== InventoryDocumentType::SALE_SHIPMENT) {
			throw ShippingDeclarationException::unsupportedDocument();
		}

		if (!in_array($shipment->getStatus(), [InventoryDocumentStatus::DRAFT, InventoryDocumentStatus::POSTED], true)) {
			throw ShippingDeclarationException::unsupportedDocument();
		}

		if ($shipment->getLines()->isEmpty()) {
			throw ShippingDeclarationException::emptyDocument();
		}
	}

	/**
	 * Phase 1: lock the shipment, enforce the single-active-declaration invariant,
	 * and persist a PENDING declaration that reserves the slot. Returns null when an
	 * active declaration already exists (the caller throws outside the transaction).
	 */
	private function reserveDeclaration(InventoryDocument $shipment, DeliveryCarrier $carrier, DispatchLocation $location, ?User $actor): ?ShippingDeclaration
	{
		return $this->entityManager->wrapInTransaction(function () use ($shipment, $carrier, $location, $actor): ?ShippingDeclaration {
			$this->concurrencyGuard->lock($shipment);

			if ($this->declarationRepository->findActiveForInventoryDocument($shipment) !== null) {
				return null;
			}

			$declaration = (new ShippingDeclaration())
				->setStore($shipment->getStore())
				->setInventoryDocument($shipment)
				->setCarrier($carrier)
				->setDispatchLocation($location)
				->setStatus(ShippingDeclarationStatus::PENDING)
				->setCreatedBy($actor);

			$this->entityManager->persist($declaration);
			$this->entityManager->flush();

			return $declaration;
		});
	}

	/**
	 * Phase 3: lock the reserved declaration and persist the carrier result.
	 */
	private function finalizeDeclaration(ShippingDeclaration $declaration, DeliveryShipmentRequest $request, DeliveryDeclarationResult $result): ShippingDeclaration
	{
		return $this->entityManager->wrapInTransaction(function () use ($declaration, $request, $result): ShippingDeclaration {
			$this->concurrencyGuard->lock($declaration);

			$declaration
				->setSenderSnapshot($this->partyToArray($request->sender))
				->setRecipientSnapshot($this->partyToArray($request->recipient))
				->setRequestPayload($this->requestToArray($request))
				->setLastResponse($result->rawResponse)
				->setUpdatedAt(new DateTimeImmutable());

			if ($result->successful) {
				$declaration
					->setStatus(ShippingDeclarationStatus::CREATED)
					->setExternalNumber($result->externalNumber)
					->setExternalId($result->externalId)
					->setTrackingUrl($result->trackingUrl)
					->setCost($result->cost)
					->setCurrency($this->resolveCurrency($result->currencyCode))
					->setEstimatedDeliveryDate($result->estimatedDeliveryDate)
					->setErrorMessage(null);
			} else {
				$declaration
					->setStatus(ShippingDeclarationStatus::FAILED)
					->setErrorMessage($result->errorMessage);
			}

			$this->entityManager->flush();

			return $declaration;
		});
	}

	private function resolveCurrency(?string $code): ?Currency
	{
		return $code !== null && $code !== '' ? $this->entityManager->find(Currency::class, $code) : null;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function partyToArray(ShipmentParty $party): array
	{
		return [
			'name' => $party->name,
			'phone' => $party->phone,
			'email' => $party->email,
			'city' => $party->city,
			'address' => $party->address,
			'attributes' => $party->attributes,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function requestToArray(DeliveryShipmentRequest $request): array
	{
		return [
			'reference' => $request->reference,
			'declaredValue' => $request->declaredValue,
			'currencyCode' => $request->currencyCode,
			'parcels' => array_map(static fn ($parcel): array => [
				'description' => $parcel->description,
				'quantity' => $parcel->quantity,
				'declaredValue' => $parcel->declaredValue,
			], $request->parcels),
			'options' => $request->options,
		];
	}
}
