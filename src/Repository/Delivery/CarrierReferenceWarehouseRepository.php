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
	 * Cached warehouses/postomats of a carrier city, optionally filtered by name and type.
	 *
	 * The type filter must be applied in SQL (not in PHP after the result is fetched): a large
	 * city has thousands of branches that sort before postomats by name, so filtering after the
	 * row limit would slice every postomat out of the window and show none for that city.
	 *
	 * @return CarrierReferenceWarehouse[]
	 */
	public function findForCity(DeliveryCarrier $carrier, string $cityRef, ?string $query = null, ?string $type = null, int $limit = 50): array
	{
		$qb = $this->createQueryBuilder('warehouse')
			->andWhere('warehouse.carrier = :carrier')
			->andWhere('warehouse.cityRef = :cityRef')
			->setParameter('carrier', $carrier)
			->setParameter('cityRef', $cityRef)
			->orderBy('warehouse.name', 'ASC')
			->setMaxResults($limit);

		if ($type !== null) {
			$qb->andWhere('warehouse.type = :type')
				->setParameter('type', $type);
		}

		if ($query !== null && trim($query) !== '') {
			// Every whitespace-separated token must appear in the name (AND), so the search is
			// case-insensitive and word-order independent: "просвіти 13" == "13 просвіти".
			foreach (preg_split('/\s+/', trim($query)) as $i => $token) {
				if ($token === '') {
					continue;
				}

				$qb->andWhere(sprintf('LOWER(warehouse.name) LIKE :token%d', $i))
					->setParameter(sprintf('token%d', $i), '%' . mb_strtolower($token) . '%');
			}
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

	public function findOneForCarrierAndRef(DeliveryCarrier $carrier, string $ref): ?CarrierReferenceWarehouse
	{
		return $this->createQueryBuilder('warehouse')
			->andWhere('warehouse.carrier = :carrier')
			->andWhere('warehouse.externalRef = :ref')
			->setParameter('carrier', $carrier)
			->setParameter('ref', $ref)
			->setMaxResults(1)
			->getQuery()
			->getOneOrNullResult();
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
