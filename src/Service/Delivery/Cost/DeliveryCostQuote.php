<?php

namespace App\Service\Delivery\Cost;

/**
 * Aggregated result of a delivery cost estimate.
 *
 * {@see successful} is true only when every package was priced and there are no
 * warnings, so a caller may safely persist {@see totalCost}. When some packages
 * could not be priced (missing product weight, no sending point, carrier without
 * pricing, etc.) the estimate is partial: {@see totalCost} holds the sum of the
 * packages that were priced (or null when none were) and {@see warnings} explains
 * what is missing so the UI can tell the user a recalculation is impossible.
 */
final readonly class DeliveryCostQuote
{
	/**
	 * @param PackageQuote[] $packages
	 * @param list<string>   $warnings already-translated, user-facing messages
	 */
	public function __construct(
		public bool $successful,
		public ?string $totalCost,
		public ?string $currencyCode,
		public ?string $codFee = null,
		public array $packages = [],
		public array $warnings = [],
	)
	{
	}

	public function hasWarnings(): bool
	{
		return $this->warnings !== [];
	}
}
