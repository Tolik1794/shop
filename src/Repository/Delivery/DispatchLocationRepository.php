<?php
namespace App\Repository\Delivery;
use App\Entity\Delivery\DispatchLocation;
use App\Entity\Store;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
class DispatchLocationRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry) { parent::__construct($registry, DispatchLocation::class); }

	/** @return DispatchLocation[] */
	public function findForDeliveryIndex(Store $store): array
	{
		return $this->createQueryBuilder('location')
			->leftJoin('location.contactProfile', 'contact')
			->addSelect('contact')
			->andWhere('location.store = :store')
			->setParameter('store', $store)
			->orderBy('location.name', 'ASC')
			->getQuery()
			->getResult();
	}
}
