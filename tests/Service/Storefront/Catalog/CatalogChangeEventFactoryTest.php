<?php

namespace App\Tests\Service\Storefront\Catalog;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\StorefrontOutboxEvent;
use App\Enum\ActiveStatusEnum;
use App\Service\Catalog\PublicIdGenerator;
use App\Service\Storefront\Catalog\CatalogChangeEventFactory;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class CatalogChangeEventFactoryTest extends TestCase
{
	public function testActiveSellableProductIsPublic(): void
	{
		$factory = $this->factory();
		$product = (new Product())->setCanBeSold(true);

		self::assertTrue($factory->isPublic($product));
	}

	public function testNonSellableProductIsNotPublic(): void
	{
		$factory = $this->factory();
		$product = (new Product())->setCanBeSold(false);

		self::assertFalse($factory->isPublic($product));
	}

	public function testInactiveOrDeletedIsNotPublic(): void
	{
		$factory = $this->factory();

		self::assertFalse($factory->isPublic((new Category())->setStatus(ActiveStatusEnum::INACTIVE)));
		self::assertFalse($factory->isPublic((new Category())->setDeletedAt(new DateTimeImmutable())));
	}

	public function testWasPublicReadsOldValuesFromChangeset(): void
	{
		$factory = $this->factory();
		$active = (new Product())->setCanBeSold(true);

		// Unchanged fields (empty changeset) → fall back to current entity state.
		self::assertTrue($factory->wasPublic($active, []));

		// status changed ACTIVE -> INACTIVE: was public.
		self::assertTrue($factory->wasPublic($active, ['status' => [ActiveStatusEnum::ACTIVE, ActiveStatusEnum::INACTIVE]]));

		// status changed INACTIVE -> ACTIVE: was NOT public.
		self::assertFalse($factory->wasPublic($active, ['status' => [ActiveStatusEnum::INACTIVE, ActiveStatusEnum::ACTIVE]]));

		// canBeSold changed true -> false: was public (old value true).
		self::assertTrue($factory->wasPublic($active, ['canBeSold' => [true, false]]));

		// canBeSold changed false -> true: was NOT public.
		self::assertFalse($factory->wasPublic((new Product())->setCanBeSold(true), ['canBeSold' => [false, true]]));
	}

	public function testCreateEventCarriesEntityIdentity(): void
	{
		$factory = $this->factory();
		$product = (new Product())
			->setStore(new Store())
			->setCanBeSold(true)
			->setPublicId('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa');

		$event = $factory->createEvent($product, StorefrontOutboxEvent::OPERATION_UPSERT);

		self::assertSame(StorefrontOutboxEvent::RESOURCE_PRODUCT, $event->getResourceType());
		self::assertSame('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', $event->getResourcePublicId());
		self::assertSame(StorefrontOutboxEvent::OPERATION_UPSERT, $event->getOperation());
		self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $event->getEventPublicId());
	}

	private function factory(): CatalogChangeEventFactory
	{
		return new CatalogChangeEventFactory(new PublicIdGenerator());
	}
}
