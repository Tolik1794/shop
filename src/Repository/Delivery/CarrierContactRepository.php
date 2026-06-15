<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierContact;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarrierContact>
 *
 * @method CarrierContact|null find($id, $lockMode = null, $lockVersion = null)
 * @method CarrierContact|null findOneBy(array $criteria, array $orderBy = null)
 * @method CarrierContact[]    findAll()
 * @method CarrierContact[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CarrierContactRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, CarrierContact::class);
	}

	/** @return CarrierContact[] */
	public function findForAccount(CarrierAccount $account): array
	{
		return $this->findBy(['account' => $account], ['name' => 'ASC']);
	}
}
