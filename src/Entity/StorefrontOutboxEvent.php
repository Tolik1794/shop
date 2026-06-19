<?php

namespace App\Entity;

use App\Repository\StorefrontOutboxEventRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * Transactional outbox row for the storefront catalog change stream. Written in the same
 * transaction as the Category/Product change that produced it. The auto-increment id is the
 * monotonic sequence the storefront API exposes as an opaque cursor.
 */
#[ORM\Entity(repositoryClass: StorefrontOutboxEventRepository::class)]
#[ORM\Index(name: 'idx_storefront_outbox_store_id', columns: ['store_id', 'id'])]
#[ORM\UniqueConstraint(name: 'uniq_storefront_outbox_event_public_id', columns: ['event_public_id'])]
class StorefrontOutboxEvent
{
	public const RESOURCE_CATEGORY = 'category';
	public const RESOURCE_PRODUCT = 'product';
	public const OPERATION_UPSERT = 'upsert';
	public const OPERATION_DELETE = 'delete';

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\Column(length: 32)]
	private string $eventPublicId;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private ?Store $store = null;

	#[ORM\Column(length: 16)]
	private string $resourceType;

	#[ORM\Column(length: 32)]
	private string $resourcePublicId;

	#[ORM\Column(length: 16)]
	private string $operation;

	#[ORM\Column(nullable: true)]
	private ?int $revision = null;

	#[ORM\Column]
	private DateTimeImmutable $occurredAt;

	public function __construct(
		Store $store,
		string $eventPublicId,
		string $resourceType,
		string $resourcePublicId,
		string $operation,
		?int $revision,
		?DateTimeImmutable $occurredAt = null,
	) {
		$this->store = $store;
		$this->eventPublicId = $eventPublicId;
		$this->resourceType = $resourceType;
		$this->resourcePublicId = $resourcePublicId;
		$this->operation = $operation;
		$this->revision = $revision;
		$this->occurredAt = $occurredAt ?? new DateTimeImmutable();
	}

	public function getId(): ?int
	{
		return $this->id;
	}

	public function getEventPublicId(): string
	{
		return $this->eventPublicId;
	}

	public function getStore(): ?Store
	{
		return $this->store;
	}

	public function getResourceType(): string
	{
		return $this->resourceType;
	}

	public function getResourcePublicId(): string
	{
		return $this->resourcePublicId;
	}

	public function getOperation(): string
	{
		return $this->operation;
	}

	public function getRevision(): ?int
	{
		return $this->revision;
	}

	public function getOccurredAt(): DateTimeImmutable
	{
		return $this->occurredAt;
	}
}
