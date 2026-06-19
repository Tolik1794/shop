<?php

namespace App\Service\Storefront\Webhook;

use SensitiveParameter;

/**
 * Signs webhook payloads with HMAC-SHA256 over "<timestamp>.<payload>", so the client can
 * verify authenticity and reject replays outside its timestamp window.
 */
final class StorefrontWebhookSigner
{
	public function sign(string $payload, string $timestamp, #[SensitiveParameter] string $secret): string
	{
		return hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
	}
}
