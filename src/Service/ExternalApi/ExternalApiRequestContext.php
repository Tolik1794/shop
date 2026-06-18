<?php

namespace App\Service\ExternalApi;

use App\Entity\Store;

final readonly class ExternalApiRequestContext
{
	/**
	 * @param array<string, mixed>|null $metadata
	 */
	public function __construct(
		public ?Store $store = null,
		public ?string $relatedEntityType = null,
		public ?int $relatedEntityId = null,
		public ?string $relatedEntityLabel = null,
		public ?array $metadata = null,
	)
	{
	}
}
