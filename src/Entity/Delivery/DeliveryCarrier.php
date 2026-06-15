<?php

namespace App\Entity\Delivery;

use App\Repository\Delivery\DeliveryCarrierRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * Global carrier catalog entry. The {@see code} maps to a registered
 * delivery provider (e.g. "nova_poshta"); credentials and settings live on
 * {@see CarrierAccount} (per carrier + legal entity).
 */
#[ORM\Entity(repositoryClass: DeliveryCarrierRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_delivery_carrier_code', columns: ['code'])]
class DeliveryCarrier
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	/** Provider code, e.g. "nova_poshta". Stable identifier linking to the adapter. */
	#[ORM\Column(length: 64)]
	private ?string $code = null;

	#[ORM\Column(length: 255)]
	private ?string $name = null;

	/** Globally available for selection by stores. */
	#[ORM\Column]
	private bool $active = true;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	#[ORM\Column]
	private DateTimeImmutable $updatedAt;

	public function __construct()
	{
		$this->createdAt = new DateTimeImmutable();
		$this->updatedAt = new DateTimeImmutable();
	}

	public function __toString(): string
	{
		return (string) $this->name;
	}

	public function getId(): ?int
	{
		return $this->id;
	}

	public function getCode(): ?string
	{
		return $this->code;
	}

	public function setCode(string $code): self
	{
		$this->code = $code;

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

	public function isActive(): bool
	{
		return $this->active;
	}

	public function setActive(bool $active): self
	{
		$this->active = $active;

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
}
