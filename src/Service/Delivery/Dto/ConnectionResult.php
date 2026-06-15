<?php

namespace App\Service\Delivery\Dto;

/**
 * Immutable result of a carrier connection test (credential validity check). Carries a
 * human-readable message for the settings UI; never exposes the credentials themselves.
 */
final readonly class ConnectionResult
{
	/**
	 * @param array<string, mixed> $rawResponse
	 */
	private function __construct(
		public bool $successful,
		public ?string $message = null,
		public array $rawResponse = [],
	)
	{
	}

	/**
	 * @param array<string, mixed> $rawResponse
	 */
	public static function success(?string $message = null, array $rawResponse = []): self
	{
		return new self(successful: true, message: $message, rawResponse: $rawResponse);
	}

	/**
	 * @param array<string, mixed> $rawResponse
	 */
	public static function failure(string $message, array $rawResponse = []): self
	{
		return new self(successful: false, message: $message, rawResponse: $rawResponse);
	}
}
