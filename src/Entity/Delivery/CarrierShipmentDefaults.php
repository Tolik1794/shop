<?php

namespace App\Entity\Delivery;

use App\Repository\Delivery\CarrierShipmentDefaultsRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Default shipment parameters for a carrier, scoped to exactly one of: a
 * {@see CarrierAccount} (base defaults), a {@see CarrierSendingPoint} (per-point
 * overrides) or a {@see CarrierStoreLink} (per-store overrides). Resolution merges them
 * account -> sending point -> store link.
 *
 * Carrier-specific option vocabularies (e.g. Nova Poshta ServiceType values) are stored
 * as opaque strings here and only interpreted by the driver — they never reach the core.
 * The unique constraints (one row per scope target; NULLs allowed) enforce single scoping.
 */
#[ORM\Entity(repositoryClass: CarrierShipmentDefaultsRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_carrier_defaults_account', columns: ['account_id'])]
#[ORM\UniqueConstraint(name: 'uniq_carrier_defaults_sending_point', columns: ['sending_point_id'])]
#[ORM\UniqueConstraint(name: 'uniq_carrier_defaults_store_link', columns: ['store_link_id'])]
class CarrierShipmentDefaults
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\ManyToOne]
	private ?CarrierAccount $account = null;

	#[ORM\ManyToOne]
	private ?CarrierSendingPoint $sendingPoint = null;

	#[ORM\ManyToOne]
	private ?CarrierStoreLink $storeLink = null;

	#[ORM\Column(length: 64, nullable: true)]
	private ?string $serviceType = null;

	#[ORM\Column(length: 64, nullable: true)]
	private ?string $payerType = null;

	#[ORM\Column(length: 64, nullable: true)]
	private ?string $paymentMethod = null;

	#[ORM\Column(length: 64, nullable: true)]
	private ?string $cargoType = null;

	#[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 3, nullable: true)]
	private ?string $weight = null;

	/**
	 * Optional dimensions preset (e.g. width/height/length in cm).
	 *
	 * @var array<string, mixed>|null
	 */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $dimensions = null;

	#[ORM\Column(nullable: true)]
	private ?int $seats = null;

	#[ORM\Column(length: 255, nullable: true)]
	private ?string $description = null;

	/**
	 * Backward delivery / cash-on-delivery preset (money transfer, document return).
	 *
	 * @var array<string, mixed>|null
	 */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $backwardDelivery = null;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	#[ORM\Column]
	private DateTimeImmutable $updatedAt;

	public function __construct()
	{
		$this->createdAt = new DateTimeImmutable();
		$this->updatedAt = new DateTimeImmutable();
	}

	public function getId(): ?int
	{
		return $this->id;
	}

	public function getAccount(): ?CarrierAccount
	{
		return $this->account;
	}

	public function setAccount(?CarrierAccount $account): self
	{
		$this->account = $account;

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

	public function getStoreLink(): ?CarrierStoreLink
	{
		return $this->storeLink;
	}

	public function setStoreLink(?CarrierStoreLink $storeLink): self
	{
		$this->storeLink = $storeLink;

		return $this;
	}

	public function getServiceType(): ?string
	{
		return $this->serviceType;
	}

	public function setServiceType(?string $serviceType): self
	{
		$this->serviceType = $serviceType;

		return $this;
	}

	public function getPayerType(): ?string
	{
		return $this->payerType;
	}

	public function setPayerType(?string $payerType): self
	{
		$this->payerType = $payerType;

		return $this;
	}

	public function getPaymentMethod(): ?string
	{
		return $this->paymentMethod;
	}

	public function setPaymentMethod(?string $paymentMethod): self
	{
		$this->paymentMethod = $paymentMethod;

		return $this;
	}

	public function getCargoType(): ?string
	{
		return $this->cargoType;
	}

	public function setCargoType(?string $cargoType): self
	{
		$this->cargoType = $cargoType;

		return $this;
	}

	public function getWeight(): ?string
	{
		return $this->weight;
	}

	public function setWeight(?string $weight): self
	{
		$this->weight = $weight;

		return $this;
	}

	/** @return array<string, mixed>|null */
	public function getDimensions(): ?array
	{
		return $this->dimensions;
	}

	/** @param array<string, mixed>|null $dimensions */
	public function setDimensions(?array $dimensions): self
	{
		$this->dimensions = $dimensions;

		return $this;
	}

	public function getSeats(): ?int
	{
		return $this->seats;
	}

	public function setSeats(?int $seats): self
	{
		$this->seats = $seats;

		return $this;
	}

	public function getDescription(): ?string
	{
		return $this->description;
	}

	public function setDescription(?string $description): self
	{
		$this->description = $description;

		return $this;
	}

	/** @return array<string, mixed>|null */
	public function getBackwardDelivery(): ?array
	{
		return $this->backwardDelivery;
	}

	/** @param array<string, mixed>|null $backwardDelivery */
	public function setBackwardDelivery(?array $backwardDelivery): self
	{
		$this->backwardDelivery = $backwardDelivery;

		return $this;
	}

	public function getCreatedAt(): DateTimeImmutable
	{
		return $this->createdAt;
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

	/**
	 * Non-null option values keyed by request option name, for merging into the
	 * carrier-neutral shipment options (account -> sending point -> store link).
	 *
	 * @return array<string, mixed>
	 */
	public function toOptions(): array
	{
		$options = [
			'serviceType' => $this->serviceType,
			'payerType' => $this->payerType,
			'paymentMethod' => $this->paymentMethod,
			'cargoType' => $this->cargoType,
			'defaultWeight' => $this->weight,
			'defaultSeats' => $this->seats,
			'defaultDescription' => $this->description,
			'dimensions' => $this->dimensions,
			'backwardDelivery' => $this->backwardDelivery,
		];

		return array_filter($options, static fn ($value): bool => $value !== null && $value !== '');
	}
}
