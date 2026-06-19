<?php

namespace App\Entity;

use App\Entity\User\User;
use App\Enum\StorefrontIntegrationStatus;
use App\Repository\StorefrontIntegrationRepository;
use App\Validator\Constraints\StorefrontWebhookUrl;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: StorefrontIntegrationRepository::class)]
#[ORM\Index(name: 'idx_storefront_integration_store_status', columns: ['store_id', 'status'])]
#[ORM\UniqueConstraint(name: 'uniq_storefront_integration_public_id', columns: ['public_id'])]
#[ORM\UniqueConstraint(name: 'uniq_storefront_integration_store_name', columns: ['store_id', 'name'])]
#[UniqueEntity(fields: ['store', 'name'], message: 'An integration with this name already exists for the store.')]
class StorefrontIntegration
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\Version]
	#[ORM\Column(type: Types::INTEGER)]
	private int $version = 1;

	#[ORM\Column(length: 32)]
	private ?string $publicId = null;

	#[ORM\Column(length: 255)]
	#[Assert\NotBlank]
	#[Assert\Length(max: 255)]
	private ?string $name = null;

	#[ORM\Column(length: 32, enumType: StorefrontIntegrationStatus::class)]
	private StorefrontIntegrationStatus $status;

	#[ORM\Column(length: 255)]
	private ?string $tokenHash = null;

	#[ORM\Column(length: 255, nullable: true)]
	private ?string $previousTokenHash = null;

	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $previousTokenValidUntil = null;

	#[ORM\Column(type: Types::TEXT)]
	private ?string $webhookSecret = null;

	#[ORM\Column(length: 2048, nullable: true)]
	#[StorefrontWebhookUrl]
	private ?string $webhookUrl = null;

	/** @var string[] */
	#[ORM\Column(type: Types::JSON)]
	private array $allowedIps = [];

	/** @var string[] */
	#[ORM\Column(type: Types::JSON)]
	private array $allowedOrigins = [];

	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $lastUsedAt = null;

	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $tokenRotatedAt = null;

	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $webhookSecretRotatedAt = null;

	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $revokedAt = null;

	/** Highest outbox sequence already signalled to the webhook endpoint. */
	#[ORM\Column]
	private int $webhookDeliveredSeq = 0;

	/** Consecutive failed delivery attempts; drives exponential backoff. */
	#[ORM\Column]
	private int $webhookFailedAttempts = 0;

	/** When the next delivery attempt may run (backoff gate / claim lease). */
	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $webhookNextAttemptAt = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private ?string $webhookLastError = null;

	#[ORM\Column(nullable: true)]
	private ?DateTimeImmutable $webhookLastDeliveredAt = null;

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
		$this->status = StorefrontIntegrationStatus::ACTIVE;
		$this->createdAt = new DateTimeImmutable();
		$this->updatedAt = new DateTimeImmutable();
	}

	public function getId(): ?int { return $this->id; }
	public function getVersion(): int { return $this->version; }
	public function getPublicId(): ?string { return $this->publicId; }
	public function setPublicId(string $publicId): self { $this->publicId = $publicId; return $this; }
	public function getName(): ?string { return $this->name; }
	public function setName(string $name): self { $this->name = trim($name); return $this; }
	public function getStatus(): StorefrontIntegrationStatus { return $this->status; }
	public function setStatus(StorefrontIntegrationStatus $status): self { $this->status = $status; return $this; }
	public function getTokenHash(): ?string { return $this->tokenHash; }
	public function setTokenHash(string $tokenHash): self { $this->tokenHash = $tokenHash; return $this; }
	public function getPreviousTokenHash(): ?string { return $this->previousTokenHash; }
	public function setPreviousTokenHash(?string $previousTokenHash): self { $this->previousTokenHash = $previousTokenHash; return $this; }
	public function getPreviousTokenValidUntil(): ?DateTimeImmutable { return $this->previousTokenValidUntil; }
	public function setPreviousTokenValidUntil(?DateTimeImmutable $value): self { $this->previousTokenValidUntil = $value; return $this; }
	public function getWebhookSecret(): ?string { return $this->webhookSecret; }
	public function setWebhookSecret(string $webhookSecret): self { $this->webhookSecret = $webhookSecret; return $this; }
	public function getWebhookUrl(): ?string { return $this->webhookUrl; }
	public function setWebhookUrl(?string $webhookUrl): self { $this->webhookUrl = self::trimOrNull($webhookUrl); return $this; }
	/** @return string[] */
	public function getAllowedIps(): array { return $this->allowedIps; }
	/** @param string[] $allowedIps */
	public function setAllowedIps(array $allowedIps): self { $this->allowedIps = array_values(array_unique($allowedIps)); return $this; }
	/** @return string[] */
	public function getAllowedOrigins(): array { return $this->allowedOrigins; }
	/** @param string[] $allowedOrigins */
	public function setAllowedOrigins(array $allowedOrigins): self { $this->allowedOrigins = array_values(array_unique($allowedOrigins)); return $this; }
	public function getLastUsedAt(): ?DateTimeImmutable { return $this->lastUsedAt; }
	public function setLastUsedAt(?DateTimeImmutable $lastUsedAt): self { $this->lastUsedAt = $lastUsedAt; return $this; }
	public function getTokenRotatedAt(): ?DateTimeImmutable { return $this->tokenRotatedAt; }
	public function setTokenRotatedAt(?DateTimeImmutable $value): self { $this->tokenRotatedAt = $value; return $this; }
	public function getWebhookSecretRotatedAt(): ?DateTimeImmutable { return $this->webhookSecretRotatedAt; }
	public function setWebhookSecretRotatedAt(?DateTimeImmutable $value): self { $this->webhookSecretRotatedAt = $value; return $this; }
	public function getRevokedAt(): ?DateTimeImmutable { return $this->revokedAt; }
	public function setRevokedAt(?DateTimeImmutable $revokedAt): self { $this->revokedAt = $revokedAt; return $this; }
	public function getWebhookDeliveredSeq(): int { return $this->webhookDeliveredSeq; }
	public function getWebhookFailedAttempts(): int { return $this->webhookFailedAttempts; }
	public function getWebhookNextAttemptAt(): ?DateTimeImmutable { return $this->webhookNextAttemptAt; }
	public function getWebhookLastError(): ?string { return $this->webhookLastError; }
	public function getWebhookLastDeliveredAt(): ?DateTimeImmutable { return $this->webhookLastDeliveredAt; }
	public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
	public function getUpdatedAt(): DateTimeImmutable { return $this->updatedAt; }
	public function touch(): self { $this->updatedAt = new DateTimeImmutable(); return $this; }
	public function getStore(): ?Store { return $this->store; }
	public function setStore(?Store $store): self { $this->store = $store; return $this; }
	public function getCreatedBy(): ?User { return $this->createdBy; }
	public function setCreatedBy(?User $createdBy): self { $this->createdBy = $createdBy; return $this; }
	public function getUpdatedBy(): ?User { return $this->updatedBy; }
	public function setUpdatedBy(?User $updatedBy): self { $this->updatedBy = $updatedBy; return $this; }
	public function isRevoked(): bool { return $this->status === StorefrontIntegrationStatus::REVOKED; }

	private static function trimOrNull(?string $value): ?string
	{
		$value = trim((string) $value);

		return $value === '' ? null : $value;
	}
}
