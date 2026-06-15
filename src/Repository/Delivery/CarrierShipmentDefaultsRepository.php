<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierSendingPoint;
use App\Entity\Delivery\CarrierShipmentDefaults;
use App\Entity\Delivery\CarrierStoreLink;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarrierShipmentDefaults>
 *
 * @method CarrierShipmentDefaults|null find($id, $lockMode = null, $lockVersion = null)
 * @method CarrierShipmentDefaults|null findOneBy(array $criteria, array $orderBy = null)
 * @method CarrierShipmentDefaults[]    findAll()
 * @method CarrierShipmentDefaults[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CarrierShipmentDefaultsRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, CarrierShipmentDefaults::class);
	}

	public function findForAccount(CarrierAccount $account): ?CarrierShipmentDefaults
	{
		return $this->findOneBy(['account' => $account]);
	}

	public function findForSendingPoint(CarrierSendingPoint $sendingPoint): ?CarrierShipmentDefaults
	{
		return $this->findOneBy(['sendingPoint' => $sendingPoint]);
	}

	public function findForStoreLink(CarrierStoreLink $storeLink): ?CarrierShipmentDefaults
	{
		return $this->findOneBy(['storeLink' => $storeLink]);
	}
}
