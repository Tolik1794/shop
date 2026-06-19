<?php

namespace App\Service\Storefront\Catalog;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\StorefrontOutboxEvent;
use App\Enum\ActiveStatusEnum;
use App\Service\Catalog\PublicIdGenerator;

/**
 * Decides whether a Category/Product change is visible to the storefront and builds the
 * matching outbox event. "Public" means published and reachable by the read API; a change
 * that moves an entity out of the public set is a delete, into/within it is an upsert.
 */
final class CatalogChangeEventFactory
{
	public function __construct(private readonly PublicIdGenerator $publicIds)
	{
	}

	public function isPublic(Category|Product $entity): bool
	{
		if ($entity->getStatus() !== ActiveStatusEnum::ACTIVE || $entity->getDeletedAt() !== null) {
			return false;
		}

		return !$entity instanceof Product || $entity->isCanBeSold() === true;
	}

	/**
	 * Whether the entity was public BEFORE the current update. The pre-change values come from
	 * the Doctrine changeset (`[field => [oldValue, newValue]]`); fields absent from the
	 * changeset are unchanged, so the current value is used.
	 *
	 * @param array<string, array{0: mixed, 1: mixed}> $changeSet
	 */
	public function wasPublic(Category|Product $entity, array $changeSet): bool
	{
		// Changeset old values may be backing-string/scalar form rather than the hydrated type.
		$status = array_key_exists('status', $changeSet) ? $this->toStatus($changeSet['status'][0]) : $entity->getStatus();
		$deletedAt = array_key_exists('deletedAt', $changeSet) ? $changeSet['deletedAt'][0] : $entity->getDeletedAt();

		if ($status !== ActiveStatusEnum::ACTIVE || $deletedAt !== null) {
			return false;
		}

		if ($entity instanceof Product) {
			$canBeSold = array_key_exists('canBeSold', $changeSet) ? $changeSet['canBeSold'][0] : $entity->isCanBeSold();

			return filter_var($canBeSold, FILTER_VALIDATE_BOOLEAN);
		}

		return true;
	}

	private function toStatus(mixed $value): ?ActiveStatusEnum
	{
		if ($value instanceof ActiveStatusEnum) {
			return $value;
		}

		return is_string($value) ? ActiveStatusEnum::tryFrom($value) : null;
	}

	public function createEvent(Category|Product $entity, string $operation): StorefrontOutboxEvent
	{
		return new StorefrontOutboxEvent(
			$entity->getStore(),
			$this->publicIds->generate(),
			$entity instanceof Product ? StorefrontOutboxEvent::RESOURCE_PRODUCT : StorefrontOutboxEvent::RESOURCE_CATEGORY,
			(string) $entity->getPublicId(),
			$operation,
			$entity->getRevision(),
		);
	}
}
