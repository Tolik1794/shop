<?php

namespace App\Dto\Storefront;

use App\Entity\OrderEntry;
use App\Service\Storefront\Catalog\StorefrontCatalogFormatter;
use JsonSerializable;

/**
 * Customer-facing order line. Uses only the order entry snapshots (product/unit names,
 * prices captured at order time) so historical orders keep their original values.
 */
final readonly class CustomerOrderItemDto implements JsonSerializable
{
	public function __construct(
		private OrderEntry $entry,
		private string $currency,
		private int $decimals,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'productName' => $this->entry->getProductNameSnapshot(),
			'productCode' => $this->entry->getProductCodeSnapshot(),
			'unitCode' => $this->entry->getUnitCodeSnapshot(),
			'unitName' => $this->entry->getUnitNameSnapshot(),
			'quantity' => StorefrontCatalogFormatter::decimal((string) $this->entry->getQuantity(), 4),
			'unitPrice' => new MoneyDto(
				StorefrontCatalogFormatter::decimal((string) $this->entry->getUnitPrice(), $this->decimals),
				$this->currency,
			),
			'totalPrice' => new MoneyDto(
				StorefrontCatalogFormatter::decimal((string) $this->entry->getTotalPrice(), $this->decimals),
				$this->currency,
			),
		];
	}
}
