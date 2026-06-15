<?php

namespace App\Service\Delivery\Dto;

/**
 * Immutable result of creating a scan sheet / register (реєстр) at a carrier: a grouping
 * document for a batch of waybills. {@see externalNumber}/{@see externalRef} identify the
 * created register for printing and later operations.
 */
final readonly class ScanSheetResult
{
	/**
	 * @param string[]             $assignedNumbers waybill numbers accepted into the register
	 * @param array<string, mixed> $rawResponse
	 */
	private function __construct(
		public bool $successful,
		public ?string $externalNumber = null,
		public ?string $externalRef = null,
		public array $assignedNumbers = [],
		public ?string $errorMessage = null,
		public array $rawResponse = [],
	)
	{
	}

	/**
	 * @param string[]             $assignedNumbers
	 * @param array<string, mixed> $rawResponse
	 */
	public static function success(
		string $externalNumber,
		?string $externalRef = null,
		array $assignedNumbers = [],
		array $rawResponse = [],
	): self
	{
		return new self(
			successful: true,
			externalNumber: $externalNumber,
			externalRef: $externalRef,
			assignedNumbers: $assignedNumbers,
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
