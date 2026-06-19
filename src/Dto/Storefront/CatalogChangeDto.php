<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class CatalogChangeDto implements JsonSerializable
{
	public function __construct(
		private string $eventId,
		private string $cursor,
		private string $operation,
		private string $resourceType,
		private string $resourcePublicId,
		private ?int $revision,
		private string $occurredAt,
		private CategoryDto|ProductDto|null $data,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'eventId' => $this->eventId,
			'cursor' => $this->cursor,
			'operation' => $this->operation,
			'resourceType' => $this->resourceType,
			'resourcePublicId' => $this->resourcePublicId,
			'revision' => $this->revision,
			'occurredAt' => $this->occurredAt,
			'data' => $this->data,
		];
	}
}
