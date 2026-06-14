<?php

namespace App\Entity\Delivery;

use App\Entity\Store;
use App\Enum\ActiveStatusEnum;
use App\Repository\Delivery\StoreContactProfileRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StoreContactProfileRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_store_contact_profile_name', columns: ['store_id', 'name'])]
class StoreContactProfile
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?Store $store = null;

	#[ORM\Column(length: 255)]
	private ?string $name = null;

	#[ORM\Column(length: 255, nullable: true)]
	private ?string $contactName = null;

	#[ORM\Column(length: 64)]
	private ?string $phone = null;

	#[ORM\Column(length: 255, nullable: true)]
	private ?string $email = null;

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

	public function __toString(): string { return (string) $this->name; }
	public function getId(): ?int { return $this->id; }
	public function getStore(): ?Store { return $this->store; }
	public function setStore(?Store $store): self { $this->store = $store; return $this; }
	public function getName(): ?string { return $this->name; }
	public function setName(string $name): self { $this->name = $name; return $this; }
	public function getContactName(): ?string { return $this->contactName; }
	public function setContactName(?string $contactName): self { $this->contactName = $contactName; return $this; }
	public function getPhone(): ?string { return $this->phone; }
	public function setPhone(string $phone): self { $this->phone = $phone; return $this; }
	public function getEmail(): ?string { return $this->email; }
	public function setEmail(?string $email): self { $this->email = $email; return $this; }
	public function getStatus(): ActiveStatusEnum { return $this->status; }
	public function setStatus(ActiveStatusEnum $status): self { $this->status = $status; return $this; }
	public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
	public function getUpdatedAt(): DateTimeImmutable { return $this->updatedAt; }
	public function setUpdatedAt(DateTimeImmutable $updatedAt): self { $this->updatedAt = $updatedAt; return $this; }
}
