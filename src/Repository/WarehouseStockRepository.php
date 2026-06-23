<?php

namespace App\Repository;

use App\Entity\WarehouseStock;
use App\Entity\Warehouse;
use App\Entity\Product;
use App\Entity\Store;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WarehouseStock>
 *
 * @method WarehouseStock|null find($id, $lockMode = null, $lockVersion = null)
 * @method WarehouseStock|null findOneBy(array $criteria, array $orderBy = null)
 * @method WarehouseStock[]    findAll()
 * @method WarehouseStock[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class WarehouseStockRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WarehouseStock::class);
    }

    public function add(WarehouseStock $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(WarehouseStock $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

	public function findAvailableByWarehouseQB(Warehouse $warehouse): QueryBuilder
	{
		return $this->createQueryBuilder('warehouseStock')
			->innerJoin('warehouseStock.product', 'product')
			->addSelect('product')
			->where('warehouseStock.warehouse = :warehouse')
			->setParameter('warehouse', $warehouse);
	}

	public function existsForProductAndWarehouse(WarehouseStock $warehouseStock): bool
	{
		if (!$warehouseStock->getWarehouse() || !$warehouseStock->getProduct()) {
			return false;
		}

		$qb = $this->createQueryBuilder('warehouseStock')
			->select('COUNT(warehouseStock.id)')
			->andWhere('warehouseStock.warehouse = :warehouse')
			->andWhere('warehouseStock.product = :product')
			->setParameter('warehouse', $warehouseStock->getWarehouse())
			->setParameter('product', $warehouseStock->getProduct());

		if ($warehouseStock->getId()) {
			$qb->andWhere('warehouseStock.id != :id')
				->setParameter('id', $warehouseStock->getId());
		}

		return (int) $qb->getQuery()->getSingleScalarResult() > 0;
	}

	public function findOneByProductAndWarehouse(Product $product, Warehouse $warehouse): ?WarehouseStock
	{
		return $this->findOneBy([
			'product' => $product,
			'warehouse' => $warehouse,
		]);
	}

	/**
	 * Current cost of a product across its store's warehouses: average cost weighted
	 * by on-hand quantity, falling back to the latest non-zero average cost when
	 * nothing is on hand. Null means the cost is unknown.
	 */
	public function getStoreAverageCost(Product $product): ?string
	{
		$store = $product->getStore();

		if ($store === null) {
			return null;
		}

		$row = $this->createQueryBuilder('warehouseStock')
			->select('SUM(warehouseStock.quantityOnHand * warehouseStock.averageCost) AS totalCost')
			->addSelect('SUM(warehouseStock.quantityOnHand) AS totalQuantity')
			->innerJoin('warehouseStock.warehouse', 'warehouse')
			->andWhere('warehouseStock.product = :product')
			->andWhere('warehouse.store = :store')
			->setParameter('product', $product)
			->setParameter('store', $store)
			->getQuery()
			->getSingleResult();

		if ((float) $row['totalQuantity'] > 0) {
			return number_format((float) $row['totalCost'] / (float) $row['totalQuantity'], 4, '.', '');
		}

		$averageCost = $this->createQueryBuilder('warehouseStock')
			->select('warehouseStock.averageCost')
			->innerJoin('warehouseStock.warehouse', 'warehouse')
			->andWhere('warehouseStock.product = :product')
			->andWhere('warehouse.store = :store')
			->andWhere('warehouseStock.averageCost > 0')
			->setParameter('product', $product)
			->setParameter('store', $store)
			->orderBy('warehouseStock.id', 'DESC')
			->setMaxResults(1)
			->getQuery()
			->getOneOrNullResult();

		return $averageCost['averageCost'] ?? null;
	}

	/**
	 * Aggregate available quantity (on hand minus reserved, never negative per row) per
	 * product across the store's warehouses, in a single query.
	 *
	 * @param int[] $productIds
	 *
	 * @return array<int, string> productId => availableQuantity
	 */
	public function findAvailableQuantitiesByStore(Store $store, array $productIds): array
	{
		if ($productIds === []) {
			return [];
		}

		$rows = $this->createQueryBuilder('warehouseStock')
			->select('IDENTITY(warehouseStock.product) AS productId')
			->addSelect('SUM(CASE WHEN warehouseStock.quantityOnHand - warehouseStock.reservedQuantity > 0 THEN warehouseStock.quantityOnHand - warehouseStock.reservedQuantity ELSE 0 END) AS available')
			->innerJoin('warehouseStock.warehouse', 'warehouse')
			->andWhere('warehouse.store = :store')
			->andWhere('warehouseStock.product IN (:productIds)')
			->setParameter('store', $store)
			->setParameter('productIds', array_values($productIds))
			->groupBy('warehouseStock.product')
			->getQuery()
			->getArrayResult();

		$available = [];
		foreach ($rows as $row) {
			$available[(int) $row['productId']] = (string) $row['available'];
		}

		return $available;
	}

	/**
	 * Select one warehouse per product, preferring the greatest currently available
	 * quantity (on hand minus reserved). Warehouse ID provides deterministic tie-breaking.
	 *
	 * @param int[] $productIds
	 *
	 * @return array<int, Warehouse> productId => warehouse
	 */
	public function findPreferredWarehousesByStore(Store $store, array $productIds): array
	{
		if ($productIds === []) {
			return [];
		}

		$stocks = $this->createQueryBuilder('warehouseStock')
			->innerJoin('warehouseStock.warehouse', 'warehouse')
			->addSelect('(warehouseStock.quantityOnHand - warehouseStock.reservedQuantity) AS HIDDEN availableQuantity')
			->andWhere('warehouse.store = :store')
			->andWhere('warehouseStock.product IN (:productIds)')
			->setParameter('store', $store)
			->setParameter('productIds', array_values($productIds))
			->orderBy('availableQuantity', 'DESC')
			->addOrderBy('warehouse.id', 'ASC')
			->getQuery()
			->getResult();

		$warehouses = [];
		foreach ($stocks as $stock) {
			if (!$stock instanceof WarehouseStock) {
				continue;
			}

			$productId = $stock->getProduct()?->getId();
			$warehouse = $stock->getWarehouse();
			if ($productId !== null && $warehouse instanceof Warehouse && !isset($warehouses[$productId])) {
				$warehouses[$productId] = $warehouse;
			}
		}

		return $warehouses;
	}

	public function getIndexPage(WarehouseStock $warehouseStock, int $limit = 20): int
	{
		$product = $warehouseStock->getProduct();

		$count = (int) $this->createQueryBuilder('warehouseStock')
			->select('COUNT(warehouseStock.id)')
			->innerJoin('warehouseStock.product', 'product')
			->andWhere('warehouseStock.warehouse = :warehouse')
			->andWhere('product.name < :productName OR (product.name = :productName AND warehouseStock.id <= :id)')
			->setParameter('warehouse', $warehouseStock->getWarehouse())
			->setParameter('productName', $product?->getName())
			->setParameter('id', $warehouseStock->getId())
			->getQuery()
			->getSingleScalarResult();

		return max(1, (int) ceil($count / $limit));
	}

	/**
	 * @return WarehouseStock[]
	 */
	public function findForReservationReconciliation(?int $storeId = null, ?int $orderId = null): array
	{
		$queryBuilder = $this->createQueryBuilder('warehouseStock')
			->innerJoin('warehouseStock.warehouse', 'warehouse')
			->orderBy('warehouseStock.id', 'ASC');

		if ($storeId !== null) {
			$queryBuilder
				->andWhere('IDENTITY(warehouse.store) = :storeId')
				->setParameter('storeId', $storeId);
		}

		if ($orderId !== null) {
			$queryBuilder
				->distinct()
				->innerJoin('warehouseStock.stockReservations', 'stockReservation')
				->innerJoin('stockReservation.orderEntry', 'orderEntry')
				->andWhere('IDENTITY(orderEntry.order) = :orderId')
				->setParameter('orderId', $orderId);
		}

		return $queryBuilder->getQuery()->getResult();
	}

	/**
	 * @return WarehouseStock[]
	 */
	public function findForMovementReconciliation(?int $storeId = null, ?int $stockId = null): array
	{
		$queryBuilder = $this->createQueryBuilder('warehouseStock')
			->distinct()
			->innerJoin('warehouseStock.warehouse', 'warehouse')
			->innerJoin('warehouseStock.stockMovements', 'stockMovement')
			->orderBy('warehouseStock.id', 'ASC');

		if ($storeId !== null) {
			$queryBuilder
				->andWhere('IDENTITY(warehouse.store) = :storeId')
				->setParameter('storeId', $storeId);
		}

		if ($stockId !== null) {
			$queryBuilder
				->andWhere('warehouseStock.id = :stockId')
				->setParameter('stockId', $stockId);
		}

		return $queryBuilder->getQuery()->getResult();
	}
}
