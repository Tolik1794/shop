<?php

namespace App\Entity;

use App\Enum\ActiveStatusEnum;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_sales_channel_store_name', columns: ['store_id', 'name'])]
class SalesChannel
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\Version]
	#[ORM\Column(type: Types::INTEGER)]
	private int $version = 1;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?Store $store = null;

	#[ORM\Column(length: 255)]
	private string $name = '';

	#[ORM\Column(length: 32)]
	private string $provider = 'prom';

	#[ORM\Column(length: 32, enumType: ActiveStatusEnum::class)]
	private ActiveStatusEnum $status = ActiveStatusEnum::INACTIVE;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private ?string $encryptedToken = null;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	#[ORM\Column]
	private DateTimeImmutable $updatedAt;

	public function __construct()
	{
		$this->createdAt = $this->updatedAt = new DateTimeImmutable();
	}

	public function getId(): ?int { return $this->id; }
	public function getVersion(): int { return $this->version; }
	public function getStore(): ?Store { return $this->store; }
	public function setStore(Store $store): self { $this->store = $store; return $this; }
	public function getName(): string { return $this->name; }
	public function setName(string $name): self { $this->name = trim($name); return $this; }
	public function getProvider(): string { return $this->provider; }
	public function getStatus(): ActiveStatusEnum { return $this->status; }
	public function setStatus(ActiveStatusEnum $status): self { $this->status = $status; return $this; }
	public function getEncryptedToken(): ?string { return $this->encryptedToken; }
	public function setEncryptedToken(?string $token): self { $this->encryptedToken = $token; return $this; }
	public function hasToken(): bool { return $this->encryptedToken !== null; }
	public function touch(): void { $this->updatedAt = new DateTimeImmutable(); }
}
