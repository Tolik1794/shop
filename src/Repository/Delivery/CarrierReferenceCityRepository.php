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
		// Rank exact name matches first, then name prefix, then name substring, and finally
		// area/district matches, so searching "Харків"/"Київ" surfaces the city itself instead
		// of being buried under alphabetically-earlier settlements that merely contain the term.
		return $this->createQueryBuilder('city')
			->addSelect(
				'CASE'
				. ' WHEN LOWER(city.name) = LOWER(:exact) THEN 0'
				. ' WHEN LOWER(city.name) LIKE LOWER(:prefix) THEN 1'
				. ' WHEN LOWER(city.name) LIKE LOWER(:like) THEN 2'
				. ' ELSE 3'
				. ' END AS HIDDEN relevance'
			)
			->andWhere('city.carrier = :carrier')
			->andWhere('(LOWER(city.name) LIKE LOWER(:like) OR LOWER(city.areaDescription) LIKE LOWER(:like))')
			->setParameter('carrier', $carrier)
			->setParameter('exact', $query)
			->setParameter('prefix', $query . '%')
			->setParameter('like', '%' . $query . '%')
			->orderBy('relevance', 'ASC')
			->addOrderBy('city.name', 'ASC')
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
