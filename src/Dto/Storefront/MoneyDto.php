<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class MoneyDto implements JsonSerializable
{
	public function __construct(
		private string $amount,
		private string $currency,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'amount' => $this->amount,
			'currency' => $this->currency,
		];
	}
}
