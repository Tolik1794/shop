<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\Store;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StoreDeliveryCarrier>
 *
 * @method StoreDeliveryCarrier|null find($id, $lockMode = null, $lockVersion = null)
 * @method StoreDeliveryCarrier|null findOneBy(array $criteria, array $orderBy = null)
 * @method StoreDeliveryCarrier[]    findAll()
 * @method StoreDeliveryCarrier[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class StoreDeliveryCarrierRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, StoreDeliveryCarrier::class);
	}

	public function findOneForStoreAndCarrier(Store $store, DeliveryCarrier $carrier): ?StoreDeliveryCarrier
	{
		return $this->findOneBy(['store' => $store, 'carrier' => $carrier]);
	}

	/** @return StoreDeliveryCarrier[] */
	public function findForStore(Store $store): array
	{
		return $this->createQueryBuilder('storeCarrier')
			->innerJoin('storeCarrier.carrier', 'carrier')
			->addSelect('carrier')
			->andWhere('storeCarrier.store = :store')
			->setParameter('store', $store)
			->orderBy('carrier.name', 'ASC')
			->getQuery()
			->getResult();
	}

	/**
	 * Enabled carriers for a store, ready to be offered for declaration generation.
	 *
	 * @return StoreDeliveryCarrier[]
	 */
	public function findEnabledForStore(Store $store): array
	{
		return $this->createQueryBuilder('storeCarrier')
			->innerJoin('storeCarrier.carrier', 'carrier')
			->addSelect('carrier')
			->andWhere('storeCarrier.store = :store')
			->andWhere('storeCarrier.enabled = true')
			->andWhere('carrier.active = true')
			->setParameter('store', $store)
			->orderBy('carrier.name', 'ASC')
			->getQuery()
			->getResult();
	}
}
