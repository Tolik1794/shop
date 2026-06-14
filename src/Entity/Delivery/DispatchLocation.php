<?php

namespace App\Entity\Delivery;

use App\Entity\Store;
use App\Entity\User\User;
use App\Enum\ActiveStatusEnum;
use App\Repository\Delivery\DispatchLocationRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DispatchLocationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_dispatch_location_store_name', columns: ['store_id', 'name'])]
class DispatchLocation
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
	private ?string $city = null;

	#[ORM\Column(type: 'text', nullable: true)]
	private ?string $address = null;

	#[ORM\ManyToOne]
	private ?StoreContactProfile $contactProfile = null;

	/** @var Collection<int, User> */
	#[ORM\ManyToMany(targetEntity: User::class)]
	#[ORM\JoinTable(name: 'dispatch_location_responsible')]
	private Collection $responsibles;

	#[ORM\Column(length: 255, enumType: ActiveStatusEnum::class)]
	private ActiveStatusEnum $status;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	#[ORM\Column]
	private DateTimeImmutable $updatedAt;

	public function __construct()
	{
		$this->responsibles = new ArrayCollection();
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
	public function getCity(): ?string { return $this->city; }
	public function setCity(?string $city): self { $this->city = $city; return $this; }
	public function getAddress(): ?string { return $this->address; }
	public function setAddress(?string $address): self { $this->address = $address; return $this; }
	public function getContactProfile(): ?StoreContactProfile { return $this->contactProfile; }
	public function setContactProfile(?StoreContactProfile $contactProfile): self { $this->contactProfile = $contactProfile; return $this; }
	/** @return Collection<int, User> */
	public function getResponsibles(): Collection { return $this->responsibles; }
	public function addResponsible(User $user): self { if (!$this->responsibles->contains($user)) $this->responsibles->add($user); return $this; }
	public function removeResponsible(User $user): self { $this->responsibles->removeElement($user); return $this; }
	public function getStatus(): ActiveStatusEnum { return $this->status; }
	public function setStatus(ActiveStatusEnum $status): self { $this->status = $status; return $this; }
	public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
	public function getUpdatedAt(): DateTimeImmutable { return $this->updatedAt; }
	public function setUpdatedAt(DateTimeImmutable $updatedAt): self { $this->updatedAt = $updatedAt; return $this; }
}
