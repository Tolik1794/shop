<?php
namespace App\Repository\Delivery;
use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\Store;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
class DispatchLocationCarrierRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry) { parent::__construct($registry, DispatchLocationCarrier::class); }
	public function findEnabled(DispatchLocation $location, StoreDeliveryCarrier $storeCarrier): ?DispatchLocationCarrier
	{
		return $this->findOneBy(['dispatchLocation' => $location, 'storeDeliveryCarrier' => $storeCarrier, 'enabled' => true]);
	}

	/** @return DispatchLocationCarrier[] */
	public function findForStore(Store $store): array
	{
		return $this->createQueryBuilder('mapping')
			->innerJoin('mapping.dispatchLocation', 'location')
			->addSelect('location')
			->leftJoin('location.contactProfile', 'contact')
			->addSelect('contact')
			->innerJoin('mapping.storeDeliveryCarrier', 'storeCarrier')
			->addSelect('storeCarrier')
			->innerJoin('storeCarrier.carrier', 'carrier')
			->addSelect('carrier')
			->andWhere('location.store = :store')
			->setParameter('store', $store)
			->getQuery()
			->getResult();
	}

	/** @return DispatchLocationCarrier[] */
	public function findForStoreCarrier(StoreDeliveryCarrier $storeCarrier): array
	{
		return $this->createQueryBuilder('mapping')
			->innerJoin('mapping.dispatchLocation', 'location')
			->addSelect('location')
			->leftJoin('location.contactProfile', 'contact')
			->addSelect('contact')
			->andWhere('mapping.storeDeliveryCarrier = :storeCarrier')
			->setParameter('storeCarrier', $storeCarrier)
			->orderBy('location.name', 'ASC')
			->getQuery()
			->getResult();
	}
}
