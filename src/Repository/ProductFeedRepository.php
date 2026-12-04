<?php

namespace App\Repository;

use App\Entity\ProductFeed;
use App\Entity\Store;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProductFeed>
 */
class ProductFeedRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, ProductFeed::class);
	}

	/**
	 * @return ProductFeed[]
	 */
	public function findByStore(Store $store): array
	{
		return $this->findBy(['store' => $store], ['name' => 'ASC', 'id' => 'ASC']);
	}

	public function findOneByPublicId(string $publicId): ?ProductFeed
	{
		return $this->findOneBy(['publicId' => $publicId]);
	}

	/**
	 * Records the fetch time at most once per minute, so a marketplace polling the feed
	 * does not turn every read into a write.
	 */
	public function touchLastFetchedAt(int $id, DateTimeImmutable $now): void
	{
		$this->createQueryBuilder('feed')
			->update()
			->set('feed.lastFetchedAt', ':now')
			->where('feed.id = :id')
			->andWhere('feed.lastFetchedAt IS NULL OR feed.lastFetchedAt < :threshold')
			->setParameter('now', $now)
			->setParameter('threshold', $now->modify('-60 seconds'))
			->setParameter('id', $id)
			->getQuery()
			->execute();
	}
}
