<?php

namespace App\Tests\Service\Storefront\Checkout;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Product;
use App\Entity\ProductDiscountRule;
use App\Entity\ProductDiscountTarget;
use App\Entity\ProductPrice;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\Warehouse;
use App\Entity\WarehouseStock;
use App\Enum\ProductDiscountTargetTypeEnum;
use App\Enum\ProductPriceTypeEnum;
use App\Service\Delivery\Cost\DeliveryCostQuote;
use App\Service\Storefront\Checkout\CheckoutPricingCalculator;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CheckoutPricingCalculatorTest extends KernelTestCase
{
	private EntityManagerInterface $entityManager;
	private CheckoutPricingCalculator $calculator;

	protected function setUp(): void
	{
		self::bootKernel();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$this->calculator = static::getContainer()->get(CheckoutPricingCalculator::class);

		if (!$this->entityManager->getConnection()->createSchemaManager()->tablesExist(['product_image'])) {
			self::markTestSkipped('The test database has not applied the catalog migrations yet.');
		}
	}

	public function testPricesInStockLine(): void
	{
		$store = $this->persistStore();
		$product = $this->persistProduct($store, stock: '5.0000', price: '100.0000');
		$this->entityManager->flush();

		$result = $this->calculator->preview($store, [['publicId' => (string) $product->getPublicId(), 'quantity' => '2']]);

		self::assertTrue($result->canCreateOrder);
		self::assertCount(1, $result->lines);
		self::assertSame('200.00', $result->total->jsonSerialize()['amount']);
		self::assertSame('UAH', $result->total->jsonSerialize()['currency']);
		self::assertSame('in_stock', $result->lines[0]->jsonSerialize()['availability']->jsonSerialize()['status']);
	}

	public function testInsufficientStockRaisesIssue(): void
	{
		$store = $this->persistStore();
		$product = $this->persistProduct($store, stock: '1.0000', price: '100.0000');
		$this->entityManager->flush();

		$result = $this->calculator->preview($store, [['publicId' => (string) $product->getPublicId(), 'quantity' => '5']]);

		self::assertFalse($result->canCreateOrder);
		self::assertSame('quantity_unavailable', $result->issues[0]->getCode());
	}

	public function testUnknownProductAndInvalidQuantity(): void
	{
		$store = $this->persistStore();
		$this->entityManager->flush();

		$missing = $this->calculator->preview($store, [['publicId' => str_repeat('f', 32), 'quantity' => '1']]);
		self::assertSame('product_not_found', $missing->issues[0]->getCode());

		$product = $this->persistProduct($store, stock: '5.0000', price: '100.0000');
		$this->entityManager->flush();
		$invalid = $this->calculator->preview($store, [['publicId' => (string) $product->getPublicId(), 'quantity' => '0']]);
		self::assertSame('invalid_quantity', $invalid->issues[0]->getCode());
	}

	public function testDefaultDiscountReducesTotal(): void
	{
		$store = $this->persistStore();
		$product = $this->persistProduct($store, stock: '5.0000', price: '100.0000');
		$this->persistDefaultDiscount($store, $product, '10.0000');
		$this->entityManager->flush();

		$result = $this->calculator->preview($store, [['publicId' => (string) $product->getPublicId(), 'quantity' => '2']]);

		self::assertSame('20.00', $result->discountTotal->jsonSerialize()['amount']);
		self::assertSame('180.00', $result->total->jsonSerialize()['amount']);
	}

	public function testSuccessfulDeliveryCostIsIncludedInTotalAndFingerprint(): void
	{
		$store = $this->persistStore();
		$product = $this->persistProduct($store, stock: '5.0000', price: '100.0000');
		$this->entityManager->flush();

		$items = [['publicId' => (string) $product->getPublicId(), 'quantity' => '2']];
		$withoutDelivery = $this->calculator->preview($store, $items);
		$withDelivery = $this->calculator->preview($store, $items, new DeliveryCostQuote(
			successful: true,
			totalCost: '50.0000',
			currencyCode: 'UAH',
			codFee: '12.0000',
		));

		self::assertSame('200.00', $withoutDelivery->total->jsonSerialize()['amount']);
		self::assertSame('250.00', $withDelivery->total->jsonSerialize()['amount']);
		self::assertNotSame($withoutDelivery->pricingFingerprint, $withDelivery->pricingFingerprint);
	}

	private function persistDefaultDiscount(Store $store, Product $product, string $percent): void
	{
		$rule = (new ProductDiscountRule())
			->setStore($store)
			->setName('Default ' . uniqid())
			->setPercent($percent)
			->setIsDefault(true);
		$target = (new ProductDiscountTarget())
			->setRule($rule)
			->setTargetType(ProductDiscountTargetTypeEnum::PRODUCT)
			->setIncludeDescendants(false)
			->setProduct($product);
		$rule->addTarget($target);
		$this->entityManager->persist($rule);
		$this->entityManager->persist($target);
	}

	private function persistProduct(Store $store, string $stock, string $price): Product
	{
		$category = (new Category())->setStore($store)->setName('Cat ' . uniqid())->setLevel(1);
		$this->entityManager->persist($category);
		$unit = (new Unit())->setStore($store)->setCode('pcs-' . uniqid())->setName('pcs')->setPrecision(0);
		$this->entityManager->persist($unit);

		$product = (new Product())
			->setStore($store)->setCategory($category)->setUnit($unit)
			->setName('Product ' . uniqid())->setCode('P-' . uniqid())
			->setCanBeSold(true)->setCanBePurchased(false)->setCanBeManufactured(false);
		$this->entityManager->persist($product);

		$this->entityManager->persist((new ProductPrice())
			->setType(ProductPriceTypeEnum::REGULAR)
			->setPrice($price)->setPriceBase($price)
			->setValidFrom(new DateTimeImmutable('-1 day'))
			->setProduct($product)->setCurrency($store->getBaseCurrency())->setStore($store));

		$warehouse = (new Warehouse())->setStore($store)->setName('WH ' . uniqid());
		$this->entityManager->persist($warehouse);
		$this->entityManager->persist((new WarehouseStock())
			->setWarehouse($warehouse)->setProduct($product)
			->setAverageCost('10.0000')->setQuantityOnHand($stock)->setReservedQuantity('0.0000'));

		return $product;
	}

	private function persistStore(): Store
	{
		$slug = 'checkout-store-' . uniqid();
		$store = (new Store())
			->setName($slug)->setSlug($slug)->setPhone('+380000000000')->setEmail($slug . '@example.com')
			->setBaseCurrency($this->persistCurrency());
		$this->entityManager->persist($store);

		return $store;
	}

	private function persistCurrency(): Currency
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find('UAH');
		if ($currency instanceof Currency) {
			return $currency;
		}

		$currency = (new Currency())->setCode('UAH')->setName('Ukrainian hryvnia')->setSymbol('UAH')->setDecimalPlaces(2);
		$this->entityManager->persist($currency);

		return $currency;
	}
}
