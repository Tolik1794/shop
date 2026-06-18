<?php

namespace App\Repository;

use App\Entity\ExternalApiRequestLog;
use App\Entity\Store;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ExternalApiRequestLog>
 */
class ExternalApiRequestLogRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, ExternalApiRequestLog::class);
	}

	public function findAvailableByStoreQB(Store $store): QueryBuilder
	{
		return $this->createQueryBuilder('externalApiRequest')
			->leftJoin('externalApiRequest.store', 'store')
			->addSelect('store')
			->andWhere('externalApiRequest.store = :store OR externalApiRequest.store IS NULL')
			->setParameter('store', $store);
	}

	public function findOneAvailableByStore(int $id, Store $store): ?ExternalApiRequestLog
	{
		return $this->findAvailableByStoreQB($store)
			->andWhere('externalApiRequest.id = :id')
			->setParameter('id', $id)
			->getQuery()
			->getOneOrNullResult();
	}
}
