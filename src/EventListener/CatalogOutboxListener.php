<?php

namespace App\EventListener;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\StorefrontOutboxEvent;
use App\Service\Storefront\Catalog\CatalogChangeEventFactory;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Transactional outbox writer: during the same flush that persists a Category/Product change,
 * appends a StorefrontOutboxEvent describing the change to the storefront read model. Runs
 * after CatalogIdentityListener::prePersist, so publicId is already assigned.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class CatalogOutboxListener
{
	public function __construct(private readonly CatalogChangeEventFactory $factory)
	{
	}

	public function onFlush(OnFlushEventArgs $args): void
	{
		$em = $args->getObjectManager();
		$uow = $em->getUnitOfWork();

		$events = [];

		foreach ($uow->getScheduledEntityInsertions() as $entity) {
			if (!$this->isCatalog($entity)) {
				continue;
			}
			if ($this->factory->isPublic($entity)) {
				$events[] = $this->factory->createEvent($entity, StorefrontOutboxEvent::OPERATION_UPSERT);
			}
		}

		foreach ($uow->getScheduledEntityUpdates() as $entity) {
			if (!$this->isCatalog($entity)) {
				continue;
			}
			$wasPublic = $this->factory->wasPublic($entity, $uow->getEntityChangeSet($entity));
			if ($this->factory->isPublic($entity)) {
				$events[] = $this->factory->createEvent($entity, StorefrontOutboxEvent::OPERATION_UPSERT);
			} elseif ($wasPublic) {
				$events[] = $this->factory->createEvent($entity, StorefrontOutboxEvent::OPERATION_DELETE);
			}
		}

		foreach ($uow->getScheduledEntityDeletions() as $entity) {
			if (!$this->isCatalog($entity)) {
				continue;
			}
			if ($this->factory->isPublic($entity)) {
				$events[] = $this->factory->createEvent($entity, StorefrontOutboxEvent::OPERATION_DELETE);
			}
		}

		if ($events === []) {
			return;
		}

		$metadata = $em->getClassMetadata(StorefrontOutboxEvent::class);
		foreach ($events as $event) {
			$em->persist($event);
			$uow->computeChangeSet($metadata, $event);
		}
	}

	private function isCatalog(object $entity): bool
	{
		return ($entity instanceof Category || $entity instanceof Product)
			&& $entity->getStore() !== null
			&& $entity->getPublicId() !== null;
	}
}
