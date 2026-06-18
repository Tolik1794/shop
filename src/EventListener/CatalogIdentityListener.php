<?php

namespace App\EventListener;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\ProductImage;
use App\Service\Catalog\PublicIdGenerator;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/**
 * Guarantees the NOT NULL public_id (and a slug fallback) on every persisted catalog row,
 * regardless of the persist path. The catalog managers still assign nice, store-unique
 * human slugs before persisting; this listener only fills what is still missing so that
 * direct persists (fixtures, tests, ad-hoc tooling) cannot violate the NOT NULL columns.
 */
#[AsEntityListener(event: Events::prePersist, entity: Category::class)]
#[AsEntityListener(event: Events::prePersist, entity: Product::class)]
#[AsEntityListener(event: Events::prePersist, entity: ProductImage::class)]
final class CatalogIdentityListener
{
	public function __construct(private readonly PublicIdGenerator $publicIds)
	{
	}

	public function prePersist(object $entity): void
	{
		if ($entity instanceof Category || $entity instanceof Product) {
			if (!$entity->getPublicId()) {
				$entity->setPublicId($this->publicIds->generate());
			}

			if (!$entity->getSlug()) {
				// Unique, valid fallback when no human slug was assigned by a manager.
				$entity->setSlug((string) $entity->getPublicId());
			}

			return;
		}

		if ($entity instanceof ProductImage && !$entity->getPublicId()) {
			$entity->setPublicId($this->publicIds->generate());
		}
	}
}
