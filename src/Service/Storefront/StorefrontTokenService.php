<?php

namespace App\Service\Storefront;

use App\Entity\StorefrontIntegration;
use DateTimeImmutable;
use RuntimeException;
use SensitiveParameter;

final class StorefrontTokenService
{
	public function generate(?string $publicId = null): StorefrontToken
	{
		$publicId ??= bin2hex(random_bytes(16));
		$secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
		$plaintext = sprintf('sfi_%s_%s', $publicId, $secret);
		$hash = password_hash($secret, PASSWORD_ARGON2ID);

		if (!is_string($hash)) {
			throw new RuntimeException('Unable to hash storefront access token.');
		}

		return new StorefrontToken($publicId, $plaintext, $hash);
	}

	public function matches(StorefrontIntegration $integration, #[SensitiveParameter] string $token, ?DateTimeImmutable $now = null): bool
	{
		$parsed = $this->parse($token);
		if ($parsed === null || $parsed['publicId'] !== $integration->getPublicId() || $integration->isRevoked()) {
			return false;
		}

		if ($integration->getTokenHash() !== null && password_verify($parsed['secret'], $integration->getTokenHash())) {
			return true;
		}

		$now ??= new DateTimeImmutable();

		return $integration->getPreviousTokenHash() !== null
			&& $integration->getPreviousTokenValidUntil() !== null
			&& $integration->getPreviousTokenValidUntil() > $now
			&& password_verify($parsed['secret'], $integration->getPreviousTokenHash());
	}

	/**
	 * @return array{publicId: string, secret: string}|null
	 */
	public function parse(#[SensitiveParameter] string $token): ?array
	{
		if (preg_match('/^sfi_([a-f0-9]{32})_([A-Za-z0-9_-]{43})$/', $token, $matches) !== 1) {
			return null;
		}

		return ['publicId' => $matches[1], 'secret' => $matches[2]];
	}
}
