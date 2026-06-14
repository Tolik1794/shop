<?php

namespace App\Repository\Delivery;

use App\Entity\Delivery\ShippingDeclaration;
use App\Entity\InventoryDocument;
use App\Entity\Store;
use App\Enum\ShippingDeclarationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ShippingDeclaration>
 *
 * @method ShippingDeclaration|null find($id, $lockMode = null, $lockVersion = null)
 * @method ShippingDeclaration|null findOneBy(array $criteria, array $orderBy = null)
 * @method ShippingDeclaration[]    findAll()
 * @method ShippingDeclaration[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ShippingDeclarationRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, ShippingDeclaration::class);
	}

	/**
	 * The active declaration occupying a shipment document, if any. Used as the
	 * idempotency guard before generating a new declaration.
	 */
	public function findActiveForInventoryDocument(InventoryDocument $document): ?ShippingDeclaration
	{
		return $this->createQueryBuilder('declaration')
			->andWhere('declaration.inventoryDocument = :document')
			->andWhere('declaration.status IN (:activeStatuses)')
			->setParameter('document', $document)
			->setParameter('activeStatuses', ShippingDeclarationStatus::activeStatuses())
			->setMaxResults(1)
			->getQuery()
			->getOneOrNullResult();
	}

	public function findForStoreQB(Store $store): QueryBuilder
	{
		return $this->createQueryBuilder('declaration')
			->innerJoin('declaration.carrier', 'carrier')
			->addSelect('carrier')
			->leftJoin('declaration.inventoryDocument', 'inventoryDocument')
			->addSelect('inventoryDocument')
			->andWhere('declaration.store = :store')
			->setParameter('store', $store)
			->orderBy('declaration.id', 'DESC');
	}

	/**
	 * Declarations whose carrier status may still change and are due for a refresh.
	 *
	 * @return ShippingDeclaration[]
	 */
	public function findTrackable(int $limit = 100): array
	{
		return $this->createQueryBuilder('declaration')
			->andWhere('declaration.status IN (:trackable)')
			->andWhere('declaration.externalNumber IS NOT NULL')
			->setParameter('trackable', [ShippingDeclarationStatus::CREATED, ShippingDeclarationStatus::IN_TRANSIT])
			->orderBy('declaration.lastStatusCheckedAt', 'ASC')
			->setMaxResults($limit)
			->getQuery()
			->getResult();
	}
}
