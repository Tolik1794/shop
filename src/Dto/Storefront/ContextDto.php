<?php

namespace App\Dto\Storefront;

use App\Entity\Store;
use JsonSerializable;

final readonly class ContextDto implements JsonSerializable
{
	private function __construct(
		private Store $store,
		private ?string $logoUrl,
	) {
	}

	public static function fromStore(Store $store, ?string $logoUrl): self
	{
		return new self($store, $logoUrl);
	}

	public function jsonSerialize(): array
	{
		$currency = $this->store->getBaseCurrency();

		return [
			'store' => [
				'publicId' => $this->store->getPublicId(),
				'name' => $this->store->getName(),
				'slug' => $this->store->getSlug(),
				'description' => $this->store->getDescription(),
				'logoUrl' => $this->logoUrl,
			],
			'baseCurrency' => [
				'code' => $currency?->getCode(),
				'symbol' => $currency?->getSymbol(),
				'decimalPlaces' => $currency?->getDecimalPlaces(),
			],
			'locales' => ['en', 'uk'],
			'capabilities' => [
				'catalogSync' => true,
				'checkout' => false,
				'delivery' => false,
			],
		];
	}
}
