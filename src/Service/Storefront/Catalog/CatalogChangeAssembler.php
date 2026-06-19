<?php

namespace App\Service\Storefront\Catalog;

use App\Dto\Storefront\CatalogChangeDto;
use App\Dto\Storefront\CategoryDto;
use App\Entity\Category;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\StorefrontOutboxEvent;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;

/**
 * Turns outbox events into CatalogChange DTOs. For upsert events the current public entity
 * is loaded and serialized (batched per page to avoid N+1); delete events — and upserts for
 * entities that are no longer public — carry null data.
 */
final class CatalogChangeAssembler
{
	public function __construct(
		private readonly ProductRepository $products,
		private readonly CategoryRepository $categories,
		private readonly StorefrontProductAssembler $productAssembler,
		private readonly CursorCodec $cursorCodec,
	) {
	}

	/**
	 * @param StorefrontOutboxEvent[] $events
	 *
	 * @return CatalogChangeDto[]
	 */
	public function assemble(array $events, Store $store): array
	{
		$productIds = [];
		$categoryIds = [];
		foreach ($events as $event) {
			if ($event->getOperation() !== StorefrontOutboxEvent::OPERATION_UPSERT) {
				continue;
			}
			if ($event->getResourceType() === StorefrontOutboxEvent::RESOURCE_PRODUCT) {
				$productIds[$event->getResourcePublicId()] = true;
			} else {
				$categoryIds[$event->getResourcePublicId()] = true;
			}
		}

		$productData = $this->loadProducts(array_keys($productIds), $store);
		$categoryData = $this->loadCategories(array_keys($categoryIds), $store);

		$changes = [];
		foreach ($events as $event) {
			$data = null;
			if ($event->getOperation() === StorefrontOutboxEvent::OPERATION_UPSERT) {
				$data = $event->getResourceType() === StorefrontOutboxEvent::RESOURCE_PRODUCT
					? ($productData[$event->getResourcePublicId()] ?? null)
					: ($categoryData[$event->getResourcePublicId()] ?? null);
			}

			$changes[] = new CatalogChangeDto(
				$event->getEventPublicId(),
				$this->cursorCodec->encode(['seq' => (int) $event->getId()]),
				$event->getOperation(),
				$event->getResourceType(),
				$event->getResourcePublicId(),
				$event->getRevision(),
				StorefrontCatalogFormatter::utc($event->getOccurredAt()),
				$data,
			);
		}

		return $changes;
	}

	/**
	 * @param string[] $publicIds
	 *
	 * @return array<string, \App\Dto\Storefront\ProductDto>
	 */
	private function loadProducts(array $publicIds, Store $store): array
	{
		$products = $this->products->findStorefrontByPublicIds($store, $publicIds);
		$dtos = $this->productAssembler->assemble($products, $store);

		$map = [];
		foreach ($products as $i => $product) {
			/** @var Product $product */
			$map[(string) $product->getPublicId()] = $dtos[$i];
		}

		return $map;
	}

	/**
	 * @param string[] $publicIds
	 *
	 * @return array<string, CategoryDto>
	 */
	private function loadCategories(array $publicIds, Store $store): array
	{
		$map = [];
		foreach ($this->categories->findStorefrontByPublicIds($store, $publicIds) as $category) {
			/** @var Category $category */
			$map[(string) $category->getPublicId()] = CategoryDto::fromCategory($category);
		}

		return $map;
	}
}
