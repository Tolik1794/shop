<?php

namespace App\Tests\Service\Product;

use App\Entity\Product;
use App\Entity\Store;
use App\Enum\ProductKindEnum;
use App\Enum\ProductSearchContext;
use App\Repository\ProductRepository;
use App\Service\Product\ProductSearchService;
use PHPUnit\Framework\TestCase;

class ProductSearchServiceTest extends TestCase
{
	public function testRanksExactCodeAndFiltersProductionContexts(): void
	{
		$store = new Store();
		$exactCode = $this->product('Other name', 'target', ProductKindEnum::FINISHED_PRODUCT, true);
		$nameMatch = $this->product('Target product', 'zzz', ProductKindEnum::FINISHED_PRODUCT, true);
		$material = $this->product('Target material', 'material', ProductKindEnum::MATERIAL);
		$service = $this->product('Target service', 'service', ProductKindEnum::SERVICE, true);
		$repository = $this->createMock(ProductRepository::class);
		$repository->method('findForProductSearch')->willReturn([$nameMatch, $material, $service, $exactCode]);
		$search = new ProductSearchService($repository);

		$outputs = $search->search($store, 'target', ProductSearchContext::PRODUCTION_OUTPUT);
		$materials = $search->search($store, 'target', ProductSearchContext::PRODUCTION_MATERIAL);

		self::assertSame([$exactCode, $nameMatch], $outputs['products']);
		self::assertSame([$material], $materials['products']);
	}

	public function testPaginatesSearchResults(): void
	{
		$store = new Store();
		$products = [
			$this->product('Alpha', 'a', ProductKindEnum::MATERIAL),
			$this->product('Beta', 'b', ProductKindEnum::MATERIAL),
			$this->product('Gamma', 'g', ProductKindEnum::MATERIAL),
		];
		$repository = $this->createMock(ProductRepository::class);
		$repository->method('findForProductSearch')->willReturn($products);
		$search = new ProductSearchService($repository);

		$result = $search->search($store, 'product', ProductSearchContext::PRODUCTION_MATERIAL, 1, 2);

		self::assertSame([$products[0], $products[1]], $result['products']);
		self::assertTrue($result['hasMore']);
	}

	public function testPurchaseContextOnlyReturnsPurchasableProducts(): void
	{
		$store = new Store();
		$purchasable = $this->product('Purchasable product', 'purchase-a', ProductKindEnum::FINISHED_PRODUCT)
			->setCanBePurchased(true);
		$notPurchasable = $this->product('Unavailable product', 'purchase-b', ProductKindEnum::FINISHED_PRODUCT)
			->setCanBePurchased(false);
		$repository = $this->createMock(ProductRepository::class);
		$repository->method('findForProductSearch')->willReturn([$notPurchasable, $purchasable]);
		$search = new ProductSearchService($repository);

		$result = $search->search($store, 'purchase', ProductSearchContext::PURCHASE);

		self::assertSame([$purchasable], $result['products']);
	}

	private function product(string $name, string $code, ProductKindEnum $kind, bool $manufacturable = false): Product
	{
		return (new Product())
			->setName($name)
			->setCode($code)
			->setProductKind($kind)
			->setCanBeManufactured($manufacturable);
	}
}
