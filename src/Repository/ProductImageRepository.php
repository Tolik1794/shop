<?php

namespace App\Repository;

use App\Entity\ProductImage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProductImage>
 *
 * @method ProductImage|null find($id, $lockMode = null, $lockVersion = null)
 * @method ProductImage|null findOneBy(array $criteria, array $orderBy = null)
 * @method ProductImage[]    findAll()
 * @method ProductImage[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ProductImageRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, ProductImage::class);
	}

	/**
	 * Loads images for a set of products in one query, ordered by sortOrder then id,
	 * to avoid N+1.
	 *
	 * @param int[] $productIds
	 *
	 * @return ProductImage[]
	 */
	public function findByProducts(array $productIds): array
	{
		if ($productIds === []) {
			return [];
		}

		return $this->createQueryBuilder('productImage')
			->where('productImage.product IN (:productIds)')
			->setParameter('productIds', array_values($productIds))
			->orderBy('productImage.sortOrder', 'ASC')
			->addOrderBy('productImage.id', 'ASC')
			->getQuery()
			->getResult();
	}
}
