<?php

namespace App\Repository;

use App\Entity\Store;
use App\Entity\StorefrontIntegration;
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
}
