<?php

namespace App\Service\Delivery\Dto;

use DateTimeImmutable;

/**
 * Immutable result of a carrier price estimate for a shipment. The estimated delivery
 * date is included when the carrier returns it alongside the price.
 */
final readonly class PriceResult
{
	/**
	 * @param array<string, mixed> $rawResponse
	 */
	private function __construct(
		public bool $successful,
		public ?string $cost = null,
		public ?string $currencyCode = null,
		public ?string $codFee = null,
		public ?DateTimeImmutable $estimatedDeliveryDate = null,
		public ?string $errorMessage = null,
		public array $rawResponse = [],
	)
	{
	}

	/**
	 * @param array<string, mixed> $rawResponse
	 */
	public static function success(
		string $cost,
		?string $currencyCode = null,
		?string $codFee = null,
		?DateTimeImmutable $estimatedDeliveryDate = null,
		array $rawResponse = [],
	): self
	{
		return new self(
			successful: true,
			cost: $cost,
			currencyCode: $currencyCode,
			codFee: $codFee,
			estimatedDeliveryDate: $estimatedDeliveryDate,
			rawResponse: $rawResponse,
		);
	}

	/**
	 * @param array<string, mixed> $rawResponse
	 */
	public static function failure(string $errorMessage, array $rawResponse = []): self
	{
		return new self(successful: false, errorMessage: $errorMessage, rawResponse: $rawResponse);
	}
}
