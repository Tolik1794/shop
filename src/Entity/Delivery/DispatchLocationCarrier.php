<?php

namespace App\Entity\Delivery;

use App\Repository\Delivery\DispatchLocationCarrierRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DispatchLocationCarrierRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_dispatch_location_carrier', columns: ['dispatch_location_id', 'store_delivery_carrier_id'])]
class DispatchLocationCarrier
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?DispatchLocation $dispatchLocation = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: false)]
	private ?StoreDeliveryCarrier $storeDeliveryCarrier = null;

	#[ORM\Column]
	private bool $enabled = true;

	/** @var array<string, mixed>|null */
	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $settings = null;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	#[ORM\Column]
	private DateTimeImmutable $updatedAt;

	public function __construct() { $this->createdAt = new DateTimeImmutable(); $this->updatedAt = new DateTimeImmutable(); }
	public function getId(): ?int { return $this->id; }
	public function getDispatchLocation(): ?DispatchLocation { return $this->dispatchLocation; }
	public function setDispatchLocation(?DispatchLocation $dispatchLocation): self { $this->dispatchLocation = $dispatchLocation; return $this; }
	public function getStoreDeliveryCarrier(): ?StoreDeliveryCarrier { return $this->storeDeliveryCarrier; }
	public function setStoreDeliveryCarrier(?StoreDeliveryCarrier $storeDeliveryCarrier): self { $this->storeDeliveryCarrier = $storeDeliveryCarrier; return $this; }
	public function isEnabled(): bool { return $this->enabled; }
	public function setEnabled(bool $enabled): self { $this->enabled = $enabled; return $this; }
	/** @return array<string, mixed>|null */
	public function getSettings(): ?array { return $this->settings; }
	/** @param array<string, mixed>|null $settings */
	public function setSettings(?array $settings): self { $this->settings = $settings; return $this; }
	public function getCreatedAt(): DateTimeImmutable { return $this->createdAt; }
	public function getUpdatedAt(): DateTimeImmutable { return $this->updatedAt; }
	public function setUpdatedAt(DateTimeImmutable $updatedAt): self { $this->updatedAt = $updatedAt; return $this; }
}
