<?php

namespace App\Tests\Service\Pricing;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Product;
use App\Entity\ProductionRecipe;
use App\Entity\ProductionRecipeItem;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\Warehouse;
use App\Entity\WarehouseStock;
use App\Enum\ActiveStatusEnum;
use App\Enum\ProductKindEnum;
use App\Service\Pricing\RecipePriceCalculator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class RecipePriceCalculatorTest extends KernelTestCase
{
	private EntityManagerInterface $entityManager;
	private RecipePriceCalculator $calculator;

	protected function setUp(): void
	{
		self::bootKernel();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$this->calculator = static::getContainer()->get(RecipePriceCalculator::class);
	}

	protected function tearDown(): void
	{
		parent::tearDown();
		unset($this->entityManager, $this->calculator);
	}

	public function testCalculatesPriceFromWeightedComponentCostsWithWasteAndMarkup(): void
	{
		$store = $this->persistStore();
		$output = $this->persistProduct($store, categoryMarkup: '50.0000');
		$flour = $this->persistProduct($store);
		$sugar = $this->persistProduct($store);
		$mainWarehouse = $this->persistWarehouse($store);
		$secondWarehouse = $this->persistWarehouse($store);

		// Flour weighted cost: (10 * 2.00 + 30 * 4.00) / 40 = 3.50
		$this->persistStock($mainWarehouse, $flour, '10.0000', '2.0000');
		$this->persistStock($secondWarehouse, $flour, '30.0000', '4.0000');
		$this->persistStock($mainWarehouse, $sugar, '5.0000', '8.0000');

		// 2 units of flour with 10% waste -> 2.2 * 3.50 = 7.70; 0.5 sugar -> 0.5 * 8.00 = 4.00
		$this->persistRecipe($store, $output, [
			[$flour, '2.0000', '10.00'],
			[$sugar, '0.5000', null],
		]);

		$result = $this->calculator->calculate($output);

		self::assertTrue($result->hasRecipe());
		self::assertCount(2, $result->getComponents());
		self::assertSame('2.2000', $result->getComponents()[0]->getQuantity());
		self::assertSame('3.5000', $result->getComponents()[0]->getUnitCost());
		self::assertSame('7.7000', $result->getComponents()[0]->getLineTotal());
		self::assertSame('11.7000', $result->getCostBase());
		self::assertSame('50.0000', $result->getMarkupPercent());
		// 11.70 * 1.5 = 17.55
		self::assertSame('17.5500', $result->getPrice());
		self::assertSame([], $result->getMissingCostComponentNames());
	}

	public function testComponentWithoutStockIsFlaggedAndPriceIsNotCalculated(): void
	{
		$store = $this->persistStore();
		$output = $this->persistProduct($store, categoryMarkup: '50.0000');
		$known = $this->persistProduct($store);
		$unknown = $this->persistProduct($store);
		$warehouse = $this->persistWarehouse($store);

		$this->persistStock($warehouse, $known, '10.0000', '2.0000');

		$this->persistRecipe($store, $output, [
			[$known, '1.0000', null],
			[$unknown, '3.0000', null],
		]);

		$result = $this->calculator->calculate($output);

		self::assertTrue($result->hasRecipe());
		self::assertNull($result->getPrice());
		self::assertSame('2.0000', $result->getCostBase());
		self::assertSame([$unknown->getName()], $result->getMissingCostComponentNames());
		self::assertFalse($result->getComponents()[1]->isCostKnown());
		self::assertNull($result->getComponents()[1]->getUnitCost());
	}

	public function testZeroOnHandFallsBackToLatestNonZeroAverageCost(): void
	{
		$store = $this->persistStore();
		$output = $this->persistProduct($store, categoryMarkup: '100.0000');
		$material = $this->persistProduct($store);
		$warehouse = $this->persistWarehouse($store);

		// Nothing on hand, but historical average cost remains on the stock row.
		$this->persistStock($warehouse, $material, '0.0000', '6.0000');

		$this->persistRecipe($store, $output, [
			[$material, '1.0000', null],
		]);

		$result = $this->calculator->calculate($output);

		self::assertSame('6.0000', $result->getComponents()[0]->getUnitCost());
		self::assertSame('12.0000', $result->getPrice());
	}

	public function testNoDefaultRecipeReturnsNoRecipeResult(): void
	{
		$store = $this->persistStore();
		$output = $this->persistProduct($store);

		$result = $this->calculator->calculate($output);

		self::assertFalse($result->hasRecipe());
		self::assertSame([], $result->getComponents());
		self::assertNull($result->getPrice());
	}

	public function testInactiveDefaultRecipeReturnsNoRecipeResult(): void
	{
		$store = $this->persistStore();
		$output = $this->persistProduct($store);
		$material = $this->persistProduct($store);

		$recipe = $this->persistRecipe($store, $output, [[$material, '1.0000', null]]);
		$recipe->setStatus(ActiveStatusEnum::INACTIVE);
		$this->entityManager->flush();

		$result = $this->calculator->calculate($output);

		self::assertFalse($result->hasRecipe());
	}

	public function testMissingMarkupKeepsCostButNoPrice(): void
	{
		$store = $this->persistStore();
		$output = $this->persistProduct($store, categoryMarkup: null);
		$material = $this->persistProduct($store);
		$warehouse = $this->persistWarehouse($store);

		$this->persistStock($warehouse, $material, '4.0000', '5.0000');

		$this->persistRecipe($store, $output, [[$material, '2.0000', null]]);

		$result = $this->calculator->calculate($output);

		self::assertTrue($result->hasRecipe());
		self::assertSame('10.0000', $result->getCostBase());
		self::assertNull($result->getMarkupPercent());
		self::assertNull($result->getPrice());
	}

	private function persistStore(): Store
	{
		$code = 'W' . substr(uniqid(), -2);
		$currency = $this->entityManager->getRepository(Currency::class)->find($code);

		if (!$currency instanceof Currency) {
			$currency = (new Currency())
				->setCode($code)
				->setName('Recipe currency')
				->setSymbol($code)
				->setDecimalPlaces(2);
			$this->entityManager->persist($currency);
		}

		$slug = 'recipe-price-' . uniqid();
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($currency);

		$this->entityManager->persist($store);
		$this->entityManager->flush();

		return $store;
	}

	private function persistProduct(Store $store, ?string $categoryMarkup = null): Product
	{
		$category = (new Category())
			->setName('Category ' . uniqid())
			->setLevel(1)
			->setStore($store)
			->setMarkupPercent($categoryMarkup);
		$unit = (new Unit())
			->setName('Piece ' . uniqid())
			->setCode('pc' . substr(uniqid(), -4))
			->setPrecision(0)
			->setStore($store);
		$product = (new Product())
			->setStore($store)
			->setCategory($category)
			->setUnit($unit)
			->setProductKind(ProductKindEnum::FINISHED_PRODUCT)
			->setName('Product ' . uniqid())
			->setCode('product-' . uniqid())
			->setCanBeSold(true)
			->setCanBePurchased(true)
			->setCanBeManufactured(true);

		$this->entityManager->persist($category);
		$this->entityManager->persist($unit);
		$this->entityManager->persist($product);
		$this->entityManager->flush();

		return $product;
	}

	private function persistWarehouse(Store $store): Warehouse
	{
		$warehouse = (new Warehouse())
			->setName('Warehouse ' . uniqid())
			->setStore($store);

		$this->entityManager->persist($warehouse);
		$this->entityManager->flush();

		return $warehouse;
	}

	private function persistStock(Warehouse $warehouse, Product $product, string $quantityOnHand, string $averageCost): WarehouseStock
	{
		$stock = (new WarehouseStock())
			->setWarehouse($warehouse)
			->setProduct($product)
			->setQuantityOnHand($quantityOnHand)
			->setAverageCost($averageCost);

		$this->entityManager->persist($stock);
		$this->entityManager->flush();

		return $stock;
	}

	/**
	 * @param list<array{0: Product, 1: string, 2: ?string}> $items [material, quantity, wastePercent]
	 */
	private function persistRecipe(Store $store, Product $output, array $items): ProductionRecipe
	{
		$recipe = (new ProductionRecipe())
			->setName('Recipe ' . uniqid())
			->setStore($store)
			->setProduct($output)
			->setIsDefault(true)
			->setStatus(ActiveStatusEnum::ACTIVE);

		foreach ($items as [$material, $quantity, $wastePercent]) {
			$recipe->addItem((new ProductionRecipeItem())
				->setMaterial($material)
				->setQuantity($quantity)
				->setWastePercent($wastePercent));
		}

		$this->entityManager->persist($recipe);
		$this->entityManager->flush();

		return $recipe;
	}
}
