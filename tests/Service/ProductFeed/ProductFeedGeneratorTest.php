<?php

namespace App\Tests\Service\ProductFeed;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Product;
use App\Entity\ProductImage;
use App\Entity\ProductParameter;
use App\Entity\ProductParameterName;
use App\Entity\Store;
use App\Repository\CategoryRepository;
use App\Repository\ProductImageRepository;
use App\Repository\ProductParameterRepository;
use App\Repository\ProductPriceRepository;
use App\Repository\ProductRepository;
use App\Repository\WarehouseStockRepository;
use App\Service\FileUploader;
use App\Service\ProductFeed\ProductFeedGenerator;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use SimpleXMLElement;

class ProductFeedGeneratorTest extends TestCase
{
	private Store $store;

	protected function setUp(): void
	{
		$currency = (new Currency())->setCode('UAH')->setName('Hryvnia')->setSymbol('₴')->setDecimalPlaces(2);
		$this->store = (new Store())->setName('Test & Co')->setBaseCurrency($currency);
	}

	public function testRendersCategoriesAndOfferWithAllFields(): void
	{
		$parent = $this->category(1, 'Furniture');
		$child = $this->category(2, 'Chairs', $parent);

		$product = $this->product(10, $child, 'CHAIR-1', 'Oak chair <new>')
			->setBrand('Dubok')
			->setBarcode('4820000000017')
			->setDescription('Solid oak.')
			->setWeight('4.500')
			->setLengthCm('40.00')
			->setWidthCm('45.00')
			->setHeightCm('90.00');

		$image = (new ProductImage())->setProduct($product)->setFileName('chair.png');
		$parameter = (new ProductParameter())
			->setProduct($product)
			->setProductParameterName((new ProductParameterName())->setName('Color'))
			->setValue('Brown');
		$emptyParameter = (new ProductParameter())
			->setProduct($product)
			->setProductParameterName((new ProductParameterName())->setName('Material'))
			->setValue(' ');

		$xml = $this->generate(
			categories: [$parent, $child],
			products: [$product],
			prices: [10 => '1250.5000'],
			available: [10 => '3.7000'],
			parameters: [$parameter, $emptyParameter],
			images: [$image],
		);

		self::assertSame('2026-11-15 10:30', (string) $xml['date']);
		self::assertSame('Test & Co', (string) $xml->shop->name);
		self::assertSame('UAH', (string) $xml->shop->currencies->currency['id']);

		$categories = $xml->shop->categories->category;
		self::assertCount(2, $categories);
		self::assertSame('1', (string) $categories[0]['id']);
		self::assertNull($categories[0]['parentId']);
		self::assertSame('1', (string) $categories[1]['parentId']);

		self::assertCount(1, $xml->shop->offers->offer);
		$offer = $xml->shop->offers->offer[0];
		self::assertSame($product->getPublicId(), (string) $offer['id']);
		self::assertSame('true', (string) $offer['available']);
		self::assertSame('Oak chair <new>', (string) $offer->name);
		self::assertSame('1250.50', (string) $offer->price);
		self::assertSame('UAH', (string) $offer->currencyId);
		self::assertSame('2', (string) $offer->categoryId);
		self::assertSame('https://shop.example/uploads/images/product/image/chair.png', (string) $offer->picture);
		self::assertSame('Dubok', (string) $offer->vendor);
		self::assertSame('CHAIR-1', (string) $offer->vendorCode);
		self::assertSame('4820000000017', (string) $offer->barcode);
		self::assertSame('Solid oak.', (string) $offer->description);
		self::assertSame('3', (string) $offer->stock_quantity);
		self::assertSame('3', (string) $offer->quantity_in_stock);
		self::assertSame('4.500', (string) $offer->weight);
		self::assertSame('40.00/45.00/90.00', (string) $offer->dimensions);
		self::assertCount(1, $offer->param);
		self::assertSame('Color', (string) $offer->param['name']);
		self::assertSame('Brown', (string) $offer->param);
	}

