<?php

namespace App\Exception;

use DateTimeImmutable;
use RuntimeException;

class ExchangeRateNotFoundException extends RuntimeException
{
	public function __construct(
		public readonly string $fromCurrency,
		public readonly string $toCurrency,
		public readonly DateTimeImmutable $date,
	) {
		parent::__construct(sprintf('Exchange rate %s -> %s was not found.', $fromCurrency, $toCurrency));
	}
}
