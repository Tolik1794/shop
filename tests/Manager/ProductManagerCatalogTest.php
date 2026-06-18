<?php

namespace App\Tests\Manager;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Product;
use App\Entity\ProductImage;
use App\Entity\Store;
use App\Entity\Unit;
use App\Manager\ProductManager;
use App\Service\FileUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class ProductManagerCatalogTest extends KernelTestCase
{
	private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	private EntityManagerInterface $entityManager;
	private ProductManager $productManager;
	private FileUploader $fileUploader;

	protected function setUp(): void
	{
		self::bootKernel();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$this->productManager = static::getContainer()->get(ProductManager::class);
		$this->fileUploader = static::getContainer()->get(FileUploader::class);

		if (!$this->entityManager->getConnection()->createSchemaManager()->tablesExist(['product_image'])) {
			self::markTestSkipped('The test database has not applied the catalog media migration yet.');
		}
	}

	public function testSaveAssignsPublicIdSlugAndBumpsRevision(): void
	{
		$product = $this->newProduct('Test Chair', 'CHAIR-' . uniqid());

		$this->productManager->save($product);

		self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string) $product->getPublicId());
		self::assertSame('test-chair', $product->getSlug());
		self::assertSame(2, $product->getRevision());
	}

	public function testUploadedImageIsStoredThenDeletedWithItsFile(): void
	{
		$product = $this->newProduct('Imaged Product', 'IMG-' . uniqid());
		$this->productManager->save($product);

		$this->productManager->addUploadedImages($product, [$this->createUploadedImage()]);
		$this->productManager->save($product);

		self::assertCount(1, $product->getImages());
		$image = $product->getImages()->first();
		self::assertInstanceOf(ProductImage::class, $image);
		self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string) $image->getPublicId());
		self::assertSame(0, $image->getSortOrder());

		$path = $this->fileUploader->getImagePath((string) $image->getFileName(), ProductImage::IMAGE_FOLDER);
		self::assertFileExists($path);

		$product->removeImage($image);
		$this->entityManager->flush();

		self::assertFileDoesNotExist($path);
	}

	private function newProduct(string $name, string $code): Product
	{
		$store = $this->persistStore();
		$category = $this->persistCategory($store);
		$unit = $this->persistUnit($store);
		$this->entityManager->flush();

		return (new Product())
			->setStore($store)
			->setCategory($category)
			->setUnit($unit)
			->setName($name)
			->setCode($code)
			->setCanBeSold(true)
			->setCanBePurchased(false)
			->setCanBeManufactured(false);
	}

	private function createUploadedImage(): UploadedFile
	{
		$path = tempnam(sys_get_temp_dir(), 'pimg') . '.png';
		file_put_contents($path, base64_decode(self::PNG));

		return new UploadedFile($path, 'sample.png', 'image/png', null, true);
	}

	private function persistStore(): Store
	{
		$slug = 'pm-store-' . uniqid();
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($this->persistCurrency());

		$this->entityManager->persist($store);

		return $store;
	}

	private function persistCategory(Store $store): Category
	{
		$category = (new Category())
			->setStore($store)
			->setName('PM Category ' . uniqid())
			->setSlug('pm-category-' . uniqid())
			->setPublicId(bin2hex(random_bytes(16)))
			->setLevel(1);

		$this->entityManager->persist($category);

		return $category;
	}

	private function persistUnit(Store $store): Unit
	{
		$unit = (new Unit())
			->setStore($store)
			->setCode('pcs-' . uniqid())
			->setName('pcs')
			->setPrecision(0);

		$this->entityManager->persist($unit);

		return $unit;
	}

	private function persistCurrency(): Currency
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find('UAH');
		if ($currency instanceof Currency) {
			return $currency;
		}

		$currency = (new Currency())
			->setCode('UAH')
			->setName('Ukrainian hryvnia')
			->setSymbol('UAH')
			->setDecimalPlaces(2);

		$this->entityManager->persist($currency);

		return $currency;
	}
}
