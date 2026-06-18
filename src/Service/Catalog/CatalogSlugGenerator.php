<?php

namespace App\Service\Catalog;

use App\Entity\Store;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Builds a URL-friendly slug from a name and guarantees uniqueness within a store for the
 * given catalog entity (Category or Product), appending -2, -3, ... on collision.
 */
final class CatalogSlugGenerator
{
	public function __construct(
		private readonly SluggerInterface $slugger,
		private readonly EntityManagerInterface $entityManager,
	) {
	}

	/**
	 * @param class-string $entityClass entity with a `store` and `slug` mapping (Category|Product)
	 */
	public function generate(string $name, Store $store, string $entityClass, ?int $excludeId = null): string
	{
		$base = strtolower((string) $this->slugger->slug($name));
		if ($base === '') {
			$base = 'item';
		}

		$candidate = $base;
		$suffix = 2;
		while ($this->exists($candidate, $store, $entityClass, $excludeId)) {
			$candidate = $base . '-' . $suffix;
			$suffix++;
		}

		return $candidate;
	}

	/**
	 * @param class-string $entityClass
	 */
	private function exists(string $slug, Store $store, string $entityClass, ?int $excludeId): bool
	{
		$qb = $this->entityManager->getRepository($entityClass)
			->createQueryBuilder('e')
			->select('COUNT(e.id)')
			->where('e.store = :store')
			->andWhere('e.slug = :slug')
			->setParameter('store', $store)
			->setParameter('slug', $slug);

		if ($excludeId !== null) {
			$qb->andWhere('e.id != :id')->setParameter('id', $excludeId);
		}

		return (int) $qb->getQuery()->getSingleScalarResult() > 0;
	}
}
