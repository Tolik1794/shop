<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\ExchangeRate;
use App\Entity\Product;
use App\Entity\ProductionRecipe;
use App\Entity\ProductionRecipeItem;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Entity\Warehouse;
use App\Entity\WarehouseStock;
use App\Enum\ActiveStatusEnum;
use App\Enum\ProductKindEnum;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class ProductPriceApiControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$this->client->loginUser($this->createUser('product-price-api-' . uniqid() . '@example.com'));
	}

	public function testRecipeCalculationReturnsPriceAndBreakdown(): void
	{
		$store = $this->createStore('price-api-' . uniqid());
		$output = $this->createProduct($store, categoryMarkup: '50.0000');
		$material = $this->createProduct($store);
		$this->createStock($store, $material, '10.0000', '4.0000');
		$this->createRecipe($store, $output, $material, '2.0000');
		$this->entityManager->flush();

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/product/price/recipe-calculation?product_id=%d',
			$store->getId(),
			$output->getId(),
		));

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true);

		self::assertTrue($data['available']);
		self::assertCount(1, $data['components']);
		self::assertSame('2.0000', $data['components'][0]['quantity']);
		self::assertSame('4.0000', $data['components'][0]['unitCost']);
		self::assertSame('8.0000', $data['costBase']);
		self::assertSame('50.0000', $data['markupPercent']);
		self::assertSame('12.0000', $data['price']);
		self::assertSame([], $data['missingCosts']);
	}

	public function testRecipeCalculationConvertsToRequestedCurrency(): void
	{
		$store = $this->createStore('price-api-currency-' . uniqid());
		$output = $this->createProduct($store, categoryMarkup: '50.0000');
		$material = $this->createProduct($store);
		$this->createStock($store, $material, '10.0000', '4.0000');
		$this->createRecipe($store, $output, $material, '2.0000');

		$code = 'X' . substr(strtoupper(uniqid()), -2);
		$foreign = $this->entityManager->getRepository(Currency::class)->find($code)
			?? (new Currency())->setCode($code)->setName('Foreign')->setSymbol($code)->setDecimalPlaces(2);
		$this->entityManager->persist($foreign);
		$this->entityManager->persist((new ExchangeRate())
			->setFromCurrency($foreign)
			->setToCurrency($store->getBaseCurrency())
			->setStore($store)
			->setRate('2.00000000')
			->setValidFrom(new DateTimeImmutable('-1 day')));
		$this->entityManager->flush();

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/product/price/recipe-calculation?product_id=%d&currency_id=%s',
			$store->getId(),
			$output->getId(),
			$foreign->getCode(),
		));

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true);

		// Base price 12.00 at rate 1 foreign = 2 base -> 6.00 in foreign currency.
		self::assertSame('6.0000', $data['price']);
		self::assertSame('4.0000', $data['costBase']);
		self::assertSame($foreign->getCode(), $data['currency']);
	}

	public function testRecipeCalculationReportsMissingExchangeRate(): void
	{
		$store = $this->createStore('price-api-no-rate-' . uniqid());
		$output = $this->createProduct($store, categoryMarkup: '50.0000');
		$material = $this->createProduct($store);
		$this->createStock($store, $material, '10.0000', '4.0000');
		$this->createRecipe($store, $output, $material, '2.0000');

		$code = 'Y' . substr(strtoupper(uniqid()), -2);
		$foreign = $this->entityManager->getRepository(Currency::class)->find($code)
			?? (new Currency())->setCode($code)->setName('No rate')->setSymbol($code)->setDecimalPlaces(2);
		$this->entityManager->persist($foreign);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/product/price/recipe-calculation?product_id=%d&currency_id=%s',
			$store->getId(),
			$output->getId(),
			$foreign->getCode(),
		));

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true);

		self::assertFalse($data['available']);
		self::assertSame('missing_exchange_rate', $data['reason']);
	}

	public function testRecipeCalculationReportsNoRecipe(): void
	{
		$store = $this->createStore('price-api-no-recipe-' . uniqid());
		$output = $this->createProduct($store);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/product/price/recipe-calculation?product_id=%d',
			$store->getId(),
			$output->getId(),
		));

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true);

		self::assertFalse($data['available']);
		self::assertSame('no_recipe', $data['reason']);
	}

	public function testRecipeCalculationRejectsProductFromAnotherStore(): void
	{
		$store = $this->createStore('price-api-own-' . uniqid());
		$otherStore = $this->createStore('price-api-other-' . uniqid());
		$foreignProduct = $this->createProduct($otherStore);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/product/price/recipe-calculation?product_id=%d',
			$store->getId(),
			$foreignProduct->getId(),
		));

		self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
	}

	private function createStore(string $slug): Store
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find('UAH');
		if (!$currency instanceof Currency) {
			$currency = (new Currency())->setCode('UAH')->setName('Ukrainian hryvnia')->setSymbol('UAH')->setDecimalPlaces(2);
			$this->entityManager->persist($currency);
		}

		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($currency);
		$this->entityManager->persist($store);

		return $store;
	}

	private function createProduct(Store $store, ?string $categoryMarkup = null): Product
	{
		$category = (new Category())
			->setName('Category ' . uniqid())
			->setLevel(1)
			->setStore($store)
			->setMarkupPercent($categoryMarkup);
		$unit = (new Unit())->setName('Piece ' . uniqid())->setCode('pc' . substr(uniqid(), -4))->setPrecision(1)->setStore($store);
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

		return $product;
	}

	private function createStock(Store $store, Product $product, string $quantityOnHand, string $averageCost): void
	{
		$warehouse = (new Warehouse())
			->setName('Warehouse ' . uniqid())
			->setStore($store);
		$stock = (new WarehouseStock())
			->setWarehouse($warehouse)
			->setProduct($product)
			->setQuantityOnHand($quantityOnHand)
			->setAverageCost($averageCost);
		$this->entityManager->persist($warehouse);
		$this->entityManager->persist($stock);
	}

	private function createRecipe(Store $store, Product $output, Product $material, string $quantity): void
	{
		$recipe = (new ProductionRecipe())
			->setName('Recipe ' . uniqid())
			->setStore($store)
			->setProduct($output)
			->setIsDefault(true)
			->setStatus(ActiveStatusEnum::ACTIVE)
			->addItem((new ProductionRecipeItem())->setMaterial($material)->setQuantity($quantity));
		$this->entityManager->persist($recipe);
	}

	private function createUser(string $email): User
	{
		$user = (new User())
			->setEmail($email)
			->setNickname(str_replace(['@', '.'], '-', $email))
			->setFirstName('Admin')
			->setLastName('User')
			->setDateOfBirth(new DateTime('1990-01-01'))
			->setPassword('password')
			->setRoles([RoleEnum::ROLE_SUPER_ADMIN->name]);
		$this->entityManager->persist($user);
		$this->entityManager->flush();

		return $user;
	}
}
