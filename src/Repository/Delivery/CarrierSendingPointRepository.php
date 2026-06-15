<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierSendingPoint;
use App\Entity\Warehouse;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarrierSendingPoint>
 *
 * @method CarrierSendingPoint|null find($id, $lockMode = null, $lockVersion = null)
 * @method CarrierSendingPoint|null findOneBy(array $criteria, array $orderBy = null)
 * @method CarrierSendingPoint[]    findAll()
 * @method CarrierSendingPoint[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CarrierSendingPointRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, CarrierSendingPoint::class);
	}

	public function findOneForAccountAndWarehouse(CarrierAccount $account, Warehouse $warehouse): ?CarrierSendingPoint
	{
		return $this->findOneBy(['account' => $account, 'warehouse' => $warehouse]);
	}

	/**
	 * Enabled sending point of a warehouse for a given account; the resolver requires
	 * exactly one to build a sender for the waybill.
	 */
	public function findEnabledForAccountAndWarehouse(CarrierAccount $account, Warehouse $warehouse): ?CarrierSendingPoint
	{
		return $this->findOneBy(['account' => $account, 'warehouse' => $warehouse, 'enabled' => true]);
	}

	/** @return CarrierSendingPoint[] */
	public function findForAccount(CarrierAccount $account): array
	{
		return $this->createQueryBuilder('point')
			->innerJoin('point.warehouse', 'warehouse')
			->addSelect('warehouse')
			->andWhere('point.account = :account')
			->setParameter('account', $account)
			->orderBy('warehouse.name', 'ASC')
			->getQuery()
			->getResult();
	}
}
