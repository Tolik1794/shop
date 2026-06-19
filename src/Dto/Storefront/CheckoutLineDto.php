<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class CheckoutLineDto implements JsonSerializable
{
	public function __construct(
		private string $productPublicId,
		private string $name,
		private string $sku,
		private string $quantity,
		private MoneyDto $unitPrice,
		private MoneyDto $discountAmount,
		private MoneyDto $lineTotal,
		private AvailabilityDto $availability,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'productPublicId' => $this->productPublicId,
			'name' => $this->name,
			'sku' => $this->sku,
			'quantity' => $this->quantity,
			'unitPrice' => $this->unitPrice,
			'discountAmount' => $this->discountAmount,
			'lineTotal' => $this->lineTotal,
			'availability' => $this->availability,
		];
	}
}