	public function testOutOfStockOfferIsExportedAsUnavailableWithoutOptionalTags(): void
	{
		$category = $this->category(1, 'Chairs');
		$product = $this->product(10, $category, 'CHAIR-1', 'Chair')->setBaseSalePrice('99.0000');

		$xml = $this->generate(categories: [$category], products: [$product]);

		$offer = $xml->shop->offers->offer[0];
		self::assertSame('false', (string) $offer['available']);
		self::assertSame('99.00', (string) $offer->price);
		self::assertSame('0', (string) $offer->stock_quantity);
		self::assertCount(0, $offer->vendor);
		self::assertCount(0, $offer->barcode);
		self::assertCount(0, $offer->picture);
		self::assertCount(0, $offer->description);
	}

	public function testSkipsOffersWithoutPriceOrWithHiddenCategory(): void
	{
		$visible = $this->category(1, 'Chairs');
		$hidden = $this->category(2, 'Archive');

		$withoutPrice = $this->product(10, $visible, 'A', 'No price');
		$inHiddenCategory = $this->product(11, $hidden, 'B', 'Hidden category');
		$valid = $this->product(12, $visible, 'C', 'Valid');

		$xml = $this->generate(
			categories: [$visible],
			products: [$withoutPrice, $inHiddenCategory, $valid],
			prices: [11 => '10.0000', 12 => '10.0000'],
		);

		self::assertCount(1, $xml->shop->offers->offer);
		self::assertSame('C', (string) $xml->shop->offers->offer[0]->vendorCode);
	}

	public function testStripsCharactersThatAreInvalidInXml(): void
	{
		$category = $this->category(1, 'Chairs');
		$product = $this->product(10, $category, 'A', "Bad\x0Bname\x00")->setBaseSalePrice('5.0000');

		$xml = $this->generate(categories: [$category], products: [$product]);

		self::assertSame('Badname', (string) $xml->shop->offers->offer[0]->name);
	}

	/**
	 * @param Category[]         $categories
	 * @param Product[]          $products
	 * @param array<int, string> $prices
	 * @param array<int, string> $available
	 * @param ProductParameter[] $parameters
	 * @param ProductImage[]     $images
	 */
	private function generate(
		array $categories,
		array $products,
		array $prices = [],
		array $available = [],
		array $parameters = [],
		array $images = [],
	): SimpleXMLElement {
		$categoryRepository = $this->createStub(CategoryRepository::class);
		$categoryRepository->method('findAllStorefront')->willReturn($categories);

		$productRepository = $this->createStub(ProductRepository::class);
		$productRepository->method('findStorefrontBatch')->willReturnCallback(
			static fn (Store $store, int $afterId): array => $afterId === 0 ? $products : [],
		);

		$priceRepository = $this->createStub(ProductPriceRepository::class);
		$priceRepository->method('findCurrentRegularBasePrices')->willReturn($prices);

		$stockRepository = $this->createStub(WarehouseStockRepository::class);
		$stockRepository->method('findAvailableQuantitiesByStore')->willReturn($available);

		$parameterRepository = $this->createStub(ProductParameterRepository::class);
		$parameterRepository->method('findByProducts')->willReturn($parameters);

		$imageRepository = $this->createStub(ProductImageRepository::class);
		$imageRepository->method('findByProducts')->willReturn($images);

		$fileUploader = $this->createStub(FileUploader::class);
		$fileUploader->method('getAppImagePath')->willReturnCallback(
			static fn (string $name, string $folder): string => '/uploads/images' . $folder . '/' . $name,
		);

		$generator = new ProductFeedGenerator(
			$categoryRepository,
			$productRepository,
			$priceRepository,
			$stockRepository,
			$parameterRepository,
			$imageRepository,
			$fileUploader,
		);

		$content = $generator->generate($this->store, 'https://shop.example/', new DateTimeImmutable('2026-11-15 10:30:00'));

		return new SimpleXMLElement($content);
	}

	private function category(int $id, string $name, ?Category $parent = null): Category
	{
		$category = (new Category())->setStore($this->store)->setName($name)->setParent($parent);
		self::setId($category, $id);

		return $category;
	}

	private function product(int $id, Category $category, string $code, string $name): Product
	{
		$product = (new Product())
			->setStore($this->store)
			->setCategory($category)
			->setPublicId(str_pad((string) $id, 32, '0', STR_PAD_LEFT))
			->setCode($code)
			->setName($name);
		self::setId($product, $id);

		return $product;
	}

	private static function setId(object $entity, int $id): void
	{
		(new ReflectionProperty($entity, 'id'))->setValue($entity, $id);
	}
}
