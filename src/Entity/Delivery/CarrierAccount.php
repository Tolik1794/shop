<?php

namespace App\Entity\Delivery;

use App\Entity\LegalEntity;
use App\Repository\Delivery\CarrierAccountRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A carrier account: the pairing of a {@see DeliveryCarrier} with a {@see LegalEntity}
 * (the sender's company/requisites). This is the single source of credentials and the
 * carrier-side sender identity, reused across every store that ships under this legal
 * entity (multi-store via {@see CarrierStoreLink}).
 *
 * {@see credentials} holds the encrypted credential blob (API key / tokens) and is never
 * exposed in plaintext outside the cipher. Non-secret sender identity (the carrier's
 * counterparty Ref) lives in {@see externalSenderRef}; defaults live on
 * {@see CarrierShipmentDefaults}.
 */
#[ORM\Entity(repositoryClass: CarrierAccountRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_carrier_account_carrier_legal_entity', columns: ['carrier_id', 'legal_entity_id'])]
class CarrierAccount
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?DeliveryCarrier $carrier = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?LegalEntity $legalEntity = null;

	#[ORM\Column]
	private bool $enabled = false;

	/** Default account for its carrier, pre-selected when none is explicitly chosen. */
	#[ORM\Column]
	private bool $isDefault = false;

	/** Encrypted credential blob; opaque ciphertext, decrypted only when calling the API. */
	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private ?string $credentials = null;

	/** Carrier-side sender counterparty reference (e.g. Nova Poshta Counterparty Ref). */
	#[ORM\Column(length: 255, nullable: true)]
	private ?string $externalSenderRef = null;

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

	public function getCarrier(): ?DeliveryCarrier
	{
		return $this->carrier;
	}

	public function setCarrier(?DeliveryCarrier $carrier): self
	{
		$this->carrier = $carrier;

		return $this;
	}

	public function getLegalEntity(): ?LegalEntity
	{
		return $this->legalEntity;
	}

	public function setLegalEntity(?LegalEntity $legalEntity): self
	{
		$this->legalEntity = $legalEntity;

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

	public function isDefault(): bool
	{
		return $this->isDefault;
	}

	public function setIsDefault(bool $isDefault): self
	{
		$this->isDefault = $isDefault;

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

	public function getExternalSenderRef(): ?string
	{
		return $this->externalSenderRef;
	}

	public function setExternalSenderRef(?string $externalSenderRef): self
	{
		$this->externalSenderRef = $externalSenderRef;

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
