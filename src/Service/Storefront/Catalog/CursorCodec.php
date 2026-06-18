<?php

namespace App\Service\Storefront\Catalog;

/**
 * Opaque cursor codec for storefront pagination. The client must treat cursors as opaque;
 * internally a cursor is the base64url of a compact JSON payload (e.g. a keyset position).
 */
final class CursorCodec
{
	/**
	 * @param array<string, int|string> $payload
	 */
	public function encode(array $payload): string
	{
		$json = json_encode($payload, JSON_THROW_ON_ERROR);

		return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
	}

	/**
	 * @return array<string, int|string>|null null when the token is malformed
	 */
	public function decode(string $cursor): ?array
	{
		$decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
		if ($decoded === false) {
			return null;
		}

		try {
			$payload = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return null;
		}

		return is_array($payload) ? $payload : null;
	}
}
