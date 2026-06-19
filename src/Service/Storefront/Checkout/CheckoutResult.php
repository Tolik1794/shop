<?php

namespace App\Service\Storefront\Checkout;

use App\Dto\Storefront\CheckoutIssueDto;
use App\Dto\Storefront\CheckoutLineDto;
use App\Dto\Storefront\MoneyDto;

/**
 * Outcome of an authoritative checkout calculation, reused by the preview endpoint (stage 9)
 * and order creation (stage 10, for fingerprint re-validation).
 */
final readonly class CheckoutResult
{
	/**
	 * @param CheckoutLineDto[]  $lines
	 * @param CheckoutIssueDto[] $issues
	 */
	public function __construct(
		public bool $canCreateOrder,
		public array $lines,
		public MoneyDto $subtotal,
		public MoneyDto $discountTotal,
		public MoneyDto $total,
		public array $issues,
		public string $pricingFingerprint,
	) {
	}
}
