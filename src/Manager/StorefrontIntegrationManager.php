<?php

namespace App\Manager;

use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Entity\User\User;
use App\Enum\StorefrontIntegrationStatus;
use App\Repository\StorefrontIntegrationRepository;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\Storefront\StorefrontCredentials;
use App\Service\Storefront\StorefrontSecretCipher;
use App\Service\Storefront\StorefrontTokenService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;

final class StorefrontIntegrationManager extends AbstractManager
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly StorefrontTokenService $tokenService,
		private readonly StorefrontSecretCipher $secretCipher,
		private readonly ConcurrencyGuard $concurrencyGuard,
		private readonly UserManager $userManager,
	)
	{
	}

	public function create(StorefrontIntegration $integration, Store $store): StorefrontCredentials
	{
		$actor = $this->actor();
		$token = $this->tokenService->generate();
		$webhookSecret = $this->randomSecret();

		$integration
			->setStore($store)
			->setPublicId($token->publicId)
			->setTokenHash($token->hash)
			->setWebhookSecret($this->secretCipher->encrypt($webhookSecret))
			->setCreatedBy($actor)
			->setUpdatedBy($actor)
			->touch();

		$this->save($integration);

		return new StorefrontCredentials($token->plaintext, $webhookSecret);
	}

	public function update(StorefrontIntegration $integration): void
	{
		if ($integration->isRevoked()) {
			throw new RuntimeException('Revoked storefront integration cannot be edited.');
		}

		$integration->setUpdatedBy($this->actor())->touch();
		$this->save($integration);
	}

	public function rotateAccessToken(StorefrontIntegration $integration, ?DateTimeImmutable $now = null): StorefrontCredentials
	{
		$now ??= new DateTimeImmutable();

		return $this->entityManager->wrapInTransaction(function () use ($integration, $now): StorefrontCredentials {
			$this->concurrencyGuard->lock($integration);
			$this->assertNotRevoked($integration);
			$token = $this->tokenService->generate((string) $integration->getPublicId());

			$integration
				->setPreviousTokenHash($integration->getTokenHash())
				->setPreviousTokenValidUntil($now->modify('+24 hours'))
				->setTokenHash($token->hash)
				->setTokenRotatedAt($now)
				->setUpdatedBy($this->actor())
				->touch();
			$this->entityManager->flush();

			return new StorefrontCredentials($token->plaintext);
		});
	}

	public function rotateWebhookSecret(StorefrontIntegration $integration, ?DateTimeImmutable $now = null): StorefrontCredentials
	{
		$now ??= new DateTimeImmutable();

		return $this->entityManager->wrapInTransaction(function () use ($integration, $now): StorefrontCredentials {
			$this->concurrencyGuard->lock($integration);
			$this->assertNotRevoked($integration);
			$secret = $this->randomSecret();

			$integration
				->setWebhookSecret($this->secretCipher->encrypt($secret))
				->setWebhookSecretRotatedAt($now)
				->setUpdatedBy($this->actor())
				->touch();
			$this->entityManager->flush();

			return new StorefrontCredentials('', $secret);
		});
	}

	public function revoke(StorefrontIntegration $integration, ?DateTimeImmutable $now = null): void
	{
		$now ??= new DateTimeImmutable();

		$this->entityManager->wrapInTransaction(function () use ($integration, $now): void {
			$this->concurrencyGuard->lock($integration);
			if ($integration->isRevoked()) {
				return;
			}

			$invalidHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_ARGON2ID);
			if (!is_string($invalidHash)) {
				throw new RuntimeException('Unable to revoke storefront token.');
			}

			$integration
				->setStatus(StorefrontIntegrationStatus::REVOKED)
				->setTokenHash($invalidHash)
				->setPreviousTokenHash(null)
				->setPreviousTokenValidUntil(null)
				->setRevokedAt($now)
				->setUpdatedBy($this->actor())
				->touch();
			$this->entityManager->flush();
		});
	}

	public function getRepository(): StorefrontIntegrationRepository
	{
		return $this->entityManager->getRepository(StorefrontIntegration::class);
	}

	public function getEntityManager(): EntityManagerInterface
	{
		return $this->entityManager;
	}

	private function assertNotRevoked(StorefrontIntegration $integration): void
	{
		if ($integration->isRevoked()) {
			throw new RuntimeException('Revoked storefront integration cannot be changed.');
		}
	}

	private function actor(): ?User
	{
		$user = $this->userManager->getCurrentUser();

		return $user instanceof User ? $user : null;
	}

	private function randomSecret(): string
	{
		return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
	}
}
