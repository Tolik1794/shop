<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class CheckoutIssueDto implements JsonSerializable
{
	public function __construct(
		private string $code,
		private ?string $productPublicId,
		private string $message,
	) {
	}

	public function getCode(): string
	{
		return $this->code;
	}

	public function jsonSerialize(): array
	{
		return [
			'code' => $this->code,
			'productPublicId' => $this->productPublicId,
			'message' => $this->message,
		];
	}
}
