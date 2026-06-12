<?php

namespace App\Service\Product;

use App\Entity\Product;
use App\Entity\Store;
use App\Enum\ProductKindEnum;
use App\Enum\ProductSearchContext;
use App\Repository\ProductRepository;

class ProductSearchService
{
	public function __construct(private readonly ProductRepository $productRepository)
	{
	}

	/**
	 * @return array{products: Product[], hasMore: bool}
	 */
	public function search(
		Store $store,
		string $search,
		ProductSearchContext $context,
		int $page = 1,
		int $limit = 20,
	): array
	{
		$searchLower = mb_strtolower(trim($search));
		$products = array_values(array_filter(
			$this->productRepository->findForProductSearch($store, $search, $context),
			static fn (Product $product): bool => self::matchesContext($product, $context),
		));

		usort($products, static function (Product $a, Product $b) use ($searchLower): int {
			return self::score($a, $searchLower) <=> self::score($b, $searchLower)
				?: strnatcasecmp($a->getName() ?? '', $b->getName() ?? '');
		});

		$offset = (max(1, $page) - 1) * $limit;

		return [
			'products' => array_slice($products, $offset, $limit),
			'hasMore' => count($products) > $offset + $limit,
		];
	}

	private static function matchesContext(Product $product, ProductSearchContext $context): bool
	{
		return match ($context) {
			ProductSearchContext::ORDER => true,
			ProductSearchContext::PURCHASE => $product->isCanBePurchased(),
			ProductSearchContext::PRODUCTION_OUTPUT => $product->isCanBeManufactured()
				&& $product->getProductKind() !== ProductKindEnum::SERVICE,
			ProductSearchContext::PRODUCTION_MATERIAL => $product->getProductKind() === ProductKindEnum::MATERIAL,
		};
	}

	private static function score(Product $product, string $searchLower): int
	{
		$code = mb_strtolower($product->getCode() ?? '');
		$name = mb_strtolower($product->getName() ?? '');

		if ($code === $searchLower) return 0;
		if (str_starts_with($code, $searchLower)) return 1;
		if ($name === $searchLower) return 2;
		if (str_starts_with($name, $searchLower)) return 3;

		return 5;
	}
}
