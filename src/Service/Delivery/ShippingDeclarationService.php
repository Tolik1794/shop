<?php

namespace App\Service\Delivery;

use App\Entity\Currency;
use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierSendingPoint;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Delivery\ShippingDeclaration;
use App\Entity\InventoryDocument;
use App\Entity\Warehouse;
use App\Entity\User\User;
use App\Enum\InventoryDocumentStatus;
use App\Enum\InventoryDocumentType;
use App\Enum\ShippingDeclarationStatus;
use App\Repository\Delivery\ShippingDeclarationRepository;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\Delivery\Dto\BulkDeclarationResult;
use App\Service\Delivery\Dto\DeliveryDeclarationResult;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\PriceResult;
use App\Service\Delivery\Dto\ScanSheetResult;
use App\Service\Delivery\Dto\ShipmentParty;
use App\Service\Delivery\Exception\DeclarationAlreadyExistsException;
use App\Service\Delivery\Exception\ShippingDeclarationException;
use App\Service\Delivery\Provider\DeliveryPricingProviderInterface;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Service\Delivery\Provider\DeliveryScanSheetProviderInterface;
use App\Service\ExternalApi\ExternalApiRequestContext;
use App\Service\Observability\SentryBreadcrumbRecorder;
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
		private readonly CarrierAccountManager $carrierAccountManager,
		private readonly SendingPointResolver $sendingPointResolver,
		private readonly DispatchAccessChecker $dispatchAccessChecker,
		private readonly DeliveryShipmentRequestFactory $requestFactory,
		private readonly DeliveryProviderRegistry $providerRegistry,
		private readonly SentryBreadcrumbRecorder $breadcrumbRecorder,
	)
	{
	}

	public function generate(InventoryDocument $shipment, DeliveryCarrier $carrier, ?User $actor = null): ShippingDeclaration
	{
		// Resolves (and validates the existence of) the provider before any writes.
		$provider = $this->providerRegistry->get($carrier->getCode() ?? '');

		$account = $this->resolveAccount($shipment, $carrier);
		$this->assertShippable($shipment);
		$context = $this->sendingPointResolver->resolve($shipment, $account);
		$this->assertCanOperate($actor, $context->warehouse);

		// Throw outside the transaction: an exception inside wrapInTransaction closes
		// the EntityManager, which would abort the rest of a bulk run.
		$declaration = $this->reserveDeclaration($shipment, $carrier, $context->sendingPoint, $actor)
			?? throw new DeclarationAlreadyExistsException();

		$request = $this->requestFactory->build($shipment, $context->settings);
		$credentials = $this->carrierAccountManager->decryptCredentials($account);

		try {
			$result = $provider->createDeclaration($request, $credentials, $this->contextForShipment($shipment, $declaration));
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

	/**
	 * Groups the created waybills of the given shipment documents into a carrier scan sheet
	 * (register) and records its number on each declaration. Only CREATED declarations of
	 * the carrier that are not yet in a register are included; the carrier API call runs
	 * outside the transaction, the result is persisted under row locks.
	 *
	 * @param iterable<InventoryDocument> $documents
	 */
	public function createScanSheet(iterable $documents, DeliveryCarrier $carrier, ?User $actor = null): ScanSheetResult
	{
		$provider = $this->providerRegistry->getOrNull($carrier->getCode() ?? '');
		if (!$provider instanceof DeliveryScanSheetProviderInterface) {
			return ScanSheetResult::failure('This carrier does not support scan sheets.');
		}

		$store = null;
		$declarations = [];
		$refs = [];

		foreach ($documents as $document) {
			$store ??= $document->getStore();
			$declaration = $document->getActiveShippingDeclaration();

			if ($declaration === null
				|| $declaration->getStatus() !== ShippingDeclarationStatus::CREATED
				|| $declaration->getCarrier()?->getId() !== $carrier->getId()
				|| $declaration->getExternalId() === null
				|| $declaration->getScanSheetNumber() !== null
			) {
				continue;
			}

			$declarations[$declaration->getId() ?? spl_object_id($declaration)] = $declaration;
			$refs[] = $declaration->getExternalId();
		}

		if ($refs === [] || $store === null) {
			return ScanSheetResult::failure('No eligible created declarations to register.');
		}

		$this->assertCanOperate($actor, $this->firstWarehouse($declarations));

		$account = $this->carrierAccountManager->resolveForStore($store, $carrier)
			?? throw ShippingDeclarationException::carrierNotEnabled();
		$credentials = $this->carrierAccountManager->decryptCredentials($account);
		$firstDeclaration = array_values($declarations)[0] ?? null;

		try {
			$result = $provider->createScanSheet($refs, $credentials, new ExternalApiRequestContext(
				store: $store,
				relatedEntityType: 'shipping_declaration',
				relatedEntityId: $firstDeclaration?->getId(),
				relatedEntityLabel: 'Scan sheet',
				metadata: [
					'carrier_id' => $carrier->getId(),
					'declaration_count' => count($declarations),
					'external_refs' => $refs,
				],
			));
		} catch (Throwable $exception) {
			return ScanSheetResult::failure($exception->getMessage());
		}

		if ($result->successful) {
			$this->recordScanSheet($declarations, $result);
		}

		return $result;
	}

	/**
	 * Estimates delivery price (and date, when the carrier returns it) for a shipment
	 * document without creating a waybill. Read-only: no transaction, no persistence.
	 * Returns a failure result when the carrier cannot quote or the document is not yet
	 * configured for shipping, so the caller can surface a message instead of an error.
	 */
	public function estimatePrice(InventoryDocument $shipment, DeliveryCarrier $carrier): PriceResult
	{
		$provider = $this->providerRegistry->getOrNull($carrier->getCode() ?? '');
		if (!$provider instanceof DeliveryPricingProviderInterface) {
			return PriceResult::failure('This carrier does not provide price estimates.');
		}

		$store = $shipment->getStore();
		$account = $store !== null ? $this->carrierAccountManager->resolveForStore($store, $carrier) : null;
		if ($account === null) {
			return PriceResult::failure(ShippingDeclarationException::carrierNotEnabled()->getMessage());
		}

		try {
			$this->assertShippable($shipment);
			$context = $this->sendingPointResolver->resolve($shipment, $account);
		} catch (ShippingDeclarationException $exception) {
			return PriceResult::failure($exception->getMessage());
		}

		$request = $this->requestFactory->build($shipment, $context->settings);
		$credentials = $this->carrierAccountManager->decryptCredentials($account);

		try {
			$apiContext = $this->contextForShipment($shipment, null, 'Delivery price estimate');
			$price = $provider->getPrice($request, $credentials, $apiContext);

			if ($price->successful && $price->estimatedDeliveryDate === null) {
				$date = $provider->getDeliveryDate($request, $credentials, $apiContext);
				if ($date !== null) {
					return PriceResult::success(
						cost: $price->cost ?? '0',
						currencyCode: $price->currencyCode,
						estimatedDeliveryDate: $date,
						rawResponse: $price->rawResponse,
					);
				}
			}

			return $price;
		} catch (Throwable $exception) {
			return PriceResult::failure($exception->getMessage());
		}
	}

	public function cancel(ShippingDeclaration $declaration, ?User $actor = null): ShippingDeclaration
	{
		if (!$declaration->getStatus()->isCancelable()) {
			throw new ShippingDeclarationException('This declaration can no longer be canceled.');
		}

		$this->assertCanOperate($actor, $declaration->getSendingPoint()?->getWarehouse());

		$carrier = $declaration->getCarrier();
		$store = $declaration->getStore();
		$provider = $carrier !== null ? $this->providerRegistry->getOrNull($carrier->getCode() ?? '') : null;
		$account = $carrier !== null && $store !== null
			? $this->carrierAccountManager->resolveForStore($store, $carrier)
			: null;

		// Best-effort carrier-side cancel; only attempted when we can authenticate.
		if ($provider !== null && $account !== null && $declaration->getExternalId() !== null) {
			$credentials = $this->carrierAccountManager->decryptCredentials($account);
			$result = $provider->cancelDeclaration($declaration->getExternalId(), $credentials, $this->contextForDeclaration($declaration));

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

			$this->breadcrumbRecorder->record('delivery', 'Shipping declaration canceled', [
				'declarationId' => $declaration->getId(),
				'carrier' => $declaration->getCarrier()?->getCode(),
			]);

			return $declaration;
		});
	}

	/**
	 * @param array<int, ShippingDeclaration> $declarations
	 */
	private function recordScanSheet(array $declarations, ScanSheetResult $result): void
	{
		$this->entityManager->wrapInTransaction(function () use ($declarations, $result): void {
			ksort($declarations); // deterministic lock order
			foreach ($declarations as $declaration) {
				$this->concurrencyGuard->lock($declaration);
				$declaration
					->setScanSheetNumber($result->externalNumber)
					->setScanSheetRef($result->externalRef)
					->setUpdatedAt(new DateTimeImmutable());
			}

			$this->entityManager->flush();
		});
	}

	/**
	 * @param array<int, ShippingDeclaration> $declarations
	 */
	private function firstWarehouse(array $declarations): ?Warehouse
	{
		foreach ($declarations as $declaration) {
			$warehouse = $declaration->getSendingPoint()?->getWarehouse();
			if ($warehouse !== null) {
				return $warehouse;
			}
		}

		return null;
	}

	private function contextForShipment(InventoryDocument $shipment, ?ShippingDeclaration $declaration = null, ?string $label = null): ExternalApiRequestContext
	{
		$order = $shipment->getOrder();

		return new ExternalApiRequestContext(
			store: $shipment->getStore(),
			relatedEntityType: $declaration !== null ? 'shipping_declaration' : 'inventory_document',
			relatedEntityId: $declaration?->getId() ?? $shipment->getId(),
			relatedEntityLabel: $label ?? $this->declarationLabel($declaration) ?? ('Shipment ' . ($shipment->getNumber() ?? ('#' . $shipment->getId()))),
			metadata: [
				'inventory_document_id' => $shipment->getId(),
				'inventory_document_number' => $shipment->getNumber(),
				'order_id' => $order?->getId(),
				'order_number' => $order?->getNumber(),
			],
		);
	}

	private function contextForDeclaration(ShippingDeclaration $declaration): ExternalApiRequestContext
	{
		$shipment = $declaration->getInventoryDocument();
		$order = $shipment?->getOrder();

		return new ExternalApiRequestContext(
			store: $declaration->getStore(),
			relatedEntityType: 'shipping_declaration',
			relatedEntityId: $declaration->getId(),
			relatedEntityLabel: $this->declarationLabel($declaration),
			metadata: [
				'inventory_document_id' => $shipment?->getId(),
				'inventory_document_number' => $shipment?->getNumber(),
				'order_id' => $order?->getId(),
				'order_number' => $order?->getNumber(),
			],
		);
	}

	private function declarationLabel(?ShippingDeclaration $declaration): ?string
	{
		if ($declaration === null) {
			return null;
		}

		return $declaration->getExternalNumber() !== null
			? 'TTN ' . $declaration->getExternalNumber()
			: 'Declaration #' . $declaration->getId();
	}

	private function resolveAccount(InventoryDocument $shipment, DeliveryCarrier $carrier): CarrierAccount
	{
		$store = $shipment->getStore();

		$account = $store !== null ? $this->carrierAccountManager->resolveForStore($store, $carrier) : null;

		return $account ?? throw ShippingDeclarationException::carrierNotEnabled();
	}

	/**
	 * Operator access is governed by the sending warehouse's responsibles. Historical
	 * declarations with no resolvable warehouse require the operate-all permission.
	 */
	private function assertCanOperate(?User $actor, ?Warehouse $warehouse): void
	{
		if ($warehouse !== null) {
			$this->dispatchAccessChecker->assertCanOperate($actor, $warehouse);
		} else {
			$this->dispatchAccessChecker->assertCanOperateLegacy($actor);
		}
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
	private function reserveDeclaration(InventoryDocument $shipment, DeliveryCarrier $carrier, CarrierSendingPoint $sendingPoint, ?User $actor): ?ShippingDeclaration
	{
		return $this->entityManager->wrapInTransaction(function () use ($shipment, $carrier, $sendingPoint, $actor): ?ShippingDeclaration {
			$this->concurrencyGuard->lock($shipment);

			if ($this->declarationRepository->findActiveForInventoryDocument($shipment) !== null) {
				return null;
			}

			$declaration = (new ShippingDeclaration())
				->setStore($shipment->getStore())
				->setInventoryDocument($shipment)
				->setCarrier($carrier)
				->setSendingPoint($sendingPoint)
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

			$this->breadcrumbRecorder->record(
				'delivery',
				$result->successful ? 'Shipping declaration created' : 'Shipping declaration failed',
				[
					'declarationId' => $declaration->getId(),
					'carrier' => $declaration->getCarrier()?->getCode(),
					'status' => $declaration->getStatus()->value,
				],
				$result->successful ? 'info' : 'error',
			);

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
