<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\CarrierReferenceWarehouse;
use App\Entity\Delivery\DeliveryCarrier;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarrierReferenceWarehouse>
 *
 * @method CarrierReferenceWarehouse|null find($id, $lockMode = null, $lockVersion = null)
 * @method CarrierReferenceWarehouse|null findOneBy(array $criteria, array $orderBy = null)
 * @method CarrierReferenceWarehouse[]    findAll()
 * @method CarrierReferenceWarehouse[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CarrierReferenceWarehouseRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, CarrierReferenceWarehouse::class);
	}

	/**
	 * Cached warehouses/postomats of a carrier city, optionally filtered by name.
	 *
	 * @return CarrierReferenceWarehouse[]
	 */
	public function findForCity(DeliveryCarrier $carrier, string $cityRef, ?string $query = null, int $limit = 50): array
	{
		$qb = $this->createQueryBuilder('warehouse')
			->andWhere('warehouse.carrier = :carrier')
			->andWhere('warehouse.cityRef = :cityRef')
			->setParameter('carrier', $carrier)
			->setParameter('cityRef', $cityRef)
			->orderBy('warehouse.name', 'ASC')
			->setMaxResults($limit);

		if ($query !== null && $query !== '') {
			$qb->andWhere('LOWER(warehouse.name) LIKE LOWER(:query)')
				->setParameter('query', '%' . $query . '%');
		}

		return $qb->getQuery()->getResult();
	}

	public function countForCarrier(DeliveryCarrier $carrier): int
	{
		return (int) $this->createQueryBuilder('warehouse')
			->select('COUNT(warehouse.id)')
			->andWhere('warehouse.carrier = :carrier')
			->setParameter('carrier', $carrier)
			->getQuery()
			->getSingleScalarResult();
	}

	public function deleteForCarrier(DeliveryCarrier $carrier): void
	{
		$this->createQueryBuilder('warehouse')
			->delete()
			->andWhere('warehouse.carrier = :carrier')
			->setParameter('carrier', $carrier)
			->getQuery()
			->execute();
	}
}
