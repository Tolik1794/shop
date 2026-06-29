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
		'signature',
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
		if (is_string($value)) {
			return $this->redactText($value);
		}

		return $value;
	}

	private function redactText(string $value): string
	{
		$value = preg_replace(
			'~(<([a-z0-9_-]*(?:api[_-]?key|token|password|secret)[a-z0-9_-]*)>)[^<]*(</\2>)~i',
			'$1' . self::MASK . '$3',
			$value,
		) ?? $value;

		return preg_replace(
			'~([a-z0-9_-]*(?:api[_-]?key|token|password|secret)[a-z0-9_-]*)(\s*[:=]\s*)([^&\s,;]+)~i',
			'$1$2' . self::MASK,
			$value,
		) ?? $value;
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
