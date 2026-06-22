<?php

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\Order;
use App\Entity\OrderStatus;
use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Order>
 *
 * @method Order|null find($id, $lockMode = null, $lockVersion = null)
 * @method Order|null findOneBy(array $criteria, array $orderBy = null)
 * @method Order[]    findAll()
 * @method Order[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    public function add(Order $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Order $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

	/**
	 * Orders waiting for stock in a store that contain at least one of the given products. Oldest first so
	 * scarce replenished stock is reserved for earlier orders. Used to re-evaluate availability when stock
	 * arrives (see {@see \App\Service\Order\AwaitingStockReplenishmentService}).
	 *
	 * @param int[] $productIds
	 *
	 * @return Order[]
	 */
	public function findAwaitingStockByProducts(int $storeId, array $productIds): array
	{
		if ($productIds === []) {
			return [];
		}

		return $this->createQueryBuilder('orders')
			->innerJoin('orders.orderEntries', 'orderEntry')
			->andWhere('orders.store = :storeId')
			->andWhere('orders.status = :status')
			->andWhere('orderEntry.product IN (:productIds)')
			->setParameter('storeId', $storeId)
			->setParameter('status', OrderStatus::AWAITING_STOCK)
			->setParameter('productIds', $productIds)
			->groupBy('orders.id')
			->orderBy('orders.id', 'ASC')
			->getQuery()
			->getResult();
	}

	public function findAvailableByStoreQB(Store $store): QueryBuilder
	{
		return $this->createQueryBuilder('orders')
			->leftJoin('orders.customer', 'customer')
			->addSelect('customer')
			->innerJoin('orders.currency', 'currency')
			->addSelect('currency')
			->leftJoin('orders.storefrontIntegration', 'storefrontIntegration')
			->addSelect('storefrontIntegration')
			->leftJoin('orders.orderEntries', 'orderEntry')
			->addSelect('orderEntry')
			->andWhere('orders.store = :store')
			->setParameter('store', $store);
	}

	/**
	 * Storefront customer-account order list, scoped to a store and a single customer (FK only),
	 * newest first. Caller applies keyset pagination on orders.id. Currency is fetch-joined for
	 * money formatting; order entries are intentionally not joined to keep keyset + limit correct
	 * (entry previews are loaded separately via {@see findEntriesPreviewByOrderIds()}).
	 */
	public function createStorefrontCustomerOrdersQB(Store $store, Customer $customer): QueryBuilder
	{
		return $this->createQueryBuilder('orders')
			->innerJoin('orders.currency', 'currency')
			->addSelect('currency')
			->andWhere('orders.store = :store')
			->andWhere('orders.customer = :customer')
			->setParameter('store', $store)
			->setParameter('customer', $customer)
			->orderBy('orders.id', 'DESC');
	}

	/**
	 * Single line preview per order id for the list endpoint, in one query (no N+1). Rows are
	 * ordered so the caller can group by order id and keep the first few entries deterministically.
	 *
	 * @param int[] $orderIds
	 *
	 * @return array<int, array{oid: int, name: string|null}>
	 */
	public function findEntriesPreviewByOrderIds(array $orderIds): array
	{
		if ($orderIds === []) {
			return [];
		}

		return $this->getEntityManager()->createQuery(
			'SELECT IDENTITY(entry.order) AS oid, entry.productNameSnapshot AS name'
			. ' FROM App\Entity\OrderEntry entry'
			. ' WHERE IDENTITY(entry.order) IN (:orderIds)'
			. ' ORDER BY entry.order ASC, entry.id ASC',
		)
			->setParameter('orderIds', $orderIds)
			->getArrayResult();
	}

	/**
	 * Resolves a single order by its public id that belongs to the given customer within the
	 * store (FK only). Returns null for orders of another customer or store, so the controller
	 * can answer 404 without leaking existence.
	 */
	public function findOneStorefrontCustomerOrder(Store $store, Customer $customer, string $orderPublicId): ?Order
	{
		return $this->createQueryBuilder('orders')
			->innerJoin('orders.currency', 'currency')
			->addSelect('currency')
			->leftJoin('orders.orderEntries', 'orderEntry')
			->addSelect('orderEntry')
			->andWhere('orders.store = :store')
			->andWhere('orders.customer = :customer')
			->andWhere('orders.publicId = :orderPublicId')
			->setParameter('store', $store)
			->setParameter('customer', $customer)
			->setParameter('orderPublicId', $orderPublicId)
			->getQuery()
			->getOneOrNullResult();
	}

	/**
	 * Recent orders for a customer, newest first. Used by the quick customer history panel.
	 *
	 * @return Order[]
	 */
	public function findRecentByCustomer(Customer $customer, int $limit = 10): array
	{
		return $this->createQueryBuilder('orders')
			->innerJoin('orders.currency', 'currency')
			->addSelect('currency')
			->andWhere('orders.customer = :customer')
			->setParameter('customer', $customer)
			->orderBy('orders.createdAt', 'DESC')
			->addOrderBy('orders.id', 'DESC')
			->setMaxResults($limit)
			->getQuery()
			->getResult();
	}

	public function getNextNumber(Store $store): string
	{
		$count = (int) $this->createQueryBuilder('orders')
			->select('COUNT(orders.id)')
			->andWhere('orders.store = :store')
			->setParameter('store', $store)
			->getQuery()
			->getSingleScalarResult();

		return sprintf('SO-%d-%06d', $store->getId(), $count + 1);
	}

	public function findOneByIntegrationAndClientOrderId(
		StorefrontIntegration $integration,
		string $clientOrderId,
	): ?Order {
		return $this->findOneBy([
			'storefrontIntegration' => $integration,
			'clientOrderId' => $clientOrderId,
		]);
	}

	public function findOneByIntegrationAndIdempotencyHash(
		StorefrontIntegration $integration,
		string $idempotencyKeyHash,
	): ?Order {
		return $this->findOneBy([
			'storefrontIntegration' => $integration,
			'idempotencyKeyHash' => $idempotencyKeyHash,
		]);
	}

	/**
	 * @return Order[]
	 */
	public function findChoicesByStoreAndSearch(Store $store, string $search, int $limit = 20): array
	{
		return $this->createQueryBuilder('orders')
			->andWhere('orders.store = :store')
			->andWhere('orders.number LIKE :search OR orders.customerNameSnapshot LIKE :search')
			->setParameter('store', $store)
			->setParameter('search', '%' . $search . '%')
			->orderBy('orders.id', 'DESC')
			->setMaxResults($limit)
			->getQuery()
			->getResult();
	}

	public function getIndexPage(Order $order, int $limit = 20): int
	{
		$count = (int) $this->createQueryBuilder('orders')
			->select('COUNT(orders.id)')
			->andWhere('orders.store = :store')
			->andWhere('orders.id >= :id')
			->setParameter('store', $order->getStore())
			->setParameter('id', $order->getId())
			->getQuery()
			->getSingleScalarResult();

		return max(1, (int) ceil($count / $limit));
	}

//    /**
//     * @return Order[] Returns an array of Order objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('o')
//            ->andWhere('o.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('o.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Order
//    {
//        return $this->createQueryBuilder('o')
//            ->andWhere('o.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
