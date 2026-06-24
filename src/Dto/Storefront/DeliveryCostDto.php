<?php

namespace App\Dto\Storefront;

use App\Service\Delivery\Cost\DeliveryCostQuote;
use App\Service\Delivery\Cost\PackageQuote;
use JsonSerializable;

/**
 * Storefront-facing delivery cost block of the checkout preview. {@see available} is true only
 * when every package was priced; otherwise {@see totalCost} may be a partial sum (or null) and
 * {@see warnings} explains why the cost could not be fully calculated. A fully available
 * delivery total is folded into checkout total/fingerprint; COD fee remains informational.
 */
final readonly class DeliveryCostDto implements JsonSerializable
{
	/**
	 * @param list<array{warehouse: string, cost: ?string, error: ?string}> $packages
	 * @param list<string>                                                   $warnings
	 */
	public function __construct(
		private bool $available,
		private ?string $totalCost,
		private ?string $currency,
		private ?string $codFee,
		private array $packages,
		private array $warnings,
	) {
	}

	public static function fromQuote(DeliveryCostQuote $quote): self
	{
		return new self(
			$quote->successful,
			$quote->totalCost,
			$quote->currencyCode,
			$quote->codFee,
			array_map(static fn (PackageQuote $package): array => [
				'warehouse' => $package->warehouseName,
				'cost' => $package->cost,
				'error' => $package->errorMessage,
			], $quote->packages),
			$quote->warnings,
		);
	}

	public function jsonSerialize(): array
	{
		return [
			'available' => $this->available,
			'totalCost' => $this->totalCost,
			'currency' => $this->currency,
			'codFee' => $this->codFee,
			'packages' => $this->packages,
			'warnings' => $this->warnings,
		];
	}
}
