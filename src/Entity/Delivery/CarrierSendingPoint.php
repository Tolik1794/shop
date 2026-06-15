<?php

namespace App\Entity\Delivery;

use App\Entity\Warehouse;
use App\Enum\ActiveStatusEnum;
use App\Enum\CarrierSendingPointType;
use App\Repository\Delivery\CarrierSendingPointRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * A carrier sending point: a physical {@see Warehouse} mapped to a carrier
 * {@see CarrierAccount}, carrying the carrier-side references needed to ship from there.
 *
 * The physical address and store binding come from the warehouse (reuse, never
 * duplicated); the integration only adds {@see externalCityRef} and
 * {@see externalAddressRef} (a branch ref or a registered pickup-address ref, depending
 * on {@see type}) plus the {@see defaultContact} whose phone is printed on the waybill.
 */
#[ORM\Entity(repositoryClass: CarrierSendingPointRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_carrier_sending_point_account_warehouse', columns: ['account_id', 'warehouse_id'])]
class CarrierSendingPoint
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?CarrierAccount $account = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?Warehouse $warehouse = null;

	#[ORM\Column(length: 32, enumType: CarrierSendingPointType::class)]
	private CarrierSendingPointType $type;

	/** Carrier-side city reference of the sending point. */
	#[ORM\Column(length: 255, nullable: true)]
	private ?string $externalCityRef = null;

	/** Carrier-side warehouse ref (branch) or registered pickup-address ref. */
	#[ORM\Column(length: 255, nullable: true)]
	private ?string $externalAddressRef = null;

	#[ORM\ManyToOne]
	private ?CarrierContact $defaultContact = null;

	#[ORM\Column]
	private bool $enabled = true;

	#[ORM\Column(length: 255, enumType: ActiveStatusEnum::class)]
	private ActiveStatusEnum $status;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	#[ORM\Column]
	private DateTimeImmutable $updatedAt;

	public function __construct()
	{
		$this->type = CarrierSendingPointType::CARRIER_BRANCH;
		$this->status = ActiveStatusEnum::ACTIVE;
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

	public function getWarehouse(): ?Warehouse
	{
		return $this->warehouse;
	}

	public function setWarehouse(?Warehouse $warehouse): self
	{
		$this->warehouse = $warehouse;

		return $this;
	}

	public function getType(): CarrierSendingPointType
	{
		return $this->type;
	}

	public function setType(CarrierSendingPointType $type): self
	{
		$this->type = $type;

		return $this;
	}

	public function getExternalCityRef(): ?string
	{
		return $this->externalCityRef;
	}

	public function setExternalCityRef(?string $externalCityRef): self
	{
		$this->externalCityRef = $externalCityRef;

		return $this;
	}

	public function getExternalAddressRef(): ?string
	{
		return $this->externalAddressRef;
	}

	public function setExternalAddressRef(?string $externalAddressRef): self
	{
		$this->externalAddressRef = $externalAddressRef;

		return $this;
	}

	public function getDefaultContact(): ?CarrierContact
	{
		return $this->defaultContact;
	}

	public function setDefaultContact(?CarrierContact $defaultContact): self
	{
		$this->defaultContact = $defaultContact;

		return $this;
	}

	public function isEnabled(): bool
	{
		return $this->enabled;
	}

	public function setEnabled(bool $enabled): self
	{
		$this->enabled = $enabled;

		return $this;
	}

	public function getStatus(): ActiveStatusEnum
	{
		return $this->status;
	}

	public function setStatus(ActiveStatusEnum $status): self
	{
		$this->status = $status;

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
}
