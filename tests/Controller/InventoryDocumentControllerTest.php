<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\InventoryDocument;
use App\Entity\InventoryDocumentLine;
use App\Entity\InventoryReason;
use App\Entity\Order;
use App\Entity\OrderEntry;
use App\Entity\OrderStatus;
use App\Entity\StatusHistory;
use App\Entity\StatusHistoryEntityType;
use App\Entity\Store;
use App\Entity\StockMovement;
use App\Entity\Unit;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Entity\User\UserGroup;
use App\Entity\Warehouse;
use App\Entity\WarehouseStock;
use App\Entity\WarehouseStockBatch;
use App\Entity\Product;
use App\Enum\CostingMethodEnum;
use App\Enum\InventoryDirection;
use App\Enum\InventoryDocumentStatus;
use App\Enum\InventoryDocumentType;
use App\Enum\InventoryReasonType;
use App\Enum\ProductKindEnum;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class InventoryDocumentControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testIndexRequiresAuthenticatedAdminUser(): void
	{
		$this->client->request('GET', '/admin/store/1/inventory-document/');

		self::assertResponseRedirects('/login');
	}

	public function testIndexIsAvailableForAdminUser(): void
	{
		$this->client->loginUser($this->createUser('inventory-document-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('inventory-document-index-' . uniqid());
		$this->createInventoryDocument($store, $warehouse, $product, 'ID-' . uniqid());

		$this->client->request('GET', sprintf('/admin/store/%d/inventory-document/', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertPageTitleContains('Inventory documents');
		self::assertSelectorTextContains('body', 'Inventory documents');
		self::assertSelectorTextContains('body', 'New operation');
		self::assertSelectorTextContains('body', 'Write-off');
		self::assertSelectorTextContains('body', 'Stock adjustment');
	}

	public function testWriteOffOperationCreatesDraftDocumentWithReason(): void
	{
		$this->client->loginUser($this->createUser('inventory-document-write-off-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('inventory-document-write-off-' . uniqid());
		$reason = $this->createInventoryReason($store, 'Damaged unit ' . uniqid(), InventoryReasonType::DAMAGE);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/inventory-document/write-off/new', $store->getId()));
		self::assertResponseIsSuccessful();

		$form = $crawler->selectButton('Create write-off draft')->form();
		$form['inventory_write_off_operation[product]'] = (string) $product->getId();
		$form['inventory_write_off_operation[warehouse]'] = (string) $warehouse->getId();
		$form['inventory_write_off_operation[reason]'] = (string) $reason->getId();
		$form['inventory_write_off_operation[quantity]'] = '2';
		$form['inventory_write_off_operation[number]'] = 'WOF-TEST-' . uniqid();

		$this->client->submit($form);

		$document = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'store' => $store,
			'reason' => $reason,
		]);

		self::assertInstanceOf(InventoryDocument::class, $document);
		self::assertResponseRedirects(sprintf('/admin/store/%d/inventory-document/?id=%d', $store->getId(), $document->getId()));
		self::assertSame(InventoryDocumentType::WRITE_OFF, $document->getType());
		self::assertSame(InventoryDocumentStatus::DRAFT, $document->getStatus());
		self::assertCount(1, $document->getLines());
		self::assertSame(InventoryDirection::OUT, $document->getLines()->first()->getDirection());
	}

	public function testStockkeeperCorrectsOwnWriteOffAfterPostingFails(): void
	{
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct(uniqid('write-off-stockkeeper-'));
		[$otherStore] = $this->createStoreWarehouseAndProduct(uniqid('write-off-other-'));
		$reason = $this->createInventoryReason($store, 'Damage ' . uniqid(), InventoryReasonType::DAMAGE);
		$stock = $this->createWarehouseStock($warehouse, $product, '20.0000', '3.0000');
		$adjustment = $this->createInventoryDocument($store, $warehouse, $product, uniqid('ADJ-'));
		$stockkeeper = $this->createStockkeeper($store);
		$peer = $this->createStockkeeper($store);
		$adjustment->setCreatedBy($stockkeeper);
		$this->entityManager->flush();
		$this->client->loginUser($stockkeeper);
		$basePath = sprintf('/admin/store/%d/inventory-document/', $store->getId());

		$crawler = $this->client->request('GET', $basePath . 'write-off/new');
		$this->client->submit($crawler->selectButton('Create write-off draft')->form([
			'inventory_write_off_operation[product]' => (string) $product->getId(),
			'inventory_write_off_operation[warehouse]' => (string) $warehouse->getId(),
			'inventory_write_off_operation[reason]' => (string) $reason->getId(),
			'inventory_write_off_operation[quantity]' => '21',
			'inventory_write_off_operation[number]' => uniqid('WOF-'),
		]));
		$document = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy(['reason' => $reason]);
		self::assertInstanceOf(InventoryDocument::class, $document);
		self::assertSame($stockkeeper->getId(), $document->getCreatedBy()?->getId());
		$indexPath = $basePath . '?id=' . $document->getId();
		self::assertResponseRedirects($indexPath);

		$crawler = $this->client->followRedirect();
		$this->client->submit($crawler->selectButton('Post')->form(), [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
		self::assertResponseStatusCodeSame(422);
		$payload = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
		self::assertSame('Quantity on hand cannot be negative.', $payload['flashes'][0]['message']);
		self::assertStringContainsString('Available stock: 20', $payload['fragments']['card']);
		self::assertStringContainsString('Edit write-off quantity', $payload['fragments']['card']);
		$entityManager = static::getContainer()->get(EntityManagerInterface::class);
		self::assertSame('20.0000', $entityManager->find(WarehouseStock::class, $stock->getId())->getQuantityOnHand());
		self::assertSame(InventoryDocumentStatus::DRAFT, $entityManager->find(InventoryDocument::class, $document->getId())->getStatus());

		$crawler = $this->client->request('GET', $indexPath);
		$editLink = $crawler->selectLink('Edit write-off quantity')->link();
		$editPath = $basePath . $document->getId() . '/write-off/edit';
		$crawler = $this->client->click($editLink);
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('main', 'Available stock: 20');
		$crawler = $this->client->submit($crawler->selectButton('Save')->form(), ['form[_token]' => 'invalid']);
		self::assertResponseStatusCodeSame(422);
		$editForm = $crawler->selectButton('Save')->form(['form[quantity]' => '20']);
		$this->client->submit($editForm);
		self::assertResponseRedirects($indexPath);
		$edited = static::getContainer()->get(EntityManagerInterface::class)->find(InventoryDocument::class, $document->getId());
		self::assertSame('20.0000', $edited->getLines()->first()->getQuantity());

		$this->client->submit($editForm, ['form[quantity]' => '19']);
		self::assertResponseStatusCodeSame(409);
		$this->client->request('GET', $basePath . $adjustment->getId() . '/write-off/edit');
		self::assertResponseStatusCodeSame(403);
		$this->client->request('GET', sprintf('/admin/store/%d/inventory-document/%d/write-off/edit', $otherStore->getId(), $document->getId()));
		self::assertResponseStatusCodeSame(403);

		$this->client->loginUser($peer);
		$this->client->request('GET', $indexPath);
		self::assertSelectorNotExists(sprintf('a[href="%s"]', $editPath));
		$this->client->submit($editForm);
		self::assertResponseStatusCodeSame(403);

		$this->client->loginUser($stockkeeper);
		$crawler = $this->client->request('GET', $indexPath);
		$this->client->submit($crawler->selectButton('Post')->form(), [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
		self::assertResponseIsSuccessful();
		$entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$posted = $entityManager->find(InventoryDocument::class, $document->getId());
		self::assertSame(InventoryDocumentStatus::POSTED, $posted->getStatus());
		self::assertCount(1, $posted->getLines()->first()->getStockMovements());
		self::assertSame('0.0000', $entityManager->find(WarehouseStock::class, $stock->getId())->getQuantityOnHand());
		$this->client->request('GET', $indexPath);
		self::assertSelectorNotExists(sprintf('a[href="%s"]', $editPath));
		$this->client->submit($editForm);
		self::assertResponseStatusCodeSame(403);
	}

	public function testManualOperationFormsRender(): void
	{
		$this->client->loginUser($this->createUser('inventory-document-operations-admin-' . uniqid() . '@example.com'));
		[$store] = $this->createStoreWarehouseAndProduct('inventory-document-operations-' . uniqid());
		$this->createInventoryReason($store, 'Cycle count ' . uniqid(), InventoryReasonType::INVENTORY_COUNT);
		$this->createInventoryReason($store, 'Transfer reason ' . uniqid(), InventoryReasonType::TRANSFER);
		$this->createInventoryReason($store, 'Return reason ' . uniqid(), InventoryReasonType::RETURN);

		foreach ([
			'stock-adjustment/new' => 'New stock adjustment',
			'transfer/new' => 'New transfer',
			'customer-return/new' => 'New customer return',
			'supplier-return/new' => 'New supplier return',
		] as $path => $title) {
			$this->client->request('GET', sprintf('/admin/store/%d/inventory-document/%s', $store->getId(), $path));

			self::assertResponseIsSuccessful();
			self::assertSelectorTextContains('body', $title);
		}
	}

	#[DataProvider('customerReturnShipmentHistory')]
	public function testCustomerReturnFormUsesPostedShipmentCost(array $shipmentCosts, ?string $expectedUnitCost): void
	{
		$this->client->loginUser($this->createUser('inventory-customer-return-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('inventory-customer-return-' . uniqid());
		$stock = $this->createWarehouseStock($warehouse, $product, '5.0000', '80.0000');
		$order = (new Order())
			->setStore($store)
			->setNumber('SO-' . uniqid())
			->setStatus(OrderStatus::SHIPPED)
			->setCurrency($store->getBaseCurrency())
			->setCustomerNameSnapshot('Customer');
		$entry = (new OrderEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity('4.0000')
			->setShippedQuantity('4.0000')
			->setProductNameSnapshot($product->getName())
			->setProductCodeSnapshot($product->getCode())
			->setUnitCodeSnapshot('pc')
			->setUnitNameSnapshot('Piece');
		$order->addOrderEntry($entry);
		$this->entityManager->persist($order);
		$this->entityManager->persist($entry);

		$this->createShipmentHistory($order, $entry, $stock, InventoryDocumentStatus::POSTED, $shipmentCosts);
		$this->createShipmentHistory($order, $entry, $stock, InventoryDocumentStatus::CANCELED, ['-4.0000' => '99.0000']);
		$this->entityManager->flush();

		$basePath = sprintf('/admin/store/%d/inventory-document', $store->getId());
		$crawler = $this->client->request('GET', $basePath . '/customer-return/new');
		self::assertResponseIsSuccessful();
		$number = 'CRN-' . uniqid();
		$this->client->submit($crawler->selectButton('Create customer return draft')->form([
			'inventory_customer_return_operation[orderEntry]' => (string) $entry->getId(),
			'inventory_customer_return_operation[quantity]' => '2',
			'inventory_customer_return_operation[number]' => $number,
		]));

		$document = static::getContainer()->get(EntityManagerInterface::class)
			->getRepository(InventoryDocument::class)->findOneBy(['number' => $number]);
		self::assertInstanceOf(InventoryDocument::class, $document);
		$documentId = $document->getId();
		self::assertResponseRedirects(sprintf('%s/?id=%d', $basePath, $documentId));
		self::assertSame(InventoryDocumentStatus::DRAFT, $document->getStatus());

		$crawler = $this->client->request('GET', sprintf('%s/%d/show', $basePath, $documentId));
		self::assertResponseIsSuccessful();
		$this->client->submit($crawler->selectButton('Post')->form(), [], [
			'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
			'HTTP_ACCEPT' => 'application/json',
		]);
		self::assertResponseStatusCodeSame($expectedUnitCost === null ? 422 : 200);

		$entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$entityManager->clear();
		$postedDocument = $entityManager->find(InventoryDocument::class, $documentId);
		$line = $postedDocument->getLines()->first();
		if ($expectedUnitCost === null) {
			$payload = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
			self::assertContains('Customer return requires complete shipment cost history.', array_column($payload['flashes'], 'message'));
			self::assertSame(InventoryDocumentStatus::DRAFT, $postedDocument->getStatus());
			self::assertCount(0, $line->getStockMovements());
			self::assertSame('5.0000', $entityManager->find(WarehouseStock::class, $stock->getId())->getQuantityOnHand());

			return;
		}

		self::assertSame(InventoryDocumentStatus::POSTED, $postedDocument->getStatus());
		self::assertSame($expectedUnitCost, $line->getUnitPriceBase());
		self::assertCount(1, $line->getStockMovements());
		$movement = $line->getStockMovements()->first();
		self::assertSame('2.0000', $movement->getQuantityChange());
		self::assertSame($expectedUnitCost, $movement->getUnitCost());
		self::assertSame('7.0000', $movement->getBalanceAfter());
		self::assertSame('2.0000', $movement->getWarehouseStockBatch()->getRemainingQuantity());
		self::assertSame($expectedUnitCost, $movement->getWarehouseStockBatch()->getUnitCost());
		self::assertSame('67.1429', $movement->getWarehouseStock()->getAverageCost());
	}

	public static function customerReturnShipmentHistory(): iterable
	{
		yield 'weighted cost across shipment movements' => [['-1.0000' => '20.0000', '-3.0000' => '40.0000'], '35.0000'];
		yield 'incomplete shipment movements' => [['-1.0000' => '20.0000'], null];
	}

	/**
	 * @param array<string, string> $costsByQuantityChange
	 */
	private function createShipmentHistory(Order $order, OrderEntry $entry, WarehouseStock $stock, InventoryDocumentStatus $status, array $costsByQuantityChange): void
	{
		$shipment = (new InventoryDocument())
			->setStore($order->getStore())
			->setNumber('SHP-' . uniqid())
			->setType(InventoryDocumentType::SALE_SHIPMENT)
			->setStatus($status)
			->setPostedAt(new DateTimeImmutable())
			->setOrder($order);
		$line = (new InventoryDocumentLine())
			->setProduct($entry->getProduct())
			->setWarehouse($entry->getWarehouse())
			->setWarehouseStock($stock)
			->setDirection(InventoryDirection::OUT)
			->setQuantity('4.0000')
			->setOrderEntry($entry);
		$shipment->addLine($line);
		$this->entityManager->persist($shipment);

		foreach ($costsByQuantityChange as $quantityChange => $cost) {
			$movement = (new StockMovement())
				->setWarehouseStock($stock)
				->setQuantityChange($quantityChange)
				->setUnitCost($cost);
			$line->addStockMovement($movement);
			$this->entityManager->persist($movement);
		}
	}

	public function testShowDisplaysHeaderLinesAndStockMovements(): void
	{
		$this->client->loginUser($this->createUser('inventory-document-show-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('inventory-document-show-' . uniqid());
		$document = $this->createInventoryDocument($store, $warehouse, $product, 'ID-SHOW-' . uniqid(), InventoryDocumentStatus::POSTED);
		$line = $document->getLines()->first();
		$warehouseStock = $this->createWarehouseStock($warehouse, $product, '5.0000', '4.0000');
		$movement = (new StockMovement())
			->setWarehouseStock($warehouseStock)
			->setQuantityChange('2.0000')
			->setUnitCost('4.0000')
			->setBalanceAfter('5.0000');
		$line->setWarehouseStock($warehouseStock);
		$line->addStockMovement($movement);
		$this->entityManager->persist($movement);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf(
			'/admin/store/%d/inventory-document/%d/show',
			$store->getId(),
			$document->getId()
		));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', (string) $document->getNumber());
		self::assertSelectorTextContains('body', $product->getName());
		self::assertSelectorTextContains('body', $warehouse->getName());
		self::assertSelectorTextContains('body', 'Stock movements');
		self::assertSelectorTextContains('body', '5');
	}

	public function testShowRejectsInventoryDocumentFromAnotherStore(): void
	{
		$this->client->loginUser($this->createUser('inventory-document-scope-admin-' . uniqid() . '@example.com'));
		[$store] = $this->createStoreWarehouseAndProduct('inventory-document-scope-' . uniqid());
		[$anotherStore, $warehouse, $product] = $this->createStoreWarehouseAndProduct('inventory-document-other-' . uniqid());
		$document = $this->createInventoryDocument($anotherStore, $warehouse, $product, 'ID-SCOPE-' . uniqid());

		$this->client->request('GET', sprintf(
			'/admin/store/%d/inventory-document/%d/show',
			$store->getId(),
			$document->getId()
		));

		self::assertResponseStatusCodeSame(404);
	}

	public function testHistoryDisplaysStatusTimeline(): void
	{
		$this->client->loginUser($this->createUser('inventory-document-history-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('inventory-document-history-' . uniqid());
		$document = $this->createInventoryDocument($store, $warehouse, $product, 'ID-HISTORY-' . uniqid());
		$this->createStatusHistory($store, $document, 'draft', 'posted', 'Posted from test');

		$this->client->request('GET', sprintf(
			'/admin/store/%d/inventory-document/%d/history',
			$store->getId(),
			$document->getId()
		));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', 'draft -> posted');
		self::assertSelectorTextContains('body', 'Posted from test');
	}

	public function testPostActionPostsDraftDocument(): void
	{
		$this->client->loginUser($this->createUser('inventory-document-post-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('inventory-document-post-' . uniqid());
		$document = $this->createInventoryDocument($store, $warehouse, $product, 'ID-POST-' . uniqid());

		$crawler = $this->client->request('GET', sprintf(
			'/admin/store/%d/inventory-document/%d/show',
			$store->getId(),
			$document->getId()
		));
		self::assertResponseIsSuccessful();

		$this->client->submit($crawler->selectButton('Post')->form());

		self::assertResponseRedirects(sprintf('/admin/store/%d/inventory-document/?id=%d', $store->getId(), $document->getId()));

		$postedDocument = $this->entityManager->getRepository(InventoryDocument::class)->find($document->getId());

		self::assertInstanceOf(InventoryDocument::class, $postedDocument);
		self::assertSame(InventoryDocumentStatus::POSTED, $postedDocument->getStatus());
		self::assertCount(1, $postedDocument->getLines()->first()->getStockMovements());
	}

	#[DataProvider('reversalCostingMethods')]
	public function testStockCostAfterReversingAnIncomingDocument(CostingMethodEnum $method, string $expectedCost): void
	{
		$this->client->loginUser($this->createUser('inventory-reversal-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('inventory-reversal-' . uniqid());
		$store->setCostingMethod($method);
		$documentPaths = [];

		foreach (['100.0000', '300.0000'] as $unitCost) {
			$document = $this->createInventoryDocument($store, $warehouse, $product, 'ID-REV-' . uniqid());
			$total = bcmul('10', $unitCost, 4);
			$document->setTotalAmount($total)->setTotalAmountBase($total);
			$document->getLines()->first()
				->setQuantity('10.0000')
				->setUnitPrice($unitCost)
				->setUnitPriceBase($unitCost)
				->setTotalPrice($total)
				->setTotalPriceBase($total);
			$this->entityManager->flush();
			$documentPaths[] = sprintf('/admin/store/%d/inventory-document/%d/show', $store->getId(), $document->getId());
		}

		foreach ($documentPaths as $path) {
			$crawler = $this->client->request('GET', $path);
			self::assertResponseIsSuccessful();
			$this->client->submit($crawler->selectButton('Post')->form());
			self::assertResponseRedirects();
		}

		$crawler = $this->client->request('GET', $documentPaths[1]);
		self::assertResponseIsSuccessful();
		$this->client->submit($crawler->selectButton('Cancel')->form());
		self::assertResponseRedirects();

		$this->entityManager->clear();
		$stock = $this->entityManager->getRepository(WarehouseStock::class)->findOneBy([
			'warehouse' => $warehouse->getId(),
			'product' => $product->getId(),
		]);
		self::assertInstanceOf(WarehouseStock::class, $stock);
		self::assertSame('10.0000', $stock->getQuantityOnHand());
		$batches = $this->entityManager->getRepository(WarehouseStockBatch::class)->findOpenByWarehouseStock($stock);
		self::assertCount(1, $batches);
		self::assertSame('10.0000', $batches[0]->getRemainingQuantity());
		self::assertSame('100.0000', $batches[0]->getUnitCost());
		self::assertSame('1000.0000', bcmul($batches[0]->getRemainingQuantity(), $batches[0]->getUnitCost(), 4));

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/warehouse/stock/%d/show', $store->getId(), $stock->getId()));
		self::assertResponseIsSuccessful();
		self::assertSame($expectedCost, $crawler->filter('tr')->reduce(
			static fn ($row): bool => $row->filter('th')->count() === 1 && $row->filter('th')->text() === 'Average cost',
		)->filter('td')->text());
		self::assertSame($expectedCost . '00', $stock->getAverageCost());
		if ($method === CostingMethodEnum::FIFO) {
			self::assertSame('1000.0000', bcmul($stock->getQuantityOnHand(), $stock->getAverageCost(), 4));
		}
	}

	public static function reversalCostingMethods(): iterable
	{
		yield 'FIFO values the remaining batch' => [CostingMethodEnum::FIFO, '100.00'];
		yield 'moving average keeps its previous cost' => [CostingMethodEnum::AVERAGE_COST, '200.00'];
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

	private function createStockkeeper(Store $store): User
	{
		$group = $this->entityManager->getRepository(UserGroup::class)->findOneBy(['code' => 'stockkeeper']);
		self::assertInstanceOf(UserGroup::class, $group);
		$user = $this->createUser(uniqid('stockkeeper-') . '@example.com');
		$user->setRoles([RoleEnum::ROLE_USER->name])->addGroup($group)->addManagerStore($store);
		$this->entityManager->flush();

		return $user;
	}

	/**
	 * @return array{Store, Warehouse, Product}
	 */
	private function createStoreWarehouseAndProduct(string $slug): array
	{
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($this->createCurrency());
		$category = (new Category())
			->setStore($store)
			->setName('Category ' . $slug)
			->setLevel(1);
		$unit = (new Unit())
			->setStore($store)
			->setCode('pc-' . substr(md5($slug), 0, 8))
			->setName('Piece')
			->setPrecision(0);
		$warehouse = (new Warehouse())
			->setStore($store)
			->setName('Warehouse ' . $slug);
		$product = (new Product())
			->setStore($store)
			->setCategory($category)
			->setUnit($unit)
			->setName('Product ' . $slug)
			->setCode('product-' . substr(md5($slug), 0, 8))
			->setCanBeSold(true)
			->setCanBePurchased(true)
			->setCanBeManufactured(false)
			->setProductKind(ProductKindEnum::FINISHED_PRODUCT);

		$this->entityManager->persist($store);
		$this->entityManager->persist($category);
		$this->entityManager->persist($unit);
		$this->entityManager->persist($warehouse);
		$this->entityManager->persist($product);
		$this->entityManager->flush();

		return [$store, $warehouse, $product];
	}

	private function createInventoryDocument(
		Store $store,
		Warehouse $warehouse,
		Product $product,
		string $number,
		InventoryDocumentStatus $status = InventoryDocumentStatus::DRAFT,
	): InventoryDocument {
		$document = (new InventoryDocument())
			->setStore($store)
			->setNumber($number)
			->setType(InventoryDocumentType::STOCK_ADJUSTMENT)
			->setStatus($status)
			->setCurrency($store->getBaseCurrency())
			->setExchangeRateToBase('1.00000000')
			->setTotalAmount('8.0000')
			->setTotalAmountBase('8.0000')
			->setReason($this->createInventoryReason($store, 'Stock adjustment ' . $number, InventoryReasonType::STOCK_ADJUSTMENT))
			->setComment('Inventory document test');

		if ($status === InventoryDocumentStatus::POSTED) {
			$document->setPostedAt(new DateTimeImmutable());
		}

		if ($status === InventoryDocumentStatus::CANCELED) {
			$document->setCanceledAt(new DateTimeImmutable());
		}

		$document->addLine((new InventoryDocumentLine())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setDirection(InventoryDirection::IN)
			->setQuantity('2.0000')
			->setUnitPrice('4.0000')
			->setUnitPriceBase('4.0000')
			->setTotalPrice('8.0000')
			->setTotalPriceBase('8.0000'));

		$this->entityManager->persist($document);
		$this->entityManager->flush();

		return $document;
	}

	private function createInventoryReason(Store $store, string $name, InventoryReasonType $type): InventoryReason
	{
		$inventoryReason = (new InventoryReason())
			->setStore($store)
			->setName($name)
			->setType($type);

		$this->entityManager->persist($inventoryReason);
		$this->entityManager->flush();

		return $inventoryReason;
	}

	private function createWarehouseStock(Warehouse $warehouse, Product $product, string $quantity, string $averageCost): WarehouseStock
	{
		$warehouseStock = (new WarehouseStock())
			->setWarehouse($warehouse)
			->setProduct($product)
			->setQuantityOnHand($quantity)
			->setAverageCost($averageCost);

		$this->entityManager->persist($warehouseStock);
		$this->entityManager->flush();

		return $warehouseStock;
	}

	private function createStatusHistory(
		Store $store,
		InventoryDocument $document,
		?string $oldStatus,
		string $newStatus,
		string $comment,
	): StatusHistory {
		$history = (new StatusHistory())
			->setStore($store)
			->setEntityType(StatusHistoryEntityType::INVENTORY_DOCUMENT)
			->setEntityId((int) $document->getId())
			->setOldStatus($oldStatus)
			->setNewStatus($newStatus)
			->setComment($comment)
			->setChangedAt(new DateTimeImmutable());

		$this->entityManager->persist($history);
		$this->entityManager->flush();

		return $history;
	}

	private function createCurrency(): Currency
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
		$this->entityManager->flush();

		return $currency;
	}
}
