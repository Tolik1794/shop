<?php

namespace App\Repository;

use App\Entity\Store;
use App\Entity\StorefrontOutboxEvent;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StorefrontOutboxEvent>
 */
class StorefrontOutboxEventRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, StorefrontOutboxEvent::class);
	}

	public function maxSequenceForStore(Store $store): ?int
	{
		$value = $this->createQueryBuilder('event')
			->select('MAX(event.id)')
			->where('event.store = :store')
			->setParameter('store', $store)
			->getQuery()
			->getSingleScalarResult();

		return $value !== null ? (int) $value : null;
	}

	/**
	 * Highest outbox sequence per store among events older than the threshold (the events a
	 * prune is about to delete). Used to advance each store's prune watermark before deletion.
	 *
	 * @return array<int, int> storeId => maxSequence
	 */
	public function maxPrunedSeqPerStore(DateTimeImmutable $threshold): array
	{
		$rows = $this->createQueryBuilder('event')
			->select('IDENTITY(event.store) AS storeId', 'MAX(event.id) AS maxSeq')
			->where('event.occurredAt < :threshold')
			->setParameter('threshold', $threshold)
			->groupBy('event.store')
			->getQuery()
			->getArrayResult();

		$result = [];
		foreach ($rows as $row) {
			$result[(int) $row['storeId']] = (int) $row['maxSeq'];
		}

		return $result;
	}

	/**
	 * @return StorefrontOutboxEvent[]
	 */
	public function findAfterForStore(Store $store, int $afterSeq, int $limit): array
	{
		return $this->createQueryBuilder('event')
			->where('event.store = :store')
			->andWhere('event.id > :afterSeq')
			->setParameter('store', $store)
			->setParameter('afterSeq', $afterSeq)
			->orderBy('event.id', 'ASC')
			->setMaxResults($limit)
			->getQuery()
			->getResult();
	}

	public function pruneOlderThan(DateTimeImmutable $threshold): int
	{
		return (int) $this->createQueryBuilder('event')
			->delete()
			->where('event.occurredAt < :threshold')
			->setParameter('threshold', $threshold)
			->getQuery()
			->execute();
	}
}
