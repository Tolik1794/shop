<?php

namespace App\Entity\Delivery;

use App\Entity\Store;
use App\Repository\Delivery\StoreDeliveryCarrierRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Per-store enablement and configuration of a catalog carrier.
 *
 * {@see credentials} holds the encrypted credential blob (API keys, refs) and is
 * never exposed in plaintext outside the cipher; {@see settings} holds non-sensitive
 * provider settings (sender city/warehouse, default service type, payer, etc.).
 */
#[ORM\Entity(repositoryClass: StoreDeliveryCarrierRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_store_delivery_carrier', columns: ['store_id', 'carrier_id'])]
class StoreDeliveryCarrier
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
	private ?DeliveryCarrier $carrier = null;

	#[ORM\Column]
	private bool $enabled = false;

	/** Encrypted credential blob; opaque ciphertext, decrypted only when calling the API. */
	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private ?string $credentials = null;

	/**
	 * Non-sensitive provider settings.
	 *
	 * @var array<string, mixed>|null
	 */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $settings = null;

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

	public function getCarrier(): ?DeliveryCarrier
	{
		return $this->carrier;
	}

	public function setCarrier(?DeliveryCarrier $carrier): self
	{
		$this->carrier = $carrier;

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

	public function getCredentials(): ?string
	{
		return $this->credentials;
	}

	public function setCredentials(?string $credentials): self
	{
		$this->credentials = $credentials;

		return $this;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getSettings(): ?array
	{
		return $this->settings;
	}

	/**
	 * @param array<string, mixed>|null $settings
	 */
	public function setSettings(?array $settings): self
	{
		$this->settings = $settings;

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
