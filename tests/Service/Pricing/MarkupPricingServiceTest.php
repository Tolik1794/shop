<?php

namespace App\Tests\Service\Pricing;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\Store;
use App\Service\Pricing\MarkupPricingService;
use PHPUnit\Framework\TestCase;

class MarkupPricingServiceTest extends TestCase
{
	private MarkupPricingService $service;

	protected function setUp(): void
	{
		$this->service = new MarkupPricingService();
	}

	public function testCategoryMarkupOverridesStoreDefault(): void
	{
		$product = $this->product(storeMarkup: '50.0000', categoryMarkup: '20.0000');

		self::assertSame('20.0000', $this->service->resolveMarkupPercent($product));
		self::assertSame('120.0000', $this->service->calculateSalePrice('100.0000', $product));
	}

	public function testNearestAncestorCategoryMarkupWins(): void
	{
		$grandParent = (new Category())->setMarkupPercent('80.0000');
		$parent = (new Category())->setMarkupPercent('40.0000');
		$parent->setParent($grandParent);
		$category = new Category();
		$category->setParent($parent);

		$product = $this->product(storeMarkup: null);
		$product->setCategory($category->setStore($product->getStore()));

		self::assertSame('40.0000', $this->service->resolveMarkupPercent($product));
	}

	public function testStoreDefaultIsUsedWhenCategoryHasNoMarkup(): void
	{
		$product = $this->product(storeMarkup: '30.0000', categoryMarkup: null);

		self::assertSame('30.0000', $this->service->resolveMarkupPercent($product));
		self::assertSame('130.0000', $this->service->calculateSalePrice('100.0000', $product));
	}

	public function testNoMarkupConfiguredReturnsNull(): void
	{
		$product = $this->product(storeMarkup: null, categoryMarkup: null);

		self::assertNull($this->service->resolveMarkupPercent($product));
		self::assertNull($this->service->calculateSalePrice('100.0000', $product));
	}

	public function testAutoPricingDisabledReturnsNull(): void
	{
		$product = $this->product(storeMarkup: '30.0000');
		$product->setAutoPricing(false);

		self::assertNull($this->service->calculateSalePrice('100.0000', $product));
	}

	public function testPriceFromCostIgnoresAutoPricingFlag(): void
	{
		$product = $this->product(storeMarkup: '30.0000');
		$product->setAutoPricing(false);

		self::assertNull($this->service->calculateSalePrice('100.0000', $product));
		self::assertSame('130.0000', $this->service->priceFromCost('100.0000', $product));
	}

	public function testZeroOrNegativeCostReturnsNull(): void
	{
		$product = $this->product(storeMarkup: '30.0000');

		self::assertNull($this->service->calculateSalePrice('0.0000', $product));
		self::assertNull($this->service->calculateSalePrice('-5.0000', $product));
	}

	public function testZeroMarkupKeepsPriceEqualToCost(): void
	{
		$product = $this->product(storeMarkup: '0.0000');

		self::assertSame('100.0000', $this->service->calculateSalePrice('100.0000', $product));
	}

	public function testRoundingSteps(): void
	{
		$product = $this->product(storeMarkup: '10.0000');

		$product->getStore()->setAutoPriceRoundingStep('0.0100');
		self::assertSame('110.61', substr($this->service->calculateSalePrice('100.5500', $product), 0, 6));

		$product->getStore()->setAutoPriceRoundingStep('0.0500');
		self::assertSame('110.6000', $this->service->calculateSalePrice('100.5500', $product));

		$product->getStore()->setAutoPriceRoundingStep('1.0000');
		self::assertSame('111.0000', $this->service->calculateSalePrice('100.5500', $product));
	}

	public function testInvalidRoundingStepFallsBackToOneCent(): void
	{
		$product = $this->product(storeMarkup: '10.0000');
		$product->getStore()->setAutoPriceRoundingStep('0.0000');

		self::assertSame('110.6100', $this->service->calculateSalePrice('100.5500', $product));
	}

	private function product(?string $storeMarkup, ?string $categoryMarkup = null): Product
	{
		$store = new Store();
		$store->setDefaultMarkupPercent($storeMarkup);

		$category = new Category();
		$category->setStore($store);
		$category->setMarkupPercent($categoryMarkup);

		$product = new Product();
		$product->setStore($store);
		$product->setCategory($category);

		return $product;
	}
}
