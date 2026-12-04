<?php

namespace App\Entity;

use App\Entity\User\User;
use App\Enum\ActiveStatusEnum;
use App\Repository\ProductFeedRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A secret public URL that exposes the store's sellable catalog as a YML/XML product feed
 * for marketplaces and price aggregators.
 */
#[ORM\Entity(repositoryClass: ProductFeedRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_product_feed_public_id', columns: ['public_id'])]
#[ORM\UniqueConstraint(name: 'uniq_product_feed_store_name', columns: ['store_id', 'name'])]
#[UniqueEntity(fields: ['store', 'name'], message: 'A product feed with this name already exists for the store.')]
class ProductFeed
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\Column(length: 32)]
	private ?string $publicId = null;

	#[ORM\Column(length: 255)]
	#[Assert\NotBlank]
	#[Assert\Length(max: 255)]
	private ?string $name = null;

	#[ORM\Column(length: 32, enumType: ActiveStatusEnum::class)]
	private ActiveStatusEnum $status;

	/** SHA-256 of the URL token; the plaintext token is shown once and never stored. */
	#[ORM\Column(length: 64)]
	private ?string $tokenHash = null;

	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $lastFetchedAt = null;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	#[ORM\Column]
	private DateTimeImmutable $updatedAt;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?Store $store = null;

	#[ORM\ManyToOne]
	private ?User $createdBy = null;

	#[ORM\ManyToOne]
	private ?User $updatedBy = null;

	public function __construct()
	{
		$this->status = ActiveStatusEnum::ACTIVE;
		$this->createdAt = new DateTimeImmutable();
		$this->updatedAt = new DateTimeImmutable();
	}

	public function getId(): ?int
	{
		return $this->id;
	}

	public function getPublicId(): ?string
	{
		return $this->publicId;
	}

	public function setPublicId(string $publicId): self
	{
		$this->publicId = $publicId;

		return $this;
	}

	public function getName(): ?string
	{
		return $this->name;
	}

	public function setName(?string $name): self
	{
		$this->name = $name === null ? null : trim($name);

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

	public function isActive(): bool
	{
		return $this->status === ActiveStatusEnum::ACTIVE;
	}

	public function getTokenHash(): ?string
	{
		return $this->tokenHash;
	}

	public function setTokenHash(string $tokenHash): self
	{
		$this->tokenHash = $tokenHash;

		return $this;
	}

	public function getLastFetchedAt(): ?DateTimeImmutable
	{
		return $this->lastFetchedAt;
	}

	public function getCreatedAt(): DateTimeImmutable
	{
		return $this->createdAt;
	}

	public function getUpdatedAt(): DateTimeImmutable
	{
		return $this->updatedAt;
	}

	public function touch(): self
	{
		$this->updatedAt = new DateTimeImmutable();

		return $this;
	}

	public function getStore(): ?Store
	{
		return $this->store;
	}

	public function setStore(?Store $store): self
	{
		$this->store = $store;

		return $this;
	}

	public function getCreatedBy(): ?User
	{
		return $this->createdBy;
	}

	public function setCreatedBy(?User $createdBy): self
	{
		$this->createdBy = $createdBy;

		return $this;
	}

	public function getUpdatedBy(): ?User
	{
		return $this->updatedBy;
	}

	public function setUpdatedBy(?User $updatedBy): self
	{
		$this->updatedBy = $updatedBy;

		return $this;
	}
}
