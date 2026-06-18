<?php

namespace App\Service\Storefront\Catalog;

use App\Dto\Storefront\AvailabilityDto;
use App\Dto\Storefront\MoneyDto;
use App\Dto\Storefront\ProductDto;
use App\Dto\Storefront\ProductMediaDto;
use App\Dto\Storefront\ProductParameterDto;
use App\Dto\Storefront\ProductRelationDto;
use App\Dto\Storefront\SeoDto;
use App\Dto\Storefront\UnitDto;
use App\Entity\Product;
use App\Entity\ProductImage;
use App\Entity\Store;
use App\Repository\ProductImageRepository;
use App\Repository\ProductParameterRepository;
use App\Repository\ProductPriceRepository;
use App\Repository\ProductRelationRepository;
use App\Repository\WarehouseStockRepository;
use App\Service\FileUploader;

/**
 * Builds ProductDto objects for a set of products using batched queries (one per related
 * collection), so serializing a page of products never triggers N+1 queries.
 */
final class StorefrontProductAssembler
{
	private const QUANTITY_DECIMALS = 4;

	public function __construct(
		private readonly ProductPriceRepository $productPriceRepository,
		private readonly WarehouseStockRepository $warehouseStockRepository,
		private readonly ProductParameterRepository $productParameterRepository,
		private readonly ProductRelationRepository $productRelationRepository,
		private readonly ProductImageRepository $productImageRepository,
		private readonly FileUploader $fileUploader,
	) {
	}

	/**
	 * @param Product[] $products
	 *
	 * @return ProductDto[]
	 */
	public function assemble(array $products, Store $store): array
	{
		if ($products === []) {
			return [];
		}

		$ids = array_map(static fn (Product $product): int => (int) $product->getId(), $products);

		$prices = $this->productPriceRepository->findCurrentRegularBasePrices($ids);
		$available = $this->warehouseStockRepository->findAvailableQuantitiesByStore($store, $ids);
		$parameters = $this->groupByProduct($this->productParameterRepository->findByProducts($ids));
		$relations = $this->groupByProduct($this->productRelationRepository->findByProducts($ids));
		$images = $this->groupByProduct($this->productImageRepository->findByProducts($ids));

		$currency = $store->getBaseCurrency();
		$currencyCode = (string) $currency?->getCode();
		$priceDecimals = $currency?->getDecimalPlaces() ?? 2;
		$allowBackorders = $store->isAllowBackorders();

		$dtos = [];
		foreach ($products as $product) {
			$id = (int) $product->getId();

			$rawPrice = $prices[$id] ?? $product->getBaseSalePrice() ?? '0';
			$rawAvailable = $available[$id] ?? '0';

			$dtos[] = new ProductDto(
				(string) $product->getPublicId(),
				(string) $product->getSlug(),
				(string) $product->getCode(),
				(string) $product->getName(),
				$product->getProductKind()->value,
				(string) $product->getCategory()?->getPublicId(),
				$product->getShortDescription(),
				$product->getDescription(),
				new SeoDto($product->getSeoTitle(), $product->getSeoDescription()),
				$this->mediaDtos($images[$id] ?? []),
				new UnitDto(
					(string) $product->getUnit()?->getCode(),
					(string) $product->getUnit()?->getName(),
					(int) $product->getUnit()?->getPrecision(),
				),
				$this->parameterDtos($parameters[$id] ?? []),
				$this->relationDtos($relations[$id] ?? []),
				new MoneyDto(StorefrontCatalogFormatter::decimal($rawPrice, $priceDecimals), $currencyCode),
				new AvailabilityDto(
					$this->availabilityStatus((float) $rawAvailable, $allowBackorders, (bool) $product->isCanBeManufactured()),
					StorefrontCatalogFormatter::decimal($rawAvailable, self::QUANTITY_DECIMALS),
					$allowBackorders,
					(bool) $product->isCanBeManufactured(),
				),
				$product->getWeight(),
				$this->volumeLiters($product),
				$product->getRevision(),
				StorefrontCatalogFormatter::utc($product->getUpdatedAt()),
			);
		}

		return $dtos;
	}

	private function availabilityStatus(float $available, bool $allowBackorders, bool $canManufacture): string
	{
		if ($available > 0) {
			return 'in_stock';
		}

		if ($allowBackorders) {
			return 'backorder';
		}

		if ($canManufacture) {
			return 'production';
		}

		return 'unavailable';
	}

	private function volumeLiters(Product $product): ?string
	{
		$length = $product->getLengthCm();
		$width = $product->getWidthCm();
		$height = $product->getHeightCm();

		if ($length === null || $width === null || $height === null) {
			return null;
		}

		$liters = ((float) $length * (float) $width * (float) $height) / 1000;

		return StorefrontCatalogFormatter::decimal($liters, self::QUANTITY_DECIMALS);
	}

	/**
	 * @param ProductImage[] $images
	 *
	 * @return ProductMediaDto[]
	 */
	private function mediaDtos(array $images): array
	{
		return array_map(fn (ProductImage $image): ProductMediaDto => new ProductMediaDto(
			(string) $image->getPublicId(),
			$this->fileUploader->getAppImagePath((string) $image->getFileName(), ProductImage::IMAGE_FOLDER),
			$image->getAlt(),
			$image->getSortOrder(),
		), $images);
	}

	/**
	 * @param \App\Entity\ProductParameter[] $parameters
	 *
	 * @return ProductParameterDto[]
	 */
	private function parameterDtos(array $parameters): array
	{
		return array_map(static fn ($parameter): ProductParameterDto => new ProductParameterDto(
			(string) $parameter->getProductParameterName()?->getName(),
			(string) $parameter->getValue(),
		), $parameters);
	}

	/**
	 * @param \App\Entity\ProductRelation[] $relations
	 *
	 * @return ProductRelationDto[]
	 */
	private function relationDtos(array $relations): array
	{
		return array_map(static fn ($relation): ProductRelationDto => new ProductRelationDto(
			(string) $relation->getRelatedProduct()?->getPublicId(),
			$relation->getType()->value,
			$relation->getSortOrder(),
		), $relations);
	}

	/**
	 * @template T of object
	 *
	 * @param T[] $items each with getProduct(): ?Product
	 *
	 * @return array<int, T[]>
	 */
	private function groupByProduct(array $items): array
	{
		$grouped = [];
		foreach ($items as $item) {
			$productId = (int) $item->getProduct()?->getId();
			$grouped[$productId][] = $item;
		}

		return $grouped;
	}
}
