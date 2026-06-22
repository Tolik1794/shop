<?php

namespace App\Dto\Storefront;

use App\Entity\Order;
use App\Service\Storefront\Catalog\StorefrontCatalogFormatter;
use JsonSerializable;

/**
 * Customer-facing order list item with the real order status lifecycle (unlike OrderDto used
 * by POST /orders, which is draft-only). Item preview names and itemsCount are supplied by the
 * assembler to keep listing free of N+1 queries.
 *
 * @param string[] $itemNames
 */
final readonly class CustomerOrderDto implements JsonSerializable
{
	/**
	 * @param string[] $itemNames
	 */
	public function __construct(
		private Order $order,
		private int $itemsCount,
		private array $itemNames,
	) {
	}

	public function jsonSerialize(): array
	{
		$currency = (string) $this->order->getCurrency()?->getCode();
		$decimals = $this->order->getCurrency()?->getDecimalPlaces() ?? 2;

		return [
			'publicId' => $this->order->getPublicId(),
			'number' => $this->order->getNumber(),
			'status' => $this->order->getStatus()?->value,
			'total' => new MoneyDto(
				StorefrontCatalogFormatter::decimal((string) $this->order->getTotalAmount(), $decimals),
				$currency,
			),
			'createdAt' => StorefrontCatalogFormatter::utc($this->order->getCreatedAt()),
			'itemsCount' => $this->itemsCount,
			'items' => array_values($this->itemNames),
			'delivery' => CustomerOrderDeliveryDto::fromOrder($this->order),
		];
	}
}
