<?php

namespace App\Entity\Delivery;

use App\Repository\Delivery\CarrierReferenceSyncRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * Bookkeeping for a carrier reference-data sync run (cities or warehouses): when it last
 * ran, its outcome and how many rows it produced. Drives the "References" settings tab.
 */
#[ORM\Entity(repositoryClass: CarrierReferenceSyncRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_carrier_reference_sync_carrier_kind', columns: ['carrier_id', 'kind'])]
class CarrierReferenceSync
{
	public const string KIND_CITIES = 'cities';
	public const string KIND_WAREHOUSES = 'warehouses';

	public const string STATUS_OK = 'ok';
	public const string STATUS_FAILED = 'failed';
	public const string STATUS_RUNNING = 'running';

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?DeliveryCarrier $carrier = null;

	#[ORM\Column(length: 32)]
	private ?string $kind = null;

	#[ORM\Column(length: 16)]
	private string $status = self::STATUS_OK;

	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $lastSyncedAt = null;

	#[ORM\Column]
	private int $count = 0;

	#[ORM\Column(length: 1024, nullable: true)]
	private ?string $message = null;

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

	public function getKind(): ?string
	{
		return $this->kind;
	}

	public function setKind(string $kind): self
	{
		$this->kind = $kind;

		return $this;
	}

	public function getStatus(): string
	{
		return $this->status;
	}

	public function setStatus(string $status): self
	{
		$this->status = $status;

		return $this;
	}

	public function getLastSyncedAt(): ?DateTimeImmutable
	{
		return $this->lastSyncedAt;
	}

	public function setLastSyncedAt(?DateTimeImmutable $lastSyncedAt): self
	{
		$this->lastSyncedAt = $lastSyncedAt;

		return $this;
	}

	public function getCount(): int
	{
		return $this->count;
	}

	public function setCount(int $count): self
	{
		$this->count = $count;

		return $this;
	}

	public function getMessage(): ?string
	{
		return $this->message;
	}

	public function setMessage(?string $message): self
	{
		$this->message = $message;

		return $this;
	}
}
