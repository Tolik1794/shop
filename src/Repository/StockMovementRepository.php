<?php

namespace App\Repository;

use App\Entity\OrderEntry;
use App\Entity\StockMovement;
use App\Entity\WarehouseStock;
use App\Enum\InventoryDirection;
use App\Enum\InventoryDocumentStatus;
use App\Enum\InventoryDocumentType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockMovement>
 *
 * @method StockMovement|null find($id, $lockMode = null, $lockVersion = null)
 * @method StockMovement|null findOneBy(array $criteria, array $orderBy = null)
 * @method StockMovement[]    findAll()
 * @method StockMovement[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class StockMovementRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, StockMovement::class);
	}

	/**
	 * @return array{quantity: string|null, totalCost: string|null}
	 */
	public function getPostedShipmentCostTotals(OrderEntry $entry): array
	{
		return $this->createQueryBuilder('movement')
			->select('SUM(ABS(movement.quantityChange)) AS quantity')
			->addSelect('SUM(ABS(movement.quantityChange) * movement.unitCost) AS totalCost')
			->innerJoin('movement.inventoryDocumentLine', 'line')
			->innerJoin('line.inventoryDocument', 'document')
			->andWhere('line.orderEntry = :entry')
			->andWhere('line.direction = :direction')
			->andWhere('document.type = :type')
			->andWhere('document.status = :status')
			->andWhere('movement.quantityChange < 0')
			->setParameter('entry', $entry)
			->setParameter('direction', InventoryDirection::OUT)
			->setParameter('type', InventoryDocumentType::SALE_SHIPMENT)
			->setParameter('status', InventoryDocumentStatus::POSTED)
			->getQuery()
			->getSingleResult();
	}

	/**
	 * @return StockMovement[]
	 */
	public function findByWarehouseStockInPostingOrder(WarehouseStock $warehouseStock): array
	{
		return $this->createQueryBuilder('stockMovement')
			->andWhere('stockMovement.warehouseStock = :warehouseStock')
			->setParameter('warehouseStock', $warehouseStock)
			->orderBy('stockMovement.createdAt', 'ASC')
			->addOrderBy('stockMovement.id', 'ASC')
			->getQuery()
			->getResult();
	}
}
