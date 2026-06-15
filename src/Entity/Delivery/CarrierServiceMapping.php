<?php

namespace App\Entity\Delivery;

use App\Enum\DeliveryAddressType;
use App\Repository\Delivery\CarrierServiceMappingRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Maps an internal delivery method ({@see DeliveryAddressType}) to a carrier service
 * code for a {@see CarrierAccount}, with an optional markup. The {@see carrierServiceCode}
 * is an opaque carrier value interpreted only by the driver — it never reaches the core.
 */
#[ORM\Entity(repositoryClass: CarrierServiceMappingRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_carrier_service_mapping_account_method', columns: ['account_id', 'internal_method'])]
class CarrierServiceMapping
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?CarrierAccount $account = null;

	#[ORM\Column(length: 32, enumType: DeliveryAddressType::class)]
	private DeliveryAddressType $internalMethod;

	/** Opaque carrier service code (e.g. Nova Poshta ServiceType "WarehouseWarehouse"). */
	#[ORM\Column(length: 64)]
	private ?string $carrierServiceCode = null;

	#[ORM\Column(type: Types::DECIMAL, precision: 7, scale: 4, nullable: true)]
	private ?string $markupPercent = null;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	#[ORM\Column]
	private DateTimeImmutable $updatedAt;

	public function __construct()
	{
		$this->internalMethod = DeliveryAddressType::WAREHOUSE;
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

	public function getInternalMethod(): DeliveryAddressType
	{
		return $this->internalMethod;
	}

	public function setInternalMethod(DeliveryAddressType $internalMethod): self
	{
		$this->internalMethod = $internalMethod;

		return $this;
	}

	public function getCarrierServiceCode(): ?string
	{
		return $this->carrierServiceCode;
	}

	public function setCarrierServiceCode(string $carrierServiceCode): self
	{
		$this->carrierServiceCode = $carrierServiceCode;

		return $this;
	}

	public function getMarkupPercent(): ?string
	{
		return $this->markupPercent;
	}

	public function setMarkupPercent(?string $markupPercent): self
	{
		$this->markupPercent = $markupPercent;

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
