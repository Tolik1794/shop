<?php

namespace App\Entity\Delivery;

use App\Repository\Delivery\CarrierReferenceWarehouseRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Cached carrier warehouse/postomat reference (one row per carrier point). Populated by
 * the background reference sync; {@see cityRef} links it to a {@see CarrierReferenceCity}.
 */
#[ORM\Entity(repositoryClass: CarrierReferenceWarehouseRepository::class)]
#[ORM\Index(name: 'idx_carrier_reference_warehouse_city', columns: ['carrier_id', 'city_ref'])]
#[ORM\UniqueConstraint(name: 'uniq_carrier_reference_warehouse_carrier_ref', columns: ['carrier_id', 'external_ref'])]
class CarrierReferenceWarehouse
{
	public const string TYPE_BRANCH = 'branch';
	public const string TYPE_POSTOMAT = 'postomat';

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?DeliveryCarrier $carrier = null;

	#[ORM\Column(length: 255)]
	private ?string $externalRef = null;

	#[ORM\Column(length: 255)]
	private ?string $cityRef = null;

	#[ORM\Column(length: 255)]
	private ?string $name = null;

	#[ORM\Column(length: 32)]
	private string $type = self::TYPE_BRANCH;

	#[ORM\Column(length: 32, nullable: true)]
	private ?string $number = null;

	#[ORM\Column(length: 512, nullable: true)]
	private ?string $address = null;

	#[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 3, nullable: true)]
	private ?string $maxWeightKg = null;

	#[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 3, nullable: true)]
	private ?string $maxVolumeLiters = null;

	public function getId(): ?int
	{
		return $this->id;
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

	public function getExternalRef(): ?string
	{
		return $this->externalRef;
	}

	public function setExternalRef(string $externalRef): self
	{
		$this->externalRef = $externalRef;

		return $this;
	}

	public function getCityRef(): ?string
	{
		return $this->cityRef;
	}

	public function setCityRef(string $cityRef): self
	{
		$this->cityRef = $cityRef;

		return $this;
	}

	public function getName(): ?string
	{
		return $this->name;
	}

	public function setName(string $name): self
	{
		$this->name = $name;

		return $this;
	}

	public function getType(): string
	{
		return $this->type;
	}

	public function setType(string $type): self
	{
		$this->type = $type;

		return $this;
	}

	public function getNumber(): ?string
	{
		return $this->number;
	}

	public function setNumber(?string $number): self
	{
		$this->number = $number;

		return $this;
	}

	public function getAddress(): ?string
	{
		return $this->address;
	}

	public function setAddress(?string $address): self
	{
		$this->address = $address;

		return $this;
	}

	public function getMaxWeightKg(): ?string
	{
		return $this->maxWeightKg;
	}

	public function setMaxWeightKg(?string $maxWeightKg): self
	{
		$this->maxWeightKg = $maxWeightKg;

		return $this;
	}

	public function getMaxVolumeLiters(): ?string
	{
		return $this->maxVolumeLiters;
	}

	public function setMaxVolumeLiters(?string $maxVolumeLiters): self
	{
		$this->maxVolumeLiters = $maxVolumeLiters;

		return $this;
	}
}
