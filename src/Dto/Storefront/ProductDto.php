<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class ProductDto implements JsonSerializable
{
	/**
	 * @param ProductMediaDto[]     $media
	 * @param ProductParameterDto[] $parameters
	 * @param ProductRelationDto[]  $relations
	 */
	public function __construct(
		private string $publicId,
		private string $slug,
		private string $sku,
		private string $name,
		private string $kind,
		private string $categoryPublicId,
		private ?string $shortDescription,
		private ?string $description,
		private SeoDto $seo,
		private array $media,
		private UnitDto $unit,
		private array $parameters,
		private array $relations,
		private MoneyDto $price,
		private AvailabilityDto $availability,
		private ?string $weightKg,
		private ?string $volumeLiters,
		private int $revision,
		private string $updatedAt,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'publicId' => $this->publicId,
			'slug' => $this->slug,
			'sku' => $this->sku,
			'name' => $this->name,
			'kind' => $this->kind,
			'categoryPublicId' => $this->categoryPublicId,
			'shortDescription' => $this->shortDescription,
			'description' => $this->description,
			'seo' => $this->seo,
			'media' => $this->media,
			'unit' => $this->unit,
			'parameters' => $this->parameters,
			'relations' => $this->relations,
			'price' => $this->price,
			'availability' => $this->availability,
			'weightKg' => $this->weightKg,
			'volumeLiters' => $this->volumeLiters,
			'revision' => $this->revision,
			'updatedAt' => $this->updatedAt,
		];
	}
}
