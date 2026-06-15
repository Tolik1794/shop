<?php

namespace App\Entity\Delivery;

use App\Entity\Currency;
use App\Entity\InventoryDocument;
use App\Entity\Store;
use App\Entity\User\User;
use App\Enum\ShippingDeclarationStatus;
use App\Repository\Delivery\ShippingDeclarationRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A waybill / declaration (ТТН) generated for a sale shipment inventory document
 * through a carrier provider. Mutable business document with external state:
 * versioned for optimistic locking and protected by row locks on status changes.
 */
#[ORM\Entity(repositoryClass: ShippingDeclarationRepository::class)]
#[ORM\Index(name: 'idx_shipping_declaration_store_status', columns: ['store_id', 'status'])]
#[ORM\Index(name: 'idx_shipping_declaration_external_number', columns: ['external_number'])]
class ShippingDeclaration
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\Version]
	#[ORM\Column(type: Types::INTEGER)]
	private int $version = 1;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?Store $store = null;

	#[ORM\ManyToOne(inversedBy: 'shippingDeclarations')]
	#[ORM\JoinColumn(nullable: false)]
	private ?InventoryDocument $inventoryDocument = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?DeliveryCarrier $carrier = null;

	#[ORM\ManyToOne]
	private ?DispatchLocation $dispatchLocation = null;

	/** Carrier sending point used for new declarations; nullable on historical rows. */
	#[ORM\ManyToOne]
	private ?CarrierSendingPoint $sendingPoint = null;

	#[ORM\Column(length: 32, enumType: ShippingDeclarationStatus::class)]
	private ShippingDeclarationStatus $status;

	/** Carrier waybill number (ТТН) shown to the user and used for tracking. */
	#[ORM\Column(length: 255, nullable: true)]
	private ?string $externalNumber = null;

	/** Carrier-internal document reference used for status/cancel calls. */
	#[ORM\Column(length: 255, nullable: true)]
	private ?string $externalId = null;

	#[ORM\Column(length: 1024, nullable: true)]
	private ?string $trackingUrl = null;

	/** Carrier scan sheet / register (реєстр) number this waybill was grouped into. */
	#[ORM\Column(length: 255, nullable: true)]
	private ?string $scanSheetNumber = null;

	/** Carrier-internal reference of the scan sheet. */
	#[ORM\Column(length: 255, nullable: true)]
	private ?string $scanSheetRef = null;

	#[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 4, nullable: true)]
	private ?string $cost = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(name: 'currency_code', referencedColumnName: 'code', nullable: true)]
	private ?Currency $currency = null;

	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $estimatedDeliveryDate = null;

	/**
	 * Historical snapshot of the recipient data sent to the carrier.
	 *
	 * @var array<string, mixed>|null
	 */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $recipientSnapshot = null;

	/** @var array<string, mixed>|null */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $senderSnapshot = null;

	/**
	 * Request payload sent to the carrier (without sensitive credentials), for audit.
	 *
	 * @var array<string, mixed>|null
	 */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $requestPayload = null;

	/**
	 * Last raw carrier response, for audit/debugging.
	 *
	 * @var array<string, mixed>|null
	 */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $lastResponse = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private ?string $errorMessage = null;

	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $lastStatusCheckedAt = null;

	#[ORM\ManyToOne]
	private ?User $createdBy = null;

	#[ORM\ManyToOne]
	private ?User $canceledBy = null;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	#[ORM\Column]
	private DateTimeImmutable $updatedAt;

	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $canceledAt = null;

	public function __construct()
	{
		$this->status = ShippingDeclarationStatus::PENDING;
		$this->createdAt = new DateTimeImmutable();
		$this->updatedAt = new DateTimeImmutable();
	}

	public function getId(): ?int
	{
		return $this->id;
	}

	public function getVersion(): int
	{
		return $this->version;
	}

	public function getStore(): ?Store
	{
		return $this->store;
	}

	public function setStore(?Store $store): self
	{
		$this->store = $store;

		return $this;
	}

	public function getInventoryDocument(): ?InventoryDocument
	{
		return $this->inventoryDocument;
	}

	public function setInventoryDocument(?InventoryDocument $inventoryDocument): self
	{
		$this->inventoryDocument = $inventoryDocument;

		return $this;
	}

	public function getCarrier(): ?DeliveryCarrier
	{
		return $this->carrier;
	}

	public function setCarrier(?DeliveryCarrier $carrier): self
	{
		$this->carrier = $carrier;

		return $this;
	}

	public function getDispatchLocation(): ?DispatchLocation
	{
		return $this->dispatchLocation;
	}

	public function setDispatchLocation(?DispatchLocation $dispatchLocation): self
	{
		$this->dispatchLocation = $dispatchLocation;

		return $this;
	}

	public function getSendingPoint(): ?CarrierSendingPoint
	{
		return $this->sendingPoint;
	}

	public function setSendingPoint(?CarrierSendingPoint $sendingPoint): self
	{
		$this->sendingPoint = $sendingPoint;

		return $this;
	}

	public function getStatus(): ShippingDeclarationStatus
	{
		return $this->status;
	}

	public function setStatus(ShippingDeclarationStatus $status): self
	{
		$this->status = $status;

		return $this;
	}

	public function getExternalNumber(): ?string
	{
		return $this->externalNumber;
	}

	public function setExternalNumber(?string $externalNumber): self
	{
		$this->externalNumber = $externalNumber;

		return $this;
	}

	public function getExternalId(): ?string
	{
		return $this->externalId;
	}

	public function setExternalId(?string $externalId): self
	{
		$this->externalId = $externalId;

		return $this;
	}

	public function getTrackingUrl(): ?string
	{
		return $this->trackingUrl;
	}

	public function setTrackingUrl(?string $trackingUrl): self
	{
		$this->trackingUrl = $trackingUrl;

		return $this;
	}

	public function getScanSheetNumber(): ?string
	{
		return $this->scanSheetNumber;
	}

	public function setScanSheetNumber(?string $scanSheetNumber): self
	{
		$this->scanSheetNumber = $scanSheetNumber;

		return $this;
	}

	public function getScanSheetRef(): ?string
	{
		return $this->scanSheetRef;
	}

	public function setScanSheetRef(?string $scanSheetRef): self
	{
		$this->scanSheetRef = $scanSheetRef;

		return $this;
	}

	public function getCost(): ?string
	{
		return $this->cost;
	}

	public function setCost(?string $cost): self
	{
		$this->cost = $cost;

		return $this;
	}

	public function getCurrency(): ?Currency
	{
		return $this->currency;
	}

	public function setCurrency(?Currency $currency): self
	{
		$this->currency = $currency;

		return $this;
	}

	public function getEstimatedDeliveryDate(): ?DateTimeImmutable
	{
		return $this->estimatedDeliveryDate;
	}

	public function setEstimatedDeliveryDate(?DateTimeImmutable $estimatedDeliveryDate): self
	{
		$this->estimatedDeliveryDate = $estimatedDeliveryDate;

		return $this;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getRecipientSnapshot(): ?array
	{
		return $this->recipientSnapshot;
	}

	/**
	 * @param array<string, mixed>|null $recipientSnapshot
	 */
	public function setRecipientSnapshot(?array $recipientSnapshot): self
	{
		$this->recipientSnapshot = $recipientSnapshot;

		return $this;
	}

	/** @return array<string, mixed>|null */
	public function getSenderSnapshot(): ?array
	{
		return $this->senderSnapshot;
	}

	/** @param array<string, mixed>|null $senderSnapshot */
	public function setSenderSnapshot(?array $senderSnapshot): self
	{
		$this->senderSnapshot = $senderSnapshot;

		return $this;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getRequestPayload(): ?array
	{
		return $this->requestPayload;
	}

	/**
	 * @param array<string, mixed>|null $requestPayload
	 */
	public function setRequestPayload(?array $requestPayload): self
	{
		$this->requestPayload = $requestPayload;

		return $this;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getLastResponse(): ?array
	{
		return $this->lastResponse;
	}

	/**
	 * @param array<string, mixed>|null $lastResponse
	 */
	public function setLastResponse(?array $lastResponse): self
	{
		$this->lastResponse = $lastResponse;

		return $this;
	}

	public function getErrorMessage(): ?string
	{
		return $this->errorMessage;
	}

	public function setErrorMessage(?string $errorMessage): self
	{
		$this->errorMessage = $errorMessage;

		return $this;
	}

	public function getLastStatusCheckedAt(): ?DateTimeImmutable
	{
		return $this->lastStatusCheckedAt;
	}

	public function setLastStatusCheckedAt(?DateTimeImmutable $lastStatusCheckedAt): self
	{
		$this->lastStatusCheckedAt = $lastStatusCheckedAt;

		return $this;
	}

	public function getCreatedBy(): ?User
	{
		return $this->createdBy;
	}

	public function setCreatedBy(?User $createdBy): self
	{
		$this->createdBy = $createdBy;

		return $this;
	}

	public function getCanceledBy(): ?User
	{
		return $this->canceledBy;
	}

	public function setCanceledBy(?User $canceledBy): self
	{
		$this->canceledBy = $canceledBy;

		return $this;
	}

	public function getCreatedAt(): DateTimeImmutable
	{
		return $this->createdAt;
	}

	public function setCreatedAt(DateTimeImmutable $createdAt): self
	{
		$this->createdAt = $createdAt;

		return $this;
	}

	public function getUpdatedAt(): DateTimeImmutable
	{
		return $this->updatedAt;
	}

	public function setUpdatedAt(DateTimeImmutable $updatedAt): self
	{
		$this->updatedAt = $updatedAt;

		return $this;
	}

	public function getCanceledAt(): ?DateTimeImmutable
	{
		return $this->canceledAt;
	}

	public function setCanceledAt(?DateTimeImmutable $canceledAt): self
	{
		$this->canceledAt = $canceledAt;

		return $this;
	}
}
