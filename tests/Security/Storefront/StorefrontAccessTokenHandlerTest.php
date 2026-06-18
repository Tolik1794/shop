<?php

namespace App\Tests\Security\Storefront;

use App\Entity\StorefrontIntegration;
use App\Enum\StorefrontIntegrationStatus;
use App\Repository\StorefrontIntegrationRepository;
use App\Security\Storefront\StorefrontAccessTokenHandler;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\Storefront\StorefrontToken;
use App\Service\Storefront\StorefrontTokenService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

class StorefrontAccessTokenHandlerTest extends TestCase
{
	public function testMalformedTokenIsRejected(): void
	{
		$handler = $this->handler($this->repository(null));

		$this->expectException(BadCredentialsException::class);
		$handler->getUserBadgeFrom('not-a-storefront-token');
	}

	public function testUnknownIntegrationIsRejected(): void
	{
		$token = (new StorefrontTokenService())->generate();
		$handler = $this->handler($this->repository(null));

		$this->expectException(BadCredentialsException::class);
		$handler->getUserBadgeFrom($token->plaintext);
	}

	public function testValidActiveTokenResolvesIntegration(): void
	{
		$token = (new StorefrontTokenService())->generate();
		$integration = $this->integration($token);
		$handler = $this->handler($this->repository($integration));

		$badge = $handler->getUserBadgeFrom($token->plaintext);
		$user = $badge->getUser();

		self::assertInstanceOf(StorefrontApiUser::class, $user);
		self::assertSame($token->publicId, $user->getPublicId());
		self::assertContains(StorefrontApiUser::ROLE_STOREFRONT_ACTIVE, $user->getRoles());
	}

	public function testRevokedIntegrationIsRejected(): void
	{
		$token = (new StorefrontTokenService())->generate();
		$integration = $this->integration($token)->setStatus(StorefrontIntegrationStatus::REVOKED);
		$handler = $this->handler($this->repository($integration));

		$this->expectException(BadCredentialsException::class);
		$handler->getUserBadgeFrom($token->plaintext);
	}

	public function testExpiredPreviousTokenIsRejected(): void
	{
		$tokens = new StorefrontTokenService();
		$current = $tokens->generate();
		$previous = $tokens->generate($current->publicId);
		$integration = $this->integration($current)
			->setPreviousTokenHash($previous->hash)
			->setPreviousTokenValidUntil(new DateTimeImmutable('-1 hour'));
		$handler = $this->handler($this->repository($integration));

		$this->expectException(BadCredentialsException::class);
		$handler->getUserBadgeFrom($previous->plaintext);
	}

	public function testPreviousTokenWithinGraceIsAccepted(): void
	{
		$tokens = new StorefrontTokenService();
		$current = $tokens->generate();
		$previous = $tokens->generate($current->publicId);
		$integration = $this->integration($current)
			->setPreviousTokenHash($previous->hash)
			->setPreviousTokenValidUntil(new DateTimeImmutable('+1 hour'));
		$handler = $this->handler($this->repository($integration));

		$badge = $handler->getUserBadgeFrom($previous->plaintext);

		self::assertInstanceOf(StorefrontApiUser::class, $badge->getUser());
	}

	private function integration(StorefrontToken $token): StorefrontIntegration
	{
		return (new StorefrontIntegration())
			->setPublicId($token->publicId)
			->setTokenHash($token->hash)
			->setWebhookSecret('encrypted');
	}

	private function repository(?StorefrontIntegration $integration): StorefrontIntegrationRepository
	{
		$repository = $this->createMock(StorefrontIntegrationRepository::class);
		$repository->method('findOneByPublicId')->willReturn($integration);

		return $repository;
	}

	private function handler(StorefrontIntegrationRepository $repository): StorefrontAccessTokenHandler
	{
		return new StorefrontAccessTokenHandler($repository, new StorefrontTokenService());
	}
}
