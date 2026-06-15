<?php

namespace App\Entity\Delivery;

use App\Entity\Store;
use App\Repository\Delivery\CarrierStoreLinkRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * Multi-store binding: makes a {@see CarrierAccount} available to a {@see Store}.
 *
 * A store can use any account whose legal entity it is entitled to ship under. Store-level
 * default overrides live on a {@see CarrierShipmentDefaults} row scoped to this link.
 */
#[ORM\Entity(repositoryClass: CarrierStoreLinkRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_carrier_store_link_store_account', columns: ['store_id', 'account_id'])]
class CarrierStoreLink
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?Store $store = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?CarrierAccount $account = null;

	#[ORM\Column]
	private bool $enabled = true;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	#[ORM\Column]
	private DateTimeImmutable $updatedAt;

	public function __construct()
	{
		$this->createdAt = new DateTimeImmutable();
		$this->updatedAt = new DateTimeImmutable();
	}

	public function getId(): ?int
	{
		return $this->id;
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

	public function getAccount(): ?CarrierAccount
	{
		return $this->account;
	}

	public function setAccount(?CarrierAccount $account): self
	{
		$this->account = $account;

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
