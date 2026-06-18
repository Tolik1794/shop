<?php

namespace App\Dto\Storefront;

use App\Entity\Category;
use App\Service\Storefront\Catalog\StorefrontCatalogFormatter;
use JsonSerializable;

final readonly class CategoryDto implements JsonSerializable
{
	public function __construct(
		private string $publicId,
		private ?string $parentPublicId,
		private string $slug,
		private string $name,
		private ?string $description,
		private SeoDto $seo,
		private int $revision,
		private string $updatedAt,
	) {
	}

	public static function fromCategory(Category $category): self
	{
		return new self(
			(string) $category->getPublicId(),
			$category->getParent()?->getPublicId(),
			(string) $category->getSlug(),
			(string) $category->getName(),
			$category->getDescription(),
			new SeoDto($category->getSeoTitle(), $category->getSeoDescription()),
			$category->getRevision(),
			StorefrontCatalogFormatter::utc($category->getUpdatedAt()),
		);
	}

	public function jsonSerialize(): array
	{
		return [
			'publicId' => $this->publicId,
			'parentPublicId' => $this->parentPublicId,
			'slug' => $this->slug,
			'name' => $this->name,
			'description' => $this->description,
			'seo' => $this->seo,
			'revision' => $this->revision,
			'updatedAt' => $this->updatedAt,
		];
	}
}
