<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DeliveryCarrier>
 *
 * @method DeliveryCarrier|null find($id, $lockMode = null, $lockVersion = null)
 * @method DeliveryCarrier|null findOneBy(array $criteria, array $orderBy = null)
 * @method DeliveryCarrier[]    findAll()
 * @method DeliveryCarrier[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class DeliveryCarrierRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, DeliveryCarrier::class);
	}

	public function findOneByCode(string $code): ?DeliveryCarrier
	{
		return $this->findOneBy(['code' => $code]);
	}

	/**
	 * @return DeliveryCarrier[]
	 */
	public function findActiveOrdered(): array
	{
		return $this->createQueryBuilder('carrier')
			->andWhere('carrier.active = true')
			->orderBy('carrier.name', 'ASC')
			->getQuery()
			->getResult();
	}
}
