<?php

namespace App\Service\Storefront\Delivery;

use App\Entity\Product;
use App\Entity\Store;
use App\Entity\Warehouse;
use App\Repository\ProductRepository;
use App\Repository\WarehouseStockRepository;
use App\Service\Delivery\Cost\DeliveryCostLine;
use App\Service\Delivery\Cost\DeliveryCostPackage;
use App\Service\Discount\ProductDiscountResolver;
use App\Service\Pricing\CatalogPriceResolver;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * Stock-based storefront origin resolver. It mirrors storefront order creation by choosing the
 * preferred warehouse per product (greatest available quantity, deterministic ID tie-breaker)
 * and grouping cart lines into one delivery cost package per warehouse.
 */
#[AsAlias(StorefrontDeliveryOriginResolverInterface::class)]
final readonly class StorefrontStockDeliveryOriginResolver implements StorefrontDeliveryOriginResolverInterface
{
	public function __construct(
		private ProductRepository $products,
		private WarehouseStockRepository $warehouseStocks,
		private CatalogPriceResolver $catalogPriceResolver,
		private ProductDiscountResolver $discountResolver,
	) {
	}

	public function resolvePackages(Store $store, array $items): array
	{
		$publicIds = array_values(array_unique(array_map(static fn (array $item): string => $item['publicId'], $items)));
		if ($publicIds === []) {
			return [];
		}

		$products = [];
		foreach ($this->products->findStorefrontByPublicIds($store, $publicIds) as $product) {
			/** @var Product $product */
			$products[(string) $product->getPublicId()] = $product;
		}

		$warehouses = $this->warehouseStocks->findPreferredWarehousesByStore(
			$store,
			array_map(static fn (Product $product): int => (int) $product->getId(), array_values($products)),
		);
		/** @var array<int, DeliveryCostLine[]> $grouped */
		$grouped = [];
		/** @var array<int, Warehouse> $groupWarehouses */
		$groupWarehouses = [];

		foreach ($items as $item) {
			$product = $products[$item['publicId']] ?? null;
			if (!$product instanceof Product || !is_numeric($item['quantity']) || (float) $item['quantity'] <= 0) {
				continue;
			}

			$warehouse = $warehouses[(int) $product->getId()] ?? null;
			if (!$warehouse instanceof Warehouse) {
				continue;
			}

			$warehouseId = (int) $warehouse->getId();
			$groupWarehouses[$warehouseId] = $warehouse;
			$grouped[$warehouseId][] = new DeliveryCostLine(
				$product,
				(string) $item['quantity'],
				$this->lineTotal($store, $product, (float) $item['quantity']),
			);
		}

		$packages = [];
		foreach ($grouped as $warehouseId => $lines) {
			$packages[] = new DeliveryCostPackage($groupWarehouses[$warehouseId], $lines);
		}

		return $packages;
	}

	private function lineTotal(Store $store, Product $product, float $quantity): ?string
	{
		$currency = $store->getBaseCurrency();
		if ($currency === null) {
			return null;
		}

		$price = $this->catalogPriceResolver->tryResolve($product, $store, $currency);
		if ($price === null) {
			return null;
		}

		$subtotal = max(0.0, $quantity * (float) $price->getAmount());
		$percent = (float) ($this->discountResolver->defaultRule($product, $store)?->getPercent() ?? '0');
		$discount = min($subtotal, $subtotal * $percent / 100);

		return number_format(max(0.0, $subtotal - $discount), 4, '.', '');
	}
}
