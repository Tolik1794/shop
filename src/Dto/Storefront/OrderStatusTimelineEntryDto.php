<?php

namespace App\Dto\Storefront;

use App\Entity\OrderHistory;
use App\Entity\OrderStatus;
use App\Service\Storefront\Catalog\StorefrontCatalogFormatter;
use JsonSerializable;

/**
 * Single, customer-safe point on an order status timeline: the new status and when it
 * happened. Internal notes, actor identities and free-text descriptions are never exposed.
 */
final readonly class OrderStatusTimelineEntryDto implements JsonSerializable
{
	public function __construct(
		private string $status,
		private \DateTimeImmutable $occurredAt,
	) {
	}

	/**
	 * Maps an allowlisted history row to a timeline entry, or null when the resulting status
	 * cannot be determined (such rows must be skipped, not exposed).
	 */
	public static function fromHistory(OrderHistory $history): ?self
	{
		$status = match ($history->getEventKey()) {
			'order.created' => OrderStatus::DRAFT->value,
			'order.status_changed' => is_string($history->getChanges()['status']['to'] ?? null)
				? $history->getChanges()['status']['to']
				: null,
			default => null,
		};

		if ($status === null) {
			return null;
		}

		return new self($status, $history->getOccurredAt());
	}

	public function jsonSerialize(): array
	{
		return [
			'status' => $this->status,
			'occurredAt' => StorefrontCatalogFormatter::utc($this->occurredAt),
		];
	}
}
