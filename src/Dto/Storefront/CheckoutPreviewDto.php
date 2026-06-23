<?php

namespace App\Dto\Storefront;

use JsonSerializable;

final readonly class CheckoutPreviewDto implements JsonSerializable
{
	/**
	 * @param CheckoutLineDto[]  $lines
	 * @param CheckoutIssueDto[] $issues
	 */
	public function __construct(
		private bool $canCreateOrder,
		private array $lines,
		private MoneyDto $subtotal,
		private MoneyDto $discountTotal,
		private MoneyDto $total,
		private array $issues,
		private string $pricingFingerprint,
		private string $expiresAt,
		private ?DeliveryCostDto $delivery = null,
	) {
	}

	public function jsonSerialize(): array
	{
		return [
			'canCreateOrder' => $this->canCreateOrder,
			'lines' => $this->lines,
			'subtotal' => $this->subtotal,
			'discountTotal' => $this->discountTotal,
			'total' => $this->total,
			'issues' => $this->issues,
			'pricingFingerprint' => $this->pricingFingerprint,
			'expiresAt' => $this->expiresAt,
			'delivery' => $this->delivery,
		];
	}
}
