<?php

namespace App\Manager;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use App\Service\Catalog\CatalogSlugGenerator;
use App\Service\Catalog\PublicIdGenerator;
use Doctrine\ORM\EntityManagerInterface;

class CategoryManager extends AbstractManager
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly PublicIdGenerator $publicIdGenerator,
		private readonly CatalogSlugGenerator $slugGenerator,
	)
	{
	}

	public function getRepository(): CategoryRepository
	{
		return $this->entityManager->getRepository(Category::class);
	}

	public function getEntityManager(): EntityManagerInterface
	{
		return $this->entityManager;
	}

	public function save(object $entity): void
	{
		if ($entity instanceof Category) {
			$parent = $entity->getParent();
			$entity->setLevel($parent ? $parent->getLevel() + 1 : 1);

			$this->prepareCatalogFields($entity);
		}

		parent::save($entity);
	}

	private function prepareCatalogFields(Category $category): void
	{
		if (!$category->getPublicId()) {
			$category->setPublicId($this->publicIdGenerator->generate());
		}

		if ($category->getStore() !== null) {
			$source = $category->getSlug() ?: (string) $category->getName();
			$category->setSlug($this->slugGenerator->generate(
				$source,
				$category->getStore(),
				Category::class,
				$category->getId(),
			));
		}

		$category->bumpRevision();
	}
}
