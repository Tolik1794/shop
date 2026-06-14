<?php

namespace App\Service\Delivery\Dto;

use App\Enum\ShippingDeclarationStatus;
use DateTimeImmutable;

/**
 * Immutable result of a status-tracking call. The provider normalizes the
 * carrier status onto {@see ShippingDeclarationStatus} and may keep the raw
 * carrier status text for display/audit.
 */
final readonly class DeliveryTrackingResult
{
	/**
	 * @param array<string, mixed> $rawResponse
	 */
	private function __construct(
		public bool $successful,
		public ?ShippingDeclarationStatus $status = null,
		public ?string $carrierStatus = null,
		public ?DateTimeImmutable $estimatedDeliveryDate = null,
		public ?string $errorMessage = null,
		public array $rawResponse = [],
	)
	{
	}

	/**
	 * @param array<string, mixed> $rawResponse
	 */
	public static function of(
		ShippingDeclarationStatus $status,
		?string $carrierStatus = null,
		?DateTimeImmutable $estimatedDeliveryDate = null,
		array $rawResponse = [],
	): self
	{
		return new self(
			successful: true,
			status: $status,
			carrierStatus: $carrierStatus,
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
