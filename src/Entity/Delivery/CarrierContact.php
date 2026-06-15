<?php

namespace App\Entity\Delivery;

use App\Entity\User\User;
use App\Enum\ActiveStatusEnum;
use App\Repository\Delivery\CarrierContactRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * A sender contact person registered with the carrier for a {@see CarrierAccount}.
 *
 * This is a carrier counterparty property with its own {@see externalRef} (e.g. Nova
 * Poshta ContactPerson Ref); its phone is printed on the waybill. It is NOT a manager
 * profile — {@see sourceManager} is only an optional hint used to pre-fill a new contact
 * and never an identity link. The sending point chooses its default contact.
 */
#[ORM\Entity(repositoryClass: CarrierContactRepository::class)]
class CarrierContact
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?CarrierAccount $account = null;

	/** Carrier-side contact person reference (e.g. Nova Poshta ContactPerson Ref). */
	#[ORM\Column(length: 255, nullable: true)]
	private ?string $externalRef = null;

	#[ORM\Column(length: 255)]
	private ?string $name = null;

	#[ORM\Column(length: 64)]
	private ?string $phone = null;

	/** Optional hint: the manager this contact was pre-filled from. Never an identity link. */
	#[ORM\ManyToOne]
	private ?User $sourceManager = null;

	#[ORM\Column(length: 255, enumType: ActiveStatusEnum::class)]
	private ActiveStatusEnum $status;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	#[ORM\Column]
	private DateTimeImmutable $updatedAt;

	public function __construct()
	{
		$this->status = ActiveStatusEnum::ACTIVE;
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

	public function getAccount(): ?CarrierAccount
	{
		return $this->account;
	}

	public function setAccount(?CarrierAccount $account): self
	{
		$this->account = $account;

		return $this;
	}

	public function getExternalRef(): ?string
	{
		return $this->externalRef;
	}

	public function setExternalRef(?string $externalRef): self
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

	public function getPhone(): ?string
	{
		return $this->phone;
	}

	public function setPhone(string $phone): self
	{
		$this->phone = $phone;

		return $this;
	}

	public function getSourceManager(): ?User
	{
		return $this->sourceManager;
	}

	public function setSourceManager(?User $sourceManager): self
	{
		$this->sourceManager = $sourceManager;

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
