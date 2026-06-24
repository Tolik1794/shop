<?php

namespace App\Service\Storefront\Checkout;

use App\Dto\Storefront\CheckoutIssueDto;
use App\Dto\Storefront\CheckoutLineDto;
use App\Dto\Storefront\MoneyDto;
use App\Entity\Product;
use App\Entity\Store;
use App\Repository\ProductRepository;
use App\Repository\WarehouseStockRepository;
use App\Service\Delivery\Cost\DeliveryCostQuote;
use App\Service\Discount\ProductDiscountResolver;
use App\Service\Pricing\CatalogPriceResolver;
use App\Service\Storefront\Catalog\CatalogAvailability;
use App\Service\Storefront\Catalog\StorefrontCatalogFormatter;

/**
 * Authoritative checkout recalculation mirroring the admin order builder: unit price via
 * CatalogPriceResolver, default discount via ProductDiscountResolver, availability via the
 * batch stock query, with the same 4-decimal line math. Read-only — no writes, no locks.
 */
final class CheckoutPricingCalculator
{
	private const MONEY_DECIMALS = 4;

	public function __construct(
		private readonly ProductRepository $products,
		private readonly WarehouseStockRepository $warehouseStocks,
		private readonly CatalogPriceResolver $catalogPriceResolver,
		private readonly ProductDiscountResolver $discountResolver,
		private readonly CheckoutFingerprint $fingerprint,
	) {
	}

	/**
	 * @param list<array{publicId: string, quantity: string}> $items
	 */
	public function preview(Store $store, array $items, ?DeliveryCostQuote $deliveryCost = null): CheckoutResult
	{
		$baseCurrency = $store->getBaseCurrency();
		$currencyCode = (string) $baseCurrency?->getCode();
		$decimals = $baseCurrency?->getDecimalPlaces() ?? 2;
		$allowBackorders = $store->isAllowBackorders();

		$publicIds = array_values(array_unique(array_map(static fn (array $item): string => $item['publicId'], $items)));
		$productsByPublicId = [];
		foreach ($this->products->findStorefrontByPublicIds($store, $publicIds) as $product) {
			/** @var Product $product */
			$productsByPublicId[(string) $product->getPublicId()] = $product;
		}
		$availableById = $this->warehouseStocks->findAvailableQuantitiesByStore(
			$store,
			array_map(static fn (Product $p): int => (int) $p->getId(), array_values($productsByPublicId)),
		);

		$lines = [];
		$issues = [];
		$fingerprintLines = [];
		$subtotal = 0.0;
		$discountTotal = 0.0;

		foreach ($items as $item) {
			$publicId = $item['publicId'];
			$product = $productsByPublicId[$publicId] ?? null;

			if ($product === null) {
				$issues[] = new CheckoutIssueDto('product_not_found', $publicId, 'Product not found in this store.');
				continue;
			}
			if (!is_numeric($item['quantity']) || (float) $item['quantity'] <= 0) {
				$issues[] = new CheckoutIssueDto('invalid_quantity', $publicId, 'Quantity must be a positive number.');
				continue;
			}
			$resolved = $baseCurrency !== null
				? $this->catalogPriceResolver->tryResolve($product, $store, $baseCurrency)
				: null;
			if ($resolved === null) {
				$issues[] = new CheckoutIssueDto('price_unavailable', $publicId, 'Price is unavailable for this product.');
				continue;
			}

			$quantity = (float) $item['quantity'];
			$unitPrice = (float) $resolved->getAmount();
			$percent = (float) ($this->discountResolver->defaultRule($product, $store)?->getPercent() ?? '0');

			$lineSubtotal = max(0.0, $quantity * $unitPrice);
			$discount = min($lineSubtotal, $lineSubtotal * $percent / 100);
			$lineTotal = max(0.0, $lineSubtotal - $discount);

			$availableQty = (float) ($availableById[(int) $product->getId()] ?? 0);
			$canManufacture = (bool) $product->isCanBeManufactured();
			$status = CatalogAvailability::status($availableQty, $allowBackorders, $canManufacture);

			if ($status === CatalogAvailability::STATUS_UNAVAILABLE) {
				$issues[] = new CheckoutIssueDto('product_unavailable', $publicId, 'Product is currently unavailable.');
			} elseif ($status === CatalogAvailability::STATUS_IN_STOCK && $quantity > $availableQty) {
				$issues[] = new CheckoutIssueDto('quantity_unavailable', $publicId, 'Requested quantity exceeds available stock.');
			}

			$quantityCanonical = $this->money($quantity);
			$unitCanonical = $this->money($unitPrice);
			$discountCanonical = $this->money($discount);

			$lines[] = new CheckoutLineDto(
				$publicId,
				(string) $product->getName(),
				(string) $product->getCode(),
				$quantityCanonical,
				new MoneyDto(StorefrontCatalogFormatter::decimal($unitCanonical, $decimals), $currencyCode),
				new MoneyDto(StorefrontCatalogFormatter::decimal($discountCanonical, $decimals), $currencyCode),
				new MoneyDto(StorefrontCatalogFormatter::decimal($this->money($lineTotal), $decimals), $currencyCode),
				CatalogAvailability::dto($availableQty, $allowBackorders, $canManufacture),
			);

			$fingerprintLines[] = [
				'productPublicId' => $publicId,
				'quantity' => $quantityCanonical,
				'unitPrice' => $unitCanonical,
				'discountAmount' => $discountCanonical,
			];

			$subtotal += $lineSubtotal;
			$discountTotal += $discount;
		}

		$deliveryTotal = $deliveryCost?->successful === true && $deliveryCost->totalCost !== null
			? (float) $deliveryCost->totalCost
			: 0.0;
		$total = max(0.0, $subtotal - $discountTotal + $deliveryTotal);
		$totalCanonical = $this->money($total);
		$deliveryCanonical = $deliveryTotal > 0 ? $this->money($deliveryTotal) : null;

		return new CheckoutResult(
			$issues === [] && $lines !== [],
			$lines,
			new MoneyDto(StorefrontCatalogFormatter::decimal($this->money($subtotal), $decimals), $currencyCode),
			new MoneyDto(StorefrontCatalogFormatter::decimal($this->money($discountTotal), $decimals), $currencyCode),
			new MoneyDto(StorefrontCatalogFormatter::decimal($totalCanonical, $decimals), $currencyCode),
			$issues,
			$this->fingerprint->compute($currencyCode, $fingerprintLines, $totalCanonical, $deliveryCanonical),
		);
	}

	private function money(float $value): string
	{
		return number_format($value, self::MONEY_DECIMALS, '.', '');
	}
}
