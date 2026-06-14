<?php

namespace App\Service\Delivery\Dto;

use DateTimeImmutable;

/**
 * Immutable result of a create/cancel declaration call to a carrier provider.
 * The orchestration layer maps this onto a {@see \App\Entity\Delivery\ShippingDeclaration}.
 */
final readonly class DeliveryDeclarationResult
{
	/**
	 * @param array<string, mixed> $rawResponse
	 */
	private function __construct(
		public bool $successful,
		public ?string $externalNumber = null,
		public ?string $externalId = null,
		public ?string $trackingUrl = null,
		public ?string $cost = null,
		public ?string $currencyCode = null,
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
		string $externalNumber,
		?string $externalId = null,
		?string $trackingUrl = null,
		?string $cost = null,
		?string $currencyCode = null,
		?DateTimeImmutable $estimatedDeliveryDate = null,
		array $rawResponse = [],
	): self
	{
		return new self(
			successful: true,
			externalNumber: $externalNumber,
			externalId: $externalId,
			trackingUrl: $trackingUrl,
			cost: $cost,
			currencyCode: $currencyCode,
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
