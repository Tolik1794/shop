<?php

namespace App\Manager;

use App\Entity\ProductFeed;
use App\Entity\Store;
use App\Entity\User\User;
use App\Enum\ActiveStatusEnum;
use App\Repository\ProductFeedRepository;
use App\Service\Catalog\PublicIdGenerator;
use Doctrine\ORM\EntityManagerInterface;

final class ProductFeedManager extends AbstractManager
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly PublicIdGenerator $publicIdGenerator,
		private readonly UserManager $userManager,
	)
	{
	}

	/** @return string the plaintext URL token, available only at creation time */
	public function create(ProductFeed $feed, Store $store): string
	{
		$actor = $this->actor();
		$token = $this->generateToken();

		$feed
			->setStore($store)
			->setPublicId($this->publicIdGenerator->generate())
			->setTokenHash(self::hashToken($token))
			->setCreatedBy($actor)
			->setUpdatedBy($actor)
			->touch();

		$this->save($feed);

		return $token;
	}

	/** @return string the new plaintext URL token; the previous URL stops working immediately */
	public function rotateToken(ProductFeed $feed): string
	{
		$token = $this->generateToken();

		$feed
			->setTokenHash(self::hashToken($token))
			->setUpdatedBy($this->actor())
			->touch();

		$this->save($feed);

		return $token;
	}

	public function changeStatus(ProductFeed $feed, ActiveStatusEnum $status): void
	{
		$feed
			->setStatus($status)
			->setUpdatedBy($this->actor())
			->touch();

		$this->save($feed);
	}

	public function isValidToken(ProductFeed $feed, string $token): bool
	{
		return hash_equals((string) $feed->getTokenHash(), self::hashToken($token));
	}

	public function getRepository(): ProductFeedRepository
	{
		return $this->entityManager->getRepository(ProductFeed::class);
	}

	public function getEntityManager(): EntityManagerInterface
	{
		return $this->entityManager;
	}

	/** SHA-256 is sufficient here: the token is 256 bits of randomness, not a user-chosen password. */
	private static function hashToken(string $token): string
	{
		return hash('sha256', $token);
	}

	private function generateToken(): string
	{
		return bin2hex(random_bytes(32));
	}

	private function actor(): ?User
	{
		$user = $this->userManager->getCurrentUser();

		return $user instanceof User ? $user : null;
	}
}
