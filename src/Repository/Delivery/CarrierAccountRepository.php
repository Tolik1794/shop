<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\LegalEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarrierAccount>
 *
 * @method CarrierAccount|null find($id, $lockMode = null, $lockVersion = null)
 * @method CarrierAccount|null findOneBy(array $criteria, array $orderBy = null)
 * @method CarrierAccount[]    findAll()
 * @method CarrierAccount[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CarrierAccountRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, CarrierAccount::class);
	}

	public function findOneForCarrierAndLegalEntity(DeliveryCarrier $carrier, LegalEntity $legalEntity): ?CarrierAccount
	{
		return $this->findOneBy(['carrier' => $carrier, 'legalEntity' => $legalEntity]);
	}

	/**
	 * Any enabled account of a carrier that carries credentials, used to authenticate the
	 * (account-independent) reference-data sync. Prefers the default account.
	 */
	public function findOneWithCredentials(DeliveryCarrier $carrier): ?CarrierAccount
	{
		return $this->createQueryBuilder('account')
			->andWhere('account.carrier = :carrier')
			->andWhere('account.enabled = true')
			->andWhere('account.credentials IS NOT NULL')
			->setParameter('carrier', $carrier)
			->orderBy('account.isDefault', 'DESC')
			->addOrderBy('account.id', 'ASC')
			->setMaxResults(1)
			->getQuery()
			->getOneOrNullResult();
	}

	/** @return CarrierAccount[] */
	public function findForCarrier(DeliveryCarrier $carrier): array
	{
		return $this->createQueryBuilder('account')
			->innerJoin('account.legalEntity', 'legalEntity')
			->addSelect('legalEntity')
			->andWhere('account.carrier = :carrier')
			->setParameter('carrier', $carrier)
			->orderBy('legalEntity.name', 'ASC')
			->getQuery()
			->getResult();
	}
}
