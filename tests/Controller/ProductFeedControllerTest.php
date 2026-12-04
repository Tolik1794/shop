<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Product;
use App\Entity\ProductFeed;
use App\Entity\ProductPrice;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Entity\Warehouse;
use App\Entity\WarehouseStock;
use App\Enum\ActiveStatusEnum;
use App\Enum\ProductPriceTypeEnum;
use App\Manager\ProductFeedManager;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use SimpleXMLElement;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ProductFeedControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testAdminIndexRequiresAuthentication(): void
	{
		$this->client->request('GET', '/admin/store/1/product-feed/');

		self::assertResponseRedirects('/login');
	}

	public function testMalformedTokenDoesNotMatchTheRoute(): void
	{
		$this->client->request('GET', '/feed/' . str_repeat('a', 32) . '/short.xml');

		self::assertResponseStatusCodeSame(404);
	}

	public function testUnknownFeedReturns404(): void
	{
		$this->skipWithoutFeedTable();

		$this->client->request('GET', $this->feedUrl(str_repeat('a', 32), str_repeat('b', 64)));

		self::assertResponseStatusCodeSame(404);
	}

	public function testFeedIsServedOnlyWithValidTokenWhileActive(): void
	{
		$this->skipWithoutFeedTable();

		$store = $this->persistStore();
		$product = $this->persistProduct($store);
		$otherStoreProduct = $this->persistProduct($this->persistStore());
		$this->entityManager->flush();

		$feed = (new ProductFeed())->setName('Prom ' . uniqid());
		$token = $this->manager()->create($feed, $store);

		$this->client->request('GET', $this->feedUrl((string) $feed->getPublicId(), $token));

		self::assertResponseIsSuccessful();
		self::assertStringContainsString('application/xml', (string) $this->client->getResponse()->headers->get('Content-Type'));
		$xml = new SimpleXMLElement((string) $this->client->getResponse()->getContent());
		$offerIds = array_map('strval', $xml->xpath('//offer/@id'));
		self::assertContains($product->getPublicId(), $offerIds);
		self::assertNotContains($otherStoreProduct->getPublicId(), $offerIds);
		$offer = $xml->xpath(sprintf('//offer[@id="%s"]', $product->getPublicId()))[0];
		self::assertSame('true', (string) $offer['available']);
		self::assertSame('100.00', (string) $offer->price);
		self::assertSame('4', (string) $offer->stock_quantity);

		$this->client->request('GET', $this->feedUrl((string) $feed->getPublicId(), str_repeat('0', 64)));
		self::assertResponseStatusCodeSame(404);

		$previousToken = $token;
		$token = $this->manager()->rotateToken($this->reload($feed));
		$this->client->request('GET', $this->feedUrl((string) $feed->getPublicId(), $previousToken));
		self::assertResponseStatusCodeSame(404);
		$this->client->request('GET', $this->feedUrl((string) $feed->getPublicId(), $token));
		self::assertResponseIsSuccessful();

		$this->manager()->changeStatus($this->reload($feed), ActiveStatusEnum::INACTIVE);
		$this->client->request('GET', $this->feedUrl((string) $feed->getPublicId(), $token));
		self::assertResponseStatusCodeSame(404);
	}

	public function testAdminCreatesFeedSeesLinkOnceThenReplacesAndDisablesIt(): void
	{
		$this->skipWithoutFeedTable();

		$store = $this->persistStore();
		$user = $this->persistUser(RoleEnum::ROLE_SUPER_ADMIN);
		$this->entityManager->flush();
		$indexUrl = sprintf('/admin/store/%d/product-feed/', $store->getId());
		$this->client->loginUser($user);

		$crawler = $this->client->request('GET', $indexUrl . 'new');
		self::assertResponseIsSuccessful();
		$this->client->submit($crawler->filter('form')->form(['product_feed[name]' => 'Prom']));
		self::assertResponseRedirects();
		$linkUrl = (string) $this->client->getResponse()->headers->get('Location');

		$this->client->request('GET', $linkUrl);
		self::assertResponseIsSuccessful();
		$firstFeedUrl = $this->extractFeedUrl();

		// The plaintext link is revealed only once.
		$this->client->request('GET', $linkUrl);
		self::assertResponseRedirects($indexUrl);

		$this->client->request('GET', $firstFeedUrl);
		self::assertResponseIsSuccessful();

		$crawler = $this->client->request('GET', $indexUrl);
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('table', 'Prom');
		$this->client->submit($crawler->filter('form[action$="/rotate"]')->form());
		$this->client->followRedirect();
		self::assertResponseIsSuccessful();
		$secondFeedUrl = $this->extractFeedUrl();
		self::assertNotSame($firstFeedUrl, $secondFeedUrl);

		$this->client->request('GET', $firstFeedUrl);
		self::assertResponseStatusCodeSame(404);
		$this->client->request('GET', $secondFeedUrl);
		self::assertResponseIsSuccessful();

		$crawler = $this->client->request('GET', $indexUrl);
		$this->client->submit($crawler->filter('form[action$="/status"]')->form());
		self::assertResponseRedirects($indexUrl);
		$this->client->request('GET', $secondFeedUrl);
		self::assertResponseStatusCodeSame(404);
	}

	public function testDuplicateFeedNameIsRejected(): void
	{
		$this->skipWithoutFeedTable();

		$store = $this->persistStore();
		$user = $this->persistUser(RoleEnum::ROLE_SUPER_ADMIN);
		$this->entityManager->flush();
		$this->manager()->create((new ProductFeed())->setName('Prom'), $store);
		$this->client->loginUser($user);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/product-feed/new', $store->getId()));
		$this->client->submit($crawler->filter('form')->form(['product_feed[name]' => 'Prom']));

		self::assertResponseStatusCodeSame(422);
	}

	public function testManagerWithoutFeedPermissionIsDenied(): void
	{
		$this->skipWithoutFeedTable();

		$store = $this->persistStore();
		$user = $this->persistUser(RoleEnum::ROLE_STORE_MANAGER)->addManagerStore($store);
		$this->entityManager->flush();
		$this->client->loginUser($user);

		$this->client->request('GET', sprintf('/admin/store/%d/product-feed/', $store->getId()));

		self::assertResponseStatusCodeSame(403);
	}

	public function testFeedOfAnotherStoreCannotBeChanged(): void
	{
		$this->skipWithoutFeedTable();

		$store = $this->persistStore();
		$otherStore = $this->persistStore();
		$user = $this->persistUser(RoleEnum::ROLE_SUPER_ADMIN);
		$this->entityManager->flush();
		$feed = (new ProductFeed())->setName('Other store feed');
		$this->manager()->create($feed, $otherStore);
		$this->client->loginUser($user);

		$this->client->request('POST', sprintf('/admin/store/%d/product-feed/%d/rotate', $store->getId(), $feed->getId()));

		self::assertResponseStatusCodeSame(404);
	}

	public function testFeedOfInactiveStoreReturns404(): void
	{
		$this->skipWithoutFeedTable();

		$store = $this->persistStore()->setStatus(ActiveStatusEnum::INACTIVE);
		$this->entityManager->flush();

		$feed = (new ProductFeed())->setName('Prom ' . uniqid());
		$token = $this->manager()->create($feed, $store);

		$this->client->request('GET', $this->feedUrl((string) $feed->getPublicId(), $token));

		self::assertResponseStatusCodeSame(404);
	}

	private function manager(): ProductFeedManager
	{
		return static::getContainer()->get(ProductFeedManager::class);
	}

	/** Every request resets Doctrine, so entities held by the test must be loaded again before reuse. */
	private function reload(ProductFeed $feed): ProductFeed
	{
		return $this->manager()->find($feed->getId());
	}

	private function extractFeedUrl(): string
	{
		$matched = preg_match('#/feed/[a-f0-9]{32}/[a-f0-9]{64}\.xml#', (string) $this->client->getResponse()->getContent(), $matches);
		self::assertSame(1, $matched, 'The link page must show the feed URL.');

		return $matches[0];
	}

	private function persistUser(RoleEnum $role): User
	{
		$email = 'feed-' . uniqid() . '@example.com';
		$user = (new User())
			->setEmail($email)
			->setNickname(str_replace(['@', '.'], '-', $email))
			->setFirstName('Feed')
			->setLastName('Tester')
			->setDateOfBirth(new DateTime('1990-01-01'))
			->setPassword('password')
			->setRoles([$role->name]);
		$this->entityManager->persist($user);

		return $user;
	}

	private function feedUrl(string $publicId, string $token): string
	{
		return sprintf('/feed/%s/%s.xml', $publicId, $token);
	}

	private function skipWithoutFeedTable(): void
	{
		$schema = $this->entityManager->getConnection()->createSchemaManager();
		if (!$schema->tablesExist(['product_feed'])) {
			self::markTestSkipped('The test database has not applied the product feed migration yet.');
		}
	}

	private function persistStore(): Store
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find('UAH');
		if (!$currency instanceof Currency) {
			$currency = (new Currency())->setCode('UAH')->setName('Ukrainian hryvnia')->setSymbol('UAH')->setDecimalPlaces(2);
			$this->entityManager->persist($currency);
		}

		$slug = 'feed-store-' . uniqid();
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setStatus(ActiveStatusEnum::ACTIVE)
			->setBaseCurrency($currency);
		$this->entityManager->persist($store);

		return $store;
	}

	private function persistProduct(Store $store): Product
	{
		$category = (new Category())->setStore($store)->setName('Chairs ' . uniqid())->setLevel(1);
		$this->entityManager->persist($category);

		$unit = (new Unit())->setStore($store)->setCode('pcs-' . uniqid())->setName('pcs')->setPrecision(0);
		$this->entityManager->persist($unit);

		$product = (new Product())
			->setStore($store)
			->setCategory($category)
			->setUnit($unit)
			->setName('Product ' . uniqid())
			->setCode('CHAIR-' . uniqid())
			->setCanBeSold(true)
			->setCanBePurchased(false)
			->setCanBeManufactured(false);
		$this->entityManager->persist($product);

		$price = (new ProductPrice())
			->setType(ProductPriceTypeEnum::REGULAR)
			->setPrice('100.0000')
			->setPriceBase('100.0000')
			->setValidFrom(new DateTimeImmutable('-1 day'))
			->setProduct($product)
			->setCurrency($store->getBaseCurrency())
			->setStore($store);
		$this->entityManager->persist($price);

		$warehouse = (new Warehouse())->setStore($store)->setName('WH ' . uniqid());
		$this->entityManager->persist($warehouse);
		$stock = (new WarehouseStock())
			->setWarehouse($warehouse)
			->setProduct($product)
			->setAverageCost('10.0000')
			->setQuantityOnHand('5.0000')
			->setReservedQuantity('1.0000');
		$this->entityManager->persist($stock);

		return $product;
	}
}
