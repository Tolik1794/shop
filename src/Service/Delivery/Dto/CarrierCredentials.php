<?php

namespace App\Service\Delivery\Dto;

use RuntimeException;
use SensitiveParameter;

/**
 * Decrypted carrier credentials passed to a provider only for the duration of
 * an API call. Never persisted; the persisted form is the encrypted blob on
 * {@see \App\Entity\Delivery\StoreDeliveryCarrier::$credentials}.
 */
final readonly class CarrierCredentials
{
	/**
	 * @param array<string, mixed> $values
	 */
	public function __construct(
		#[SensitiveParameter]
		private array $values,
	)
	{
	}

	public function get(string $key, ?string $default = null): ?string
	{
		$value = $this->values[$key] ?? $default;

		return $value === null ? null : (string) $value;
	}

	public function require(string $key): string
	{
		$value = $this->values[$key] ?? null;

		if ($value === null || $value === '') {
			throw new RuntimeException(sprintf('Missing required carrier credential "%s".', $key));
		}

		return (string) $value;
	}

	public function has(string $key): bool
	{
		return isset($this->values[$key]) && $this->values[$key] !== '';
	}
}
