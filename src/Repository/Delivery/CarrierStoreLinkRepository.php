<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierStoreLink;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarrierStoreLink>
 *
 * @method CarrierStoreLink|null find($id, $lockMode = null, $lockVersion = null)
 * @method CarrierStoreLink|null findOneBy(array $criteria, array $orderBy = null)
 * @method CarrierStoreLink[]    findAll()
 * @method CarrierStoreLink[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CarrierStoreLinkRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, CarrierStoreLink::class);
	}

	public function findOneForStoreAndAccount(Store $store, CarrierAccount $account): ?CarrierStoreLink
	{
		return $this->findOneBy(['store' => $store, 'account' => $account]);
	}

	/**
	 * All links (enabled or not) making accounts of a carrier available to a store, with
	 * their accounts and legal entities, for the Connection settings tab.
	 *
	 * @return CarrierStoreLink[]
	 */
	public function findForStoreAndCarrier(Store $store, DeliveryCarrier $carrier): array
	{
		return $this->createQueryBuilder('link')
			->innerJoin('link.account', 'account')
			->addSelect('account')
			->innerJoin('account.legalEntity', 'legalEntity')
			->addSelect('legalEntity')
			->andWhere('link.store = :store')
			->andWhere('account.carrier = :carrier')
			->setParameter('store', $store)
			->setParameter('carrier', $carrier)
			->orderBy('legalEntity.name', 'ASC')
			->getQuery()
			->getResult();
	}

	/**
	 * Distinct active carriers the store has an enabled account for, ordered by name. Used
	 * to offer carriers for declaration generation.
	 *
	 * @return DeliveryCarrier[]
	 */
	public function findEnabledCarriersForStore(Store $store): array
	{
		$links = $this->createQueryBuilder('link')
			->innerJoin('link.account', 'account')
			->addSelect('account')
			->innerJoin('account.carrier', 'carrier')
			->addSelect('carrier')
			->andWhere('link.store = :store')
			->andWhere('link.enabled = true')
			->andWhere('account.enabled = true')
			->andWhere('carrier.active = true')
			->setParameter('store', $store)
			->orderBy('carrier.name', 'ASC')
			->getQuery()
			->getResult();

		$carriers = [];
		foreach ($links as $link) {
			$carrier = $link->getAccount()?->getCarrier();
			if ($carrier !== null) {
				$carriers[$carrier->getId()] = $carrier;
			}
		}

		return array_values($carriers);
	}

	/**
	 * Enabled links making accounts of a carrier available to a store.
	 *
	 * @return CarrierStoreLink[]
	 */
	public function findEnabledForStoreAndCarrier(Store $store, DeliveryCarrier $carrier): array
	{
		return $this->createQueryBuilder('link')
			->innerJoin('link.account', 'account')
			->addSelect('account')
			->andWhere('link.store = :store')
			->andWhere('link.enabled = true')
			->andWhere('account.carrier = :carrier')
			->andWhere('account.enabled = true')
			->setParameter('store', $store)
			->setParameter('carrier', $carrier)
			->getQuery()
			->getResult();
	}
}
