<?php

namespace App\Entity\Delivery;

use App\Repository\Delivery\CarrierReferenceCityRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Cached carrier city reference (one row per carrier city). Populated by the background
 * reference sync so the address picker queries the local cache instead of the live API.
 */
#[ORM\Entity(repositoryClass: CarrierReferenceCityRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_carrier_reference_city_carrier_ref', columns: ['carrier_id', 'external_ref'])]
class CarrierReferenceCity
{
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
	private ?string $name = null;

	#[ORM\Column(length: 255, nullable: true)]
	private ?string $areaDescription = null;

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

	public function getName(): ?string
	{
		return $this->name;
	}

	public function setName(string $name): self
	{
		$this->name = $name;

		return $this;
	}

	public function getAreaDescription(): ?string
	{
		return $this->areaDescription;
	}

	public function setAreaDescription(?string $areaDescription): self
	{
		$this->areaDescription = $areaDescription;

		return $this;
	}
}
