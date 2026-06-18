<?php

namespace App\Entity;

use App\Repository\ProductImageRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProductImageRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_product_image_public_id', columns: ['public_id'])]
class ProductImage
{
	/** Sub-folder under the upload image directory where product image files are stored. */
	public const IMAGE_FOLDER = '/product/image';

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	/** Opaque stable identifier exposed to the storefront API. */
	#[ORM\Column(length: 32)]
	private ?string $publicId = null;

	#[ORM\ManyToOne(inversedBy: 'images')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private ?Product $product = null;

	/** Stored filename only (under the product image folder), mirroring the avatar pattern. */
	#[ORM\Column(length: 255)]
	private ?string $fileName = null;

	#[ORM\Column(length: 255, nullable: true)]
	private ?string $alt = null;

	#[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
	private int $sortOrder = 0;

	#[ORM\Column]
	private DateTimeImmutable $createdAt;

	public function __construct()
	{
		$this->createdAt = new DateTimeImmutable();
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

	public function getProduct(): ?Product
	{
		return $this->product;
	}

	public function setProduct(?Product $product): self
	{
		$this->product = $product;

		return $this;
	}

	public function getFileName(): ?string
	{
		return $this->fileName;
	}

	public function setFileName(string $fileName): self
	{
		$this->fileName = $fileName;

		return $this;
	}

	public function getAlt(): ?string
	{
		return $this->alt;
	}

	public function setAlt(?string $alt): self
	{
		$this->alt = $alt;

		return $this;
	}

	public function getSortOrder(): int
	{
		return $this->sortOrder;
	}

	public function setSortOrder(int $sortOrder): self
	{
		$this->sortOrder = $sortOrder;

		return $this;
	}

	public function getCreatedAt(): DateTimeImmutable
	{
		return $this->createdAt;
	}
}
