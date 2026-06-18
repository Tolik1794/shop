<?php

namespace App\Service\ExternalApi;

use JsonException;

final class ExternalApiPayloadRedactor
{
	private const string MASK = '[masked]';
	private const array SENSITIVE_KEYS = [
		'api_key',
		'apikey',
		'api-key',
		'api_key_ref',
		'api-key-ref',
		'apikeyref',
		'authorization',
		'bearer',
		'cookie',
		'credentials',
		'credential',
		'counterparty_token',
		'counterparty-token',
		'password',
		'secret',
		'token',
		'x-api-key',
	];

	public function redact(mixed $value): mixed
	{
		if (is_array($value)) {
			$redacted = [];
			foreach ($value as $key => $item) {
				$redacted[$key] = $this->isSensitiveKey((string) $key) ? self::MASK : $this->redact($item);
			}

			return $redacted;
		}
		if (is_string($value) && $this->looksLikeJson($value)) {
			try {
				$decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
				$redacted = $this->redact($decoded);

				return json_encode($redacted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
			} catch (JsonException) {
				return $value;
			}
		}

		return $value;
	}

	private function looksLikeJson(string $value): bool
	{
		$value = ltrim($value);

		return str_starts_with($value, '{') || str_starts_with($value, '[');
	}

	private function isSensitiveKey(string $key): bool
	{
		$normalized = strtolower(str_replace([' ', '_'], ['-', '-'], $key));

		foreach (self::SENSITIVE_KEYS as $sensitiveKey) {
			if ($normalized === $sensitiveKey || str_contains($normalized, $sensitiveKey)) {
				return true;
			}
		}

		return false;
	}
}
