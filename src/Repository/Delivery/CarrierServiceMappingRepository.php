<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierServiceMapping;
use App\Enum\DeliveryAddressType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarrierServiceMapping>
 *
 * @method CarrierServiceMapping|null find($id, $lockMode = null, $lockVersion = null)
 * @method CarrierServiceMapping|null findOneBy(array $criteria, array $orderBy = null)
 * @method CarrierServiceMapping[]    findAll()
 * @method CarrierServiceMapping[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CarrierServiceMappingRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, CarrierServiceMapping::class);
	}

	/** @return CarrierServiceMapping[] */
	public function findForAccount(CarrierAccount $account): array
	{
		return $this->findBy(['account' => $account]);
	}

	public function findOneForAccountAndMethod(CarrierAccount $account, DeliveryAddressType $method): ?CarrierServiceMapping
	{
		return $this->findOneBy(['account' => $account, 'internalMethod' => $method]);
	}
}
