<?php

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Store;
use App\Enum\ActiveStatusEnum;
use App\Tools\RepositoryHelperTrait;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\Query\ResultSetMapping;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Category>
 *
 * @method Category|null find($id, $lockMode = null, $lockVersion = null)
 * @method Category|null findOneBy(array $criteria, array $orderBy = null)
 * @method Category[]    findAll()
 * @method Category[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CategoryRepository extends ServiceEntityRepository
{
	use RepositoryHelperTrait;

	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, Category::class);
	}

	/**
	 * Store-scoped query for the public storefront: active, non-deleted categories with the
	 * parent fetch-joined (for parentPublicId) and ordered by id for keyset pagination.
	 */
	public function createStorefrontListQB(Store $store): QueryBuilder
	{
		return $this->createQueryBuilder('category')
			->addSelect('parent')
			->leftJoin('category.parent', 'parent')
			->where('category.store = :store')
			->andWhere('category.deletedAt IS NULL')
			->andWhere('category.status = :activeStatus')
			->setParameter('store', $store)
			->setParameter('activeStatus', ActiveStatusEnum::ACTIVE)
			->orderBy('category.id', 'ASC');
	}

	/**
	 * @return Category[]
	 */
	public function findAllStorefront(Store $store): array
	{
		return $this->createStorefrontListQB($store)->getQuery()->getResult();
	}

	public function findOneStorefront(Store $store, string $publicId): ?Category
	{
		return $this->createStorefrontListQB($store)
			->andWhere('category.publicId = :publicId')
			->setParameter('publicId', $publicId)
			->getQuery()
			->getOneOrNullResult();
	}

	/**
	 * @param string[] $publicIds
	 *
	 * @return Category[]
	 */
	public function findStorefrontByPublicIds(Store $store, array $publicIds): array
	{
		if ($publicIds === []) {
			return [];
		}

		return $this->createStorefrontListQB($store)
			->andWhere('category.publicId IN (:publicIds)')
			->setParameter('publicIds', array_values($publicIds))
			->getQuery()
			->getResult();
	}

	public function add(Category $entity, bool $flush = false): void
	{
		$this->getEntityManager()->persist($entity);

		if ($flush) {
			$this->getEntityManager()->flush();
		}
	}

	public function remove(Category $entity, bool $flush = false): void
	{
		$this->getEntityManager()->remove($entity);

		if ($flush) {
			$this->getEntityManager()->flush();
		}
	}

	/**
	 * @tag recursive_query
	 */
	public function findAvailableCategories(Store $store, int $levelOfChildren = 2, iterable $categories = null): ?iterable
	{
		$categoryColumns = ['id', 'name', 'description'];
		$categoryRelationColumns = ['store_id', 'parent_id'];
		$categoryAllColumns = array_merge($categoryColumns, $categoryRelationColumns);

		$rsm = (new ResultSetMapping)
			->addEntityResult(Category::class, 'cte')
			->addJoinedEntityResult(Category::class, 'p', 'cte', 'parent')
			->addFieldResult('p', 'first', 'firstId')
			->addFieldResult('p', 'level', 'level')
		;

		foreach ($categoryColumns as $column) {
			$rsm->addFieldResult('cte', $column, $column)
				->addFieldResult('p', sprintf('%s_%s', 'par', $column), $column);
		}
		unset($column);

		$columnsStr = $this->columnsToStr($categoryAllColumns);
		$parents = $categories ? "id in ({$this->implodeToSql($categories)})" : 'parent_id IS null';

		$sql = "WITH RECURSIVE cte ($columnsStr, first, level) AS (
					SELECT $columnsStr, id as first, 0
					FROM category
					WHERE store_id = :store 
						AND $parents
					UNION ALL
					SELECT {$this->columnsToStr($categoryAllColumns, 'c')}, cte.first as first, cte.level + 1
					FROM category c
					INNER JOIN cte ON c.parent_id = cte.id AND c.store_id = cte.store_id
				)
				SELECT 
					{$this->columnsToStr($categoryColumns, 'cte')},
					{$this->columnsToStr($categoryColumns, 'p', 'par')}
				FROM cte
				LEFT JOIN category p ON p.id = cte.parent_id
				WHERE cte.level <= :level
				AND cte.store_id = :store
				GROUP BY cte.id
				ORDER BY first, id
				";

		$query = $this->getEntityManager()->createNativeQuery(
			$sql,
			$rsm
		)->setParameters([
			'store' => $store->getId(),
			'level' => $levelOfChildren,
		]);

		return $query->getResult();
	}

	public function findAllParentIdRecursive(Category $category, bool $withSelf = true): array
	{
		$sql = "WITH RECURSIVE cte AS (
				    SELECT id, parent_id
				    FROM category
				    WHERE id = :category
				    UNION ALL
				    SELECT c.id, c.parent_id
				    FROM category c
				    INNER JOIN cte ON cte.parent_id = c.id
				)
				SELECT
				    cte.id
				FROM cte
				";

		if (!$withSelf) $sql .= ' WHERE cte.id <> :category';

		return $this->getEntityManager()
			->getConnection()
			->executeQuery(
				$sql,
				['category' => $category->getId()],
				['category' => ParameterType::INTEGER]
			)
			->fetchFirstColumn();
	}

	public function findAvailableCategoriesQB(Store $store, int $maxLevel = 4): QueryBuilder
	{
		$qb = $this->createQueryBuilder('category')
			->where('category.store = :store')
			->andWhere('category.level = :level')
			->setParameter('store', $store)
			->setParameter('level', 1);

		$previousAlias = 'category';
		for ($i = 2; $i <= $maxLevel; $i++) {
			$alias = 'category'.$i;
			$qb->addSelect($alias)
				->leftJoin("$previousAlias.children", $alias, 'WITH', "$alias.level = $i");
			$previousAlias = $alias;
		}

		return $qb;
	}

	public function findAvailableCategoriesAsListQB(Store $store, int $maxLevel = 4): QueryBuilder
	{
		return $this->createQueryBuilder('category')
			->where('category.store = :store')
			->andWhere('category.level <= :level')
			->setParameter('store', $store)
			->setParameter('level', $maxLevel);
	}

	/**
	 * @return Category[]
	 */
	public function findTreeCategories(Store $store): array
	{
		return $this->createQueryBuilder('category')
			->addSelect('parent')
			->leftJoin('category.parent', 'parent')
			->where('category.store = :store')
			->setParameter('store', $store)
			->orderBy('category.level', 'ASC')
			->addOrderBy('category.name', 'ASC')
			->getQuery()
			->getResult();
	}
}
