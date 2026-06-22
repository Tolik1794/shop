<?php

namespace App\Dto\Storefront;

use App\Entity\Order;
use JsonSerializable;

/**
 * Customer-facing snapshot of an order's delivery destination. Built entirely from the
 * order's denormalized delivery columns so it never depends on live carrier data.
 */
final readonly class CustomerOrderDeliveryDto implements JsonSerializable
{
	public function __construct(private Order $order)
	{
	}

	public static function fromOrder(Order $order): ?self
	{
		if (
			$order->getDeliveryType() === null
			&& $order->getDeliveryCityName() === null
			&& $order->getDeliveryWarehouseName() === null
			&& $order->getDeliveryAddress() === null
		) {
			return null;
		}

		return new self($order);
	}

	public function jsonSerialize(): array
	{
		return [
			'type' => $this->order->getDeliveryType()?->value,
			'carrier' => $this->order->getDeliveryCarrier()?->getName(),
			'cityRef' => $this->order->getDeliveryCityRef(),
			'cityName' => $this->order->getDeliveryCityName(),
			'warehouseRef' => $this->order->getDeliveryWarehouseRef(),
			'warehouseName' => $this->order->getDeliveryWarehouseName(),
			'address' => $this->order->getDeliveryAddress(),
			'payerType' => $this->order->getDeliveryPayerType()?->value,
			'codEnabled' => $this->order->isCodEnabled(),
		];
	}
}
