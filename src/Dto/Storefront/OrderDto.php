<?php

namespace App\Dto\Storefront;

use App\Entity\Order;
use App\Service\Storefront\Catalog\StorefrontCatalogFormatter;
use JsonSerializable;

final readonly class OrderDto implements JsonSerializable
{
	public function __construct(private Order $order)
	{
	}

	public function jsonSerialize(): array
	{
		$currency = (string) $this->order->getCurrency()?->getCode();
		$decimals = $this->order->getCurrency()?->getDecimalPlaces() ?? 2;

		return [
			'publicId' => $this->order->getPublicId(),
			'number' => $this->order->getNumber(),
			'clientOrderId' => $this->order->getClientOrderId(),
			'status' => $this->order->getStatus()?->value,
			'total' => new MoneyDto(
				StorefrontCatalogFormatter::decimal((string) $this->order->getTotalAmount(), $decimals),
				$currency,
			),
			'createdAt' => StorefrontCatalogFormatter::utc($this->order->getCreatedAt()),
		];
	}
}
