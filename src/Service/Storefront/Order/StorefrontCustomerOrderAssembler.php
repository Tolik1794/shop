<?php

namespace App\Service\Storefront\Order;

use App\Dto\Storefront\CustomerOrderDetailDto;
use App\Dto\Storefront\CustomerOrderDto;
use App\Dto\Storefront\CustomerOrderItemDto;
use App\Dto\Storefront\OrderStatusTimelineEntryDto;
use App\Entity\Order;
use App\Repository\OrderHistoryRepository;
use App\Repository\OrderRepository;

/**
 * Builds the customer-facing order DTOs for the storefront customer account. Keeps the list
 * endpoint free of N+1 queries by batch-loading line previews for a whole page of orders.
 */
final class StorefrontCustomerOrderAssembler
{
	private const PREVIEW_LIMIT = 3;

	public function __construct(
		private readonly OrderRepository $orders,
		private readonly OrderHistoryRepository $orderHistory,
	) {
	}

	/**
	 * @param Order[] $orders
	 *
	 * @return CustomerOrderDto[]
	 */
	public function assembleList(array $orders): array
	{
		if ($orders === []) {
			return [];
		}

		$orderIds = array_map(static fn (Order $order): int => (int) $order->getId(), $orders);

		$counts = [];
		$names = [];
		foreach ($this->orders->findEntriesPreviewByOrderIds($orderIds) as $row) {
			$oid = (int) $row['oid'];
			$counts[$oid] = ($counts[$oid] ?? 0) + 1;
			if (count($names[$oid] ?? []) < self::PREVIEW_LIMIT && $row['name'] !== null) {
				$names[$oid][] = (string) $row['name'];
			}
		}

		$items = [];
		foreach ($orders as $order) {
			$oid = (int) $order->getId();
			$items[] = new CustomerOrderDto($order, $counts[$oid] ?? 0, $names[$oid] ?? []);
		}

		return $items;
	}

	public function assembleDetail(Order $order): CustomerOrderDetailDto
	{
		$currency = (string) $order->getCurrency()?->getCode();
		$decimals = $order->getCurrency()?->getDecimalPlaces() ?? 2;

		$items = [];
		foreach ($order->getOrderEntries() as $entry) {
			$items[] = new CustomerOrderItemDto($entry, $currency, $decimals);
		}

		$timeline = [];
		foreach ($this->orderHistory->findCustomerVisibleTimeline($order) as $history) {
			$entry = OrderStatusTimelineEntryDto::fromHistory($history);
			if ($entry !== null) {
				$timeline[] = $entry;
			}
		}

		return new CustomerOrderDetailDto($order, $items, $timeline);
	}
}
