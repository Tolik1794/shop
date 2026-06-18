<?php

namespace App\Tests\Manager;

use App\Entity\StorefrontIntegration;
use App\Enum\StorefrontIntegrationStatus;
use App\Manager\StorefrontIntegrationManager;
use App\Manager\UserManager;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\Storefront\StorefrontSecretCipher;
use App\Service\Storefront\StorefrontTokenService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class StorefrontIntegrationManagerTest extends TestCase
{
	public function testRotateKeepsPreviousTokenForTwentyFourHours(): void
	{
		$entityManager = $this->entityManager();
		$guard = $this->createMock(ConcurrencyGuard::class);
		$manager = $this->manager($entityManager, $guard);
		$tokens = new StorefrontTokenService();
		$initial = $tokens->generate();
		$now = new DateTimeImmutable('2026-06-18 12:00:00');
		$integration = (new StorefrontIntegration())
			->setPublicId($initial->publicId)
			->setTokenHash($initial->hash)
			->setWebhookSecret('encrypted');

		$credentials = $manager->rotateAccessToken($integration, $now);

		self::assertSame($initial->hash, $integration->getPreviousTokenHash());
		self::assertEquals($now->modify('+24 hours'), $integration->getPreviousTokenValidUntil());
		self::assertTrue($tokens->matches($integration, $credentials->accessToken, $now));
		self::assertTrue($tokens->matches($integration, $initial->plaintext, $now));
		self::assertFalse($tokens->matches($integration, $initial->plaintext, $now->modify('+25 hours')));
	}

	public function testRevokeIsTerminalAndInvalidatesPreviousToken(): void
	{
		$entityManager = $this->entityManager();
		$manager = $this->manager($entityManager, $this->createMock(ConcurrencyGuard::class));
		$tokens = new StorefrontTokenService();
		$current = $tokens->generate();
		$previous = $tokens->generate($current->publicId);
		$integration = (new StorefrontIntegration())
			->setPublicId($current->publicId)
			->setTokenHash($current->hash)
			->setPreviousTokenHash($previous->hash)
			->setPreviousTokenValidUntil(new DateTimeImmutable('+24 hours'))
			->setWebhookSecret('encrypted');

		$manager->revoke($integration);

		self::assertSame(StorefrontIntegrationStatus::REVOKED, $integration->getStatus());
		self::assertNull($integration->getPreviousTokenHash());
		self::assertNull($integration->getPreviousTokenValidUntil());
		self::assertFalse($tokens->matches($integration, $current->plaintext));
		self::assertFalse($tokens->matches($integration, $previous->plaintext));
	}

	private function manager(EntityManagerInterface $entityManager, ConcurrencyGuard $guard): StorefrontIntegrationManager
	{
		$userManager = $this->createMock(UserManager::class);
		$userManager->method('getCurrentUser')->willReturn(null);

		return new StorefrontIntegrationManager(
			$entityManager,
			new StorefrontTokenService(),
			new StorefrontSecretCipher('test-secret'),
			$guard,
			$userManager,
		);
	}

	private function entityManager(): EntityManagerInterface
	{
		$entityManager = $this->createMock(EntityManagerInterface::class);
		$entityManager->method('wrapInTransaction')->willReturnCallback(
			static fn (callable $callback): mixed => $callback(),
		);

		return $entityManager;
	}
}
