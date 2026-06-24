<?php

namespace App\Service\Delivery\Cost;

use DateTimeImmutable;

/**
 * Per-package result of a delivery cost estimate: either a carrier price (with the
 * optional estimated delivery date) or an error message explaining why this package
 * from {@see warehouseName} could not be priced.
 */
final readonly class PackageQuote
{
	public function __construct(
		public string $warehouseName,
		public ?string $cost = null,
		public ?string $currencyCode = null,
		public ?string $codFee = null,
		public ?DateTimeImmutable $estimatedDeliveryDate = null,
		public ?string $errorMessage = null,
	)
	{
	}

	public function isPriced(): bool
	{
		return $this->cost !== null;
	}
}
