<?php

namespace App\Tests\Service\Catalog;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Store;
use App\Service\Catalog\CatalogSlugGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CatalogSlugGeneratorTest extends KernelTestCase
{
	private EntityManagerInterface $entityManager;
	private CatalogSlugGenerator $slugGenerator;

	protected function setUp(): void
	{
		self::bootKernel();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$this->slugGenerator = static::getContainer()->get(CatalogSlugGenerator::class);

		if (!$this->entityManager->getConnection()->createSchemaManager()->tablesExist(['product_image'])) {
			self::markTestSkipped('The test database has not applied the catalog slug migration yet.');
		}
	}

	public function testGeneratesSlugFromName(): void
	{
		$store = $this->persistStore();
		$this->entityManager->flush();

		$slug = $this->slugGenerator->generate('Office Chairs', $store, Category::class);

		self::assertSame('office-chairs', $slug);
	}

	public function testAppendsSuffixOnCollisionWithinStore(): void
	{
		$store = $this->persistStore();
		$this->persistCategory($store, 'Chairs', 'chairs');
		$this->entityManager->flush();

		$slug = $this->slugGenerator->generate('Chairs', $store, Category::class);

		self::assertSame('chairs-2', $slug);
	}

	public function testTransliteratesNonLatinName(): void
	{
		$store = $this->persistStore();
		$this->entityManager->flush();

		$slug = $this->slugGenerator->generate('Стілець', $store, Category::class);

		self::assertNotSame('', $slug);
		self::assertMatchesRegularExpression('/^[a-z0-9-]+$/', $slug);
	}

	private function persistStore(): Store
	{
		$slug = 'slug-store-' . uniqid();
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($this->persistCurrency());

		$this->entityManager->persist($store);

		return $store;
	}

	private function persistCategory(Store $store, string $name, string $slug): Category
	{
		$category = (new Category())
			->setStore($store)
			->setName($name)
			->setSlug($slug)
			->setPublicId(bin2hex(random_bytes(16)))
			->setLevel(1);

		$this->entityManager->persist($category);

		return $category;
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
