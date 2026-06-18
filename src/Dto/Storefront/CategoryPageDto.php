<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class CategoryPageDto implements JsonSerializable
{
	/**
	 * @param CategoryDto[] $items
	 */
	public function __construct(
		private array $items,
		private ?string $nextCursor,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'items' => $this->items,
			'nextCursor' => $this->nextCursor,
		];
	}
}
