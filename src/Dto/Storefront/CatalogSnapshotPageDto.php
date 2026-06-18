<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class CatalogSnapshotPageDto implements JsonSerializable
{
	/**
	 * @param array<int, array{resourceType: string, data: CategoryDto|ProductDto}> $items
	 */
	public function __construct(
		private array $items,
		private string $snapshotCursor,
		private ?string $nextCursor,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'items' => $this->items,
			'snapshotCursor' => $this->snapshotCursor,
			'nextCursor' => $this->nextCursor,
		];
	}
}
