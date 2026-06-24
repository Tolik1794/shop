<?php

namespace App\Service\Storefront\Checkout;

/**
 * Deterministic, order-independent fingerprint of an authoritative checkout calculation.
 * The preview returns it and order creation (stage 10) recomputes it from the same cart and
 * current pricing to detect drift; identical inputs must yield an identical 64-hex hash.
 */
final class CheckoutFingerprint
{
	/**
	 * @param list<array{productPublicId: string, quantity: string, unitPrice: string, discountAmount: string}> $lines
	 *   each value already in 4-decimal canonical form
	 */
	public function compute(string $currencyCode, array $lines, string $total, ?string $deliveryCost = null): string
	{
		usort($lines, static fn (array $a, array $b): int => strcmp($a['productPublicId'], $b['productPublicId']));

		$canonical = json_encode(
			['currency' => $currencyCode, 'lines' => $lines, 'deliveryCost' => $deliveryCost, 'total' => $total],
			JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
		);

		return hash('sha256', $canonical);
	}
}
