<?php

namespace App\Tests\Service\Storefront;

use App\Entity\StorefrontIntegration;
use App\Enum\StorefrontIntegrationStatus;
use App\Service\Storefront\StorefrontTokenService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class StorefrontTokenServiceTest extends TestCase
{
	public function testGeneratedTokenHasExpectedFormatAndStoresOnlyHash(): void
	{
		$service = new StorefrontTokenService();
		$token = $service->generate();

		self::assertMatchesRegularExpression('/^sfi_[a-f0-9]{32}_[A-Za-z0-9_-]{43}$/', $token->plaintext);
		self::assertStringStartsWith('$argon2id$', $token->hash);
		self::assertStringNotContainsString($token->plaintext, $token->hash);
	}

	public function testCurrentAndPreviousTokensRespectGracePeriod(): void
	{
		$service = new StorefrontTokenService();
		$current = $service->generate();
		$previous = $service->generate($current->publicId);
		$now = new DateTimeImmutable('2026-06-18 12:00:00');

		$integration = (new StorefrontIntegration())
			->setPublicId($current->publicId)
			->setTokenHash($current->hash)
			->setPreviousTokenHash($previous->hash)
			->setPreviousTokenValidUntil($now->modify('+24 hours'))
			->setWebhookSecret('ciphertext');

		self::assertTrue($service->matches($integration, $current->plaintext, $now));
		self::assertTrue($service->matches($integration, $previous->plaintext, $now));
		self::assertFalse($service->matches($integration, $previous->plaintext, $now->modify('+25 hours')));

		$integration->setStatus(StorefrontIntegrationStatus::REVOKED);
		self::assertFalse($service->matches($integration, $current->plaintext, $now));
	}
}
