<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class CatalogChangePageDto implements JsonSerializable
{
	/**
	 * @param CatalogChangeDto[] $changes
	 */
	public function __construct(
		private array $changes,
		private string $nextCursor,
		private bool $hasMore,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'changes' => $this->changes,
			'nextCursor' => $this->nextCursor,
			'hasMore' => $this->hasMore,
		];
	}
}
