<?php

namespace App\Repository;

use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StorefrontIntegration>
 */
class StorefrontIntegrationRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, StorefrontIntegration::class);
	}

	public function findByStoreQB(Store $store): QueryBuilder
	{
		return $this->createQueryBuilder('integration')
			->where('integration.store = :store')
			->setParameter('store', $store);
	}

	public function findOneForStore(int $id, Store $store): ?StorefrontIntegration
	{
		return $this->findOneBy(['id' => $id, 'store' => $store]);
	}

	public function findOneByPublicId(string $publicId): ?StorefrontIntegration
	{
		return $this->findOneBy(['publicId' => $publicId]);
	}

	/**
	 * Records the last authentication time without bumping the optimistic-lock version.
	 *
	 * A DQL update writes only last_used_at, so it never collides with a concurrent token
	 * rotation. last_used_at is non-business-critical telemetry, so this is intentional.
	 */
	public function touchLastUsedAt(int $id, DateTimeImmutable $now): void
	{
		$this->createQueryBuilder('integration')
			->update()
			->set('integration.lastUsedAt', ':now')
			->where('integration.id = :id')
			->setParameter('now', $now)
			->setParameter('id', $id)
			->getQuery()
			->execute();
	}
}
