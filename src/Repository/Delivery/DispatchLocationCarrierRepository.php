<?php
namespace App\Repository\Delivery;
use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\StoreDeliveryCarrier;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
class DispatchLocationCarrierRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry) { parent::__construct($registry, DispatchLocationCarrier::class); }
	public function findEnabled(DispatchLocation $location, StoreDeliveryCarrier $storeCarrier): ?DispatchLocationCarrier
	{
		return $this->findOneBy(['dispatchLocation' => $location, 'storeDeliveryCarrier' => $storeCarrier, 'enabled' => true]);
	}
}
