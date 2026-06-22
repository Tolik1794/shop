<?php

namespace App\Dto\Storefront;

use App\Entity\Order;
use App\Service\Storefront\Catalog\StorefrontCatalogFormatter;
use JsonSerializable;

/**
 * Full customer-facing order details: real status, line snapshots, delivery snapshot and a
 * customer-safe status timeline. Built from order snapshots and an allowlisted history slice.
 */
final readonly class CustomerOrderDetailDto implements JsonSerializable
{
	/**
	 * @param CustomerOrderItemDto[]          $items
	 * @param OrderStatusTimelineEntryDto[]   $timeline
	 */
	public function __construct(
		private Order $order,
		private array $items,
		private array $timeline,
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
			'delivery' => CustomerOrderDeliveryDto::fromOrder($this->order),
			'items' => array_values($this->items),
			'timeline' => array_values($this->timeline),
		];
	}
}
