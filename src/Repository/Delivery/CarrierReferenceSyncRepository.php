<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\CarrierReferenceSync;
use App\Entity\Delivery\DeliveryCarrier;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarrierReferenceSync>
 *
 * @method CarrierReferenceSync|null find($id, $lockMode = null, $lockVersion = null)
 * @method CarrierReferenceSync|null findOneBy(array $criteria, array $orderBy = null)
 * @method CarrierReferenceSync[]    findAll()
 * @method CarrierReferenceSync[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CarrierReferenceSyncRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, CarrierReferenceSync::class);
	}

	public function findOneForCarrierAndKind(DeliveryCarrier $carrier, string $kind): ?CarrierReferenceSync
	{
		return $this->findOneBy(['carrier' => $carrier, 'kind' => $kind]);
	}

	/** @return CarrierReferenceSync[] */
	public function findForCarrier(DeliveryCarrier $carrier): array
	{
		return $this->findBy(['carrier' => $carrier]);
	}
}
