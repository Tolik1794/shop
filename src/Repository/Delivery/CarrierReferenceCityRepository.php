<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\CarrierReferenceCity;
use App\Entity\Delivery\DeliveryCarrier;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarrierReferenceCity>
 *
 * @method CarrierReferenceCity|null find($id, $lockMode = null, $lockVersion = null)
 * @method CarrierReferenceCity|null findOneBy(array $criteria, array $orderBy = null)
 * @method CarrierReferenceCity[]    findAll()
 * @method CarrierReferenceCity[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CarrierReferenceCityRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, CarrierReferenceCity::class);
	}

	/**
	 * Cached cities of a carrier matching the query (name prefix/substring).
	 *
	 * @return CarrierReferenceCity[]
	 */
	public function searchByName(DeliveryCarrier $carrier, string $query, int $limit = 30): array
	{
		return $this->createQueryBuilder('city')
			->andWhere('city.carrier = :carrier')
			->andWhere('LOWER(city.name) LIKE LOWER(:query)')
			->setParameter('carrier', $carrier)
			->setParameter('query', '%' . $query . '%')
			->orderBy('city.name', 'ASC')
			->setMaxResults($limit)
			->getQuery()
			->getResult();
	}

	public function countForCarrier(DeliveryCarrier $carrier): int
	{
		return (int) $this->createQueryBuilder('city')
			->select('COUNT(city.id)')
			->andWhere('city.carrier = :carrier')
			->setParameter('carrier', $carrier)
			->getQuery()
			->getSingleScalarResult();
	}

	public function findOneForCarrierAndRef(DeliveryCarrier $carrier, string $ref): ?CarrierReferenceCity
	{
		return $this->createQueryBuilder('city')
			->andWhere('city.carrier = :carrier')
			->andWhere('city.externalRef = :ref')
			->setParameter('carrier', $carrier)
			->setParameter('ref', $ref)
			->setMaxResults(1)
			->getQuery()
			->getOneOrNullResult();
	}

	public function deleteForCarrier(DeliveryCarrier $carrier): void
	{
		$this->createQueryBuilder('city')
			->delete()
			->andWhere('city.carrier = :carrier')
			->setParameter('carrier', $carrier)
			->getQuery()
			->execute();
	}
}
