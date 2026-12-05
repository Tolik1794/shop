<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\ExchangeRate;
use App\Entity\InventoryDocument;
use App\Entity\Order;
use App\Entity\OrderEntry;
use App\Entity\OrderEntryFulfillmentSource;
use App\Entity\OrderHistory;
use App\Entity\OrderStatus;
use App\Entity\Payment;
use App\Entity\Permission;
use App\Entity\ProductionOrder;
use App\Entity\ProductionOrderStatus;
use App\Entity\ProductionRecipe;
use App\Entity\ProductionRecipeItem;
use App\Entity\StockReservation;
use App\Entity\StockReservationStatus;
use App\Entity\Product;
use App\Entity\StockMovement;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Entity\User\UserGroup;
use App\Entity\User\UserPermissionOverride;
use App\Entity\Warehouse;
use App\Entity\WarehouseStock;
use App\Entity\WarehouseStockBatch;
use App\Enum\CostingMethodEnum;
use App\Enum\InventoryDirection;
use App\Enum\InventoryDocumentStatus;
use App\Enum\InventoryDocumentType;
use App\Enum\PaymentDirectionEnum;
use App\Enum\PaymentStatusEnum;
use App\Enum\PermissionOverrideEffect;
use App\Enum\ProductKindEnum;
use App\Service\StockReservationService;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\Response;

class OrderShipmentControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testShipActionCreatesDraftSaleShipmentAndPostingShipsOrder(): void
	{
		$this->client->loginUser($this->createUser('order-shipment-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('order-shipment-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '2.0000', '0.0000');
		$this->createWarehouseStock($warehouse, $product, '2.0000', '6.0000');

		$crawler = $this->client->request('GET', sprintf(
			'/admin/store/%d/order/%d/show',
			$store->getId(),
			$order->getId(),
		));
		self::assertResponseIsSuccessful();
		self::assertGreaterThan(0, $crawler->selectButton('Ship')->count());

		// The Ship button opens the selective shipment modal; submit its form (quantities default to the
		// remaining quantity of each position, so this ships everything that is left).
		$this->client->submit($crawler->selectButton('Create shipment')->form());

		$document = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'order' => $order,
			'type' => InventoryDocumentType::SALE_SHIPMENT,
		]);

		self::assertInstanceOf(InventoryDocument::class, $document);
		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d&page=1', $store->getId(), $order->getId()));
		self::assertSame(InventoryDocumentStatus::DRAFT, $document->getStatus());
		self::assertSame($store->getId(), $document->getStore()?->getId());
		self::assertSame($order->getId(), $document->getOrder()?->getId());
		self::assertSame($store->getBaseCurrency()?->getCode(), $document->getCurrency()?->getCode());
		self::assertSame('1.00000000', $document->getExchangeRateToBase());
		self::assertCount(1, $document->getLines());

		$line = $document->getLines()->first();

		self::assertSame(InventoryDirection::OUT, $line->getDirection());
		self::assertSame('2.0000', $line->getQuantity());
		self::assertSame('10.0000', $line->getUnitPrice());
		self::assertSame('10.0000', $line->getUnitPriceBase());
		self::assertSame($order->getOrderEntries()->first()->getId(), $line->getOrderEntry()?->getId());

		$this->client->request('GET', sprintf(
			'/admin/store/%d/order/%d/show',
			$store->getId(),
			$order->getId(),
		));
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', 'Inventory documents');
		self::assertSelectorTextContains('body', (string) $document->getNumber());

		$this->client->request('GET', sprintf(
			'/admin/store/%d/inventory-document/%d/show',
			$store->getId(),
			$document->getId(),
		));
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', 'Order ' . $order->getNumber());
		$this->client->submit($this->client->getCrawler()->selectButton('Post')->form());
		self::assertResponseRedirects(sprintf('/admin/store/%d/inventory-document/?id=%d', $store->getId(), $document->getId()));

		$this->entityManager->clear();
		$shippedOrder = $this->entityManager->getRepository(Order::class)->find($order->getId());
		$warehouseStock = $this->entityManager->getRepository(WarehouseStock::class)->findOneBy([
			'warehouse' => $warehouse,
			'product' => $product,
		]);

		self::assertInstanceOf(Order::class, $shippedOrder);
		self::assertInstanceOf(WarehouseStock::class, $warehouseStock);
		self::assertSame(OrderStatus::SHIPPED, $shippedOrder->getStatus());
		self::assertSame('2.0000', $shippedOrder->getOrderEntries()->first()->getShippedQuantity());
		self::assertSame('0.0000', $warehouseStock->getQuantityOnHand());

		$crawler = $this->client->request('GET', sprintf(
			'/admin/store/%d/order/%d/show',
			$store->getId(),
			$order->getId(),
		));
		self::assertResponseIsSuccessful();
		self::assertGreaterThan(0, $crawler->selectButton('Mark delivered')->count());

		$this->client->submit($crawler->selectButton('Mark delivered')->form());
		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d&page=1', $store->getId(), $order->getId()));

		$crawler = $this->client->request('GET', sprintf(
			'/admin/store/%d/order/%d/show',
			$store->getId(),
			$order->getId(),
		));
		self::assertResponseIsSuccessful();
		self::assertGreaterThan(0, $crawler->selectButton('Complete')->count());

		$this->client->submit($crawler->selectButton('Complete')->form());
		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d&page=1', $store->getId(), $order->getId()));

		$this->entityManager->clear();
		$deliveredOrder = $this->entityManager->getRepository(Order::class)->find($order->getId());

		self::assertInstanceOf(Order::class, $deliveredOrder);
		self::assertSame(OrderStatus::DELIVERED, $deliveredOrder->getStatus());
	}

	#[DataProvider('returnToDraftActions')]
	public function testReturnToDraftInvalidatesShipmentAndAllowsNewShipmentAfterConfirmation(string $action, int $submissions): void
	{
		$this->client->loginUser($this->createUser('shipment-reset-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('shipment-reset-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::DRAFT, '2.0000', '0.0000');
		$stock = $this->createWarehouseStock($warehouse, $product, '2.0000', '6.0000');
		$batch = (new WarehouseStockBatch())
			->setInitialQuantity('2.0000')
			->setRemainingQuantity('2.0000')
			->setUnitCost('6.0000')
			->setReceivedAt(new DateTimeImmutable());
		$stock->addWarehouseStockBatch($batch);
		$this->entityManager->persist($batch);
		$this->entityManager->flush();

		$orderPath = sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId());
		$this->submitQuickAction($this->client->request('GET', $orderPath)->selectButton('Confirm')->form());
		self::assertResponseIsSuccessful();
		self::assertSame('2.0000', $this->entityManager->find(WarehouseStock::class, $stock->getId())->getReservedQuantity());
		$oldShipment = $this->createShipmentThroughAdmin($orderPath, $order);
		$oldShipmentPath = sprintf('/admin/store/%d/inventory-document/%d/show', $store->getId(), $oldShipment->getId());
		$oldPostForm = $this->client->request('GET', $oldShipmentPath)->selectButton('Post')->form();

		for ($submission = 0; $submission < $submissions; ++$submission) {
			$this->submitQuickAction($this->client->request('GET', $orderPath)->selectButton($action)->form());
			self::assertResponseIsSuccessful();
		}

		$this->entityManager->clear();
		$oldShipment = $this->entityManager->find(InventoryDocument::class, $oldShipment->getId());
		self::assertSame(InventoryDocumentStatus::CANCELED, $oldShipment->getStatus());
		self::assertSame(0, $this->client->request('GET', $oldShipmentPath)->selectButton('Post')->count());
		$this->submitQuickAction($oldPostForm);
		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

		$this->entityManager->clear();
		$order = $this->entityManager->find(Order::class, $order->getId());
		$stock = $this->entityManager->find(WarehouseStock::class, $stock->getId());
		$batch = $this->entityManager->find(WarehouseStockBatch::class, $batch->getId());
		$oldShipment = $this->entityManager->find(InventoryDocument::class, $oldShipment->getId());
		self::assertSame(OrderStatus::DRAFT, $order->getStatus());
		self::assertSame('0.0000', $order->getOrderEntries()->first()->getShippedQuantity());
		self::assertSame('2.0000', $stock->getQuantityOnHand());
		self::assertSame('0.0000', $stock->getReservedQuantity());
		self::assertSame('2.0000', $batch->getRemainingQuantity());
		self::assertCount(0, $oldShipment->getLines()->first()->getStockMovements());

		$this->submitQuickAction($this->client->request('GET', $orderPath)->selectButton('Confirm')->form());
		self::assertResponseIsSuccessful();
		$this->submitQuickAction($oldPostForm);
		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
		$newShipment = $this->createShipmentThroughAdmin($orderPath, $order);
		self::assertNotSame($oldShipment->getId(), $newShipment->getId());
		$newShipmentPath = sprintf('/admin/store/%d/inventory-document/%d/show', $store->getId(), $newShipment->getId());
		$this->submitQuickAction($this->client->request('GET', $newShipmentPath)->selectButton('Post')->form());
		self::assertResponseIsSuccessful();

		$this->entityManager->clear();
		$newShipment = $this->entityManager->find(InventoryDocument::class, $newShipment->getId());
		$order = $this->entityManager->find(Order::class, $order->getId());
		$stock = $this->entityManager->find(WarehouseStock::class, $stock->getId());
		$batch = $this->entityManager->find(WarehouseStockBatch::class, $batch->getId());
		self::assertSame(InventoryDocumentStatus::POSTED, $newShipment->getStatus());
		self::assertSame(OrderStatus::SHIPPED, $order->getStatus());
		self::assertSame('2.0000', $order->getOrderEntries()->first()->getShippedQuantity());
		self::assertSame('0.0000', $stock->getQuantityOnHand());
		self::assertSame('0.0000', $batch->getRemainingQuantity());
		self::assertCount(1, $newShipment->getLines()->first()->getStockMovements());
	}

	public static function returnToDraftActions(): iterable
	{
		yield 'return to draft' => ['Return to draft', 1];
		yield 'rollback through confirmed' => ['Rollback status', 2];
	}

	public function testPostRejectsLegacyShipmentDraftWhileOrderIsDraft(): void
	{
		$this->client->loginUser($this->createUser('legacy-shipment-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('legacy-shipment-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '2.0000', '0.0000');
		$stock = $this->createWarehouseStock($warehouse, $product, '2.0000', '6.0000');
		$orderPath = sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId());
		$shipment = $this->createShipmentThroughAdmin($orderPath, $order);
		$shipmentPath = sprintf('/admin/store/%d/inventory-document/%d/show', $store->getId(), $shipment->getId());
		$postForm = $this->client->request('GET', $shipmentPath)->selectButton('Post')->form();
		$this->entityManager->clear();
		$order = $this->entityManager->find(Order::class, $order->getId());
		$order->setStatus(OrderStatus::DRAFT);
		$this->entityManager->flush();

		$this->submitQuickAction($postForm);
		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('Cannot post a shipment for a draft order.', $data['flashes'][0]['message'] ?? null);

		$this->entityManager->clear();
		$order = $this->entityManager->find(Order::class, $order->getId());
		$shipment = $this->entityManager->find(InventoryDocument::class, $shipment->getId());
		$stock = $this->entityManager->find(WarehouseStock::class, $stock->getId());
		self::assertSame(OrderStatus::DRAFT, $order->getStatus());
		self::assertSame('0.0000', $order->getOrderEntries()->first()->getShippedQuantity());
		self::assertSame(InventoryDocumentStatus::DRAFT, $shipment->getStatus());
		self::assertSame('2.0000', $stock->getQuantityOnHand());
		self::assertCount(0, $shipment->getLines()->first()->getStockMovements());

		$this->submitQuickAction($this->client->request('GET', $orderPath)->selectButton('Confirm')->form());
		self::assertResponseIsSuccessful();
		$this->submitQuickAction($postForm);
		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
		$this->entityManager->clear();
		$shipment = $this->entityManager->find(InventoryDocument::class, $shipment->getId());
		self::assertSame(InventoryDocumentStatus::CANCELED, $shipment->getStatus());
	}

	public function testShipActionRejectsInvalidCsrfToken(): void
	{
		$this->client->loginUser($this->createUser('order-shipment-csrf-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('order-shipment-csrf-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '1.0000', '0.0000');

		$this->client->request('POST', sprintf(
			'/admin/store/%d/order/%d/ship',
			$store->getId(),
			$order->getId(),
		), [
			'_token' => 'invalid',
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d&page=1', $store->getId(), $order->getId()));
		self::assertNull($this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'order' => $order,
			'type' => InventoryDocumentType::SALE_SHIPMENT,
		]));
	}

	public function testSelectivePartialShipmentShipsOnlySelectedQuantity(): void
	{
		$this->client->loginUser($this->createUser('order-partial-ship-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('order-partial-ship-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '2.0000', '0.0000');
		$this->createWarehouseStock($warehouse, $product, '2.0000', '6.0000');
		$entryId = $order->getOrderEntries()->first()->getId();

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId()));
		self::assertResponseIsSuccessful();

		// Ship only 1 of the 2 ordered units; the rest stays for a later shipment.
		$this->client->submit($crawler->selectButton('Create shipment')->form(), ['lines' => [$entryId => '1']]);

		$document = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'order' => $order,
			'type' => InventoryDocumentType::SALE_SHIPMENT,
		]);

		self::assertInstanceOf(InventoryDocument::class, $document);
		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d&page=1', $store->getId(), $order->getId()));
		self::assertCount(1, $document->getLines());
		self::assertSame('1.0000', $document->getLines()->first()->getQuantity());
	}

	public function testShipmentModalAjaxSubmitCreatesDraftAndReturnsOrderFragments(): void
	{
		$this->client->loginUser($this->createUser('order-shipment-ajax-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('order-shipment-ajax-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '2.0000', '0.0000');
		$this->createWarehouseStock($warehouse, $product, '2.0000', '6.0000');
		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId()));
		$form = $crawler->selectButton('Create shipment')->form();

		$this->client->request(
			$form->getMethod(),
			$form->getUri(),
			$form->getValues(),
			[],
			[
				'HTTP_ACCEPT' => 'application/json',
				'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
			],
		);

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('Order shipment draft created. Review and post the inventory document to ship stock.', $data['flashes'][0]['message'] ?? null);
		self::assertArrayHasKey('card', $data['fragments']);
		self::assertArrayHasKey('row', $data['fragments']);
		self::assertInstanceOf(InventoryDocument::class, $this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'order' => $order,
			'type' => InventoryDocumentType::SALE_SHIPMENT,
		]));
	}

	public function testShipmentModalAjaxSubmitShowsValidationErrorWhenNoPositionsSelected(): void
	{
		$this->client->loginUser($this->createUser('order-shipment-empty-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('order-shipment-empty-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '2.0000', '0.0000');
		$this->createWarehouseStock($warehouse, $product, '2.0000', '6.0000');
		$entryId = (int) $order->getOrderEntries()->first()->getId();
		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId()));
		$form = $crawler->selectButton('Create shipment')->form();
		$values = $form->getValues();
		$values['lines'][$entryId] = '0';

		$this->client->request(
			$form->getMethod(),
			$form->getUri(),
			$values,
			[],
			[
				'HTTP_ACCEPT' => 'application/json',
				'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
			],
		);

		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('No positions were selected to ship.', $data['flashes'][0]['message'] ?? null);
		self::assertSame([], $data['fragments']);
		self::assertNull($this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'order' => $order,
			'type' => InventoryDocumentType::SALE_SHIPMENT,
		]));
	}

	public function testReturnModalAjaxSubmitCreatesDraftAndReturnsOrderFragments(): void
	{
		$this->client->loginUser($this->createUser('order-return-ajax-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('order-return-ajax-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '2.0000', '0.0000');
		$this->createWarehouseStock($warehouse, $product, '2.0000', '6.0000');

		// Ship everything and post the shipment so the position becomes returnable. Follow the
		// redirects so the setup flashes are consumed and don't leak into the AJAX assertion below.
		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId()));
		$this->client->submit($crawler->selectButton('Create shipment')->form());
		$this->client->followRedirect();

		$shipment = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'order' => $order,
			'type' => InventoryDocumentType::SALE_SHIPMENT,
		]);
		self::assertInstanceOf(InventoryDocument::class, $shipment);

		$this->client->request('GET', sprintf('/admin/store/%d/inventory-document/%d/show', $store->getId(), $shipment->getId()));
		$this->client->submit($this->client->getCrawler()->selectButton('Post')->form());
		$this->client->followRedirect();

		// Open the order and submit the Return modal as AJAX; it must close in place (JSON fragments),
		// not redirect to the inventory-document list. Select the form inside the return modal (the
		// card-footer button that opens the modal shares the same label in EN, so navigate by modal ID).
		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId()));
		$form = $crawler->filter('[id^="order-return-modal-"] form')->form();

		$this->client->request(
			$form->getMethod(),
			$form->getUri(),
			$form->getValues(),
			[],
			[
				'HTTP_ACCEPT' => 'application/json',
				'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
			],
		);

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('Customer return draft created. Review and post the inventory document to return stock.', $data['flashes'][0]['message'] ?? null);
		self::assertArrayHasKey('card', $data['fragments']);
		self::assertArrayHasKey('row', $data['fragments']);
		self::assertInstanceOf(InventoryDocument::class, $this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'order' => $order,
			'type' => InventoryDocumentType::CUSTOMER_RETURN,
		]));
	}

	public function testPaymentWithoutRatePreservesFormAndCanBeRetriedWithValidDate(): void
	{
		$this->client->loginUser($this->createUser('payment-rate-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('payment-rate-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '2.0000', '0.0000');
		$euro = $this->entityManager->find(Currency::class, 'EUR');
		if ($euro === null) {
			$euro = (new Currency())->setCode('EUR')->setName('Euro')->setSymbol('EUR')->setDecimalPlaces(2);
			$this->entityManager->persist($euro);
		}
		$this->entityManager->persist((new ExchangeRate())
			->setFromCurrency($euro)
			->setToCurrency($store->getBaseCurrency())
			->setStore($store)
			->setRate('40.00000000')
			->setValidFrom(new DateTimeImmutable('2000-01-02 00:00:00')));
		$this->entityManager->flush();
		$orderId = $order->getId();

		$crawler = $this->client->request('GET', sprintf('/uk/admin/store/%d/payment/new?order_id=%d', $store->getId(), $orderId));
		self::assertResponseIsSuccessful();
		$crawler = $this->client->submit($crawler->filter('form[name="payment"] button[type="submit"]')->first()->form(), [
			'payment[amount]' => '0.25',
			'payment[currency]' => 'EUR',
			'payment[paidAt]' => '2000-01-01T12:00',
			'payment[comment]' => 'Synthetic payment note',
			'payment[externalReference]' => 'synthetic-rate-reference',
		]);

		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
		self::assertSelectorTextContains('.form-error', 'На 2000-01-01 немає курсу EUR → UAH.');
		self::assertSame(0.25, (float) $crawler->filter('#payment_amount')->attr('value'));
		self::assertSelectorExists('#payment_currency option[value="EUR"][selected]');
		self::assertSelectorTextContains('#payment_comment', 'Synthetic payment note');
		self::assertInputValueSame('payment[externalReference]', 'synthetic-rate-reference');
		self::assertSelectorExists('[data-payment-form-initial-amount-value=""]');
		self::assertSame(0, static::getContainer()->get(EntityManagerInterface::class)
			->getRepository(Payment::class)->count(['order' => $orderId]));

		$this->client->submit($crawler->filter('form[name="payment"] button[type="submit"]')->first()->form(), [
			'payment[paidAt]' => '2000-01-02T12:00',
		]);
		self::assertResponseRedirects();
		$payments = static::getContainer()->get(EntityManagerInterface::class)
			->getRepository(Payment::class)->findBy(['order' => $orderId]);
		self::assertCount(1, $payments);
		self::assertSame('10.0000', $payments[0]->getAmountBase());
		self::assertSame('40.00000000', $payments[0]->getExchangeRateToBase());
		self::assertSame('Synthetic payment note', $payments[0]->getComment());
		self::assertSame('synthetic-rate-reference', $payments[0]->getExternalReference());
	}

	#[DataProvider('customerReturnBalances')]
	public function testPostingCustomerReturnUpdatesOrderAndPaymentBalances(
		string $returnQuantity,
		string $paid,
		string $goods,
		string $due,
		string $refund,
		PaymentStatusEnum $status,
	): void {
		$this->client->loginUser($this->createUser('order-return-balance-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('order-return-balance-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '2.0000', '0.0000');
		$order->setTotalAmount('800.0000')->setTotalAmountBase('800.0000')->setDiscountAmount('200.0000')
			->setPaidAmountBase($paid)->setDeliveryCost('33.0000')->setCodEnabled(true)->setCodFee('11.0000');
		$order->getOrderEntries()->first()
			->setUnitPrice('500.0000')->setUnitPriceBase('500.0000')->setDiscountAmount('200.0000')
			->setTotalPrice('800.0000')->setTotalPriceBase('800.0000');
		if ((float) $paid > 0) {
			$this->entityManager->persist((new Payment())
				->setStore($store)->setOrder($order)->setCurrency($store->getBaseCurrency())
				->setAmount($paid)->setAmountBase($paid));
		}
		$this->createWarehouseStock($warehouse, $product, '2.0000', '6.0000');

		$storeId = $store->getId();
		$orderId = $order->getId();
		$orderPath = sprintf('/admin/store/%d/order/%d/show', $storeId, $orderId);
		$inventoryPath = sprintf('/admin/store/%d/inventory-document', $storeId);
		$shipment = $this->createShipmentThroughAdmin($orderPath, $order);
		$crawler = $this->client->request('GET', sprintf('%s/%d/show', $inventoryPath, $shipment->getId()));
		$this->client->submit($crawler->selectButton('Post')->form());
		self::assertResponseRedirects();

		$crawler = $this->client->request('GET', $orderPath);
		$form = $crawler->filter('[id^="order-return-modal-"] form')->form(['quantity' => $returnQuantity]);
		$this->submitQuickAction($form);
		self::assertResponseIsSuccessful();
		$manager = static::getContainer()->get(EntityManagerInterface::class);
		$return = $manager->getRepository(InventoryDocument::class)->findOneBy([
			'order' => $orderId,
			'type' => InventoryDocumentType::CUSTOMER_RETURN,
		]);
		self::assertInstanceOf(InventoryDocument::class, $return);
		$returnPath = sprintf('%s/%d/show', $inventoryPath, $return->getId());

		$this->client->request('GET', $orderPath);
		self::assertSelectorTextNotContains('.order-show-payment-breakdown', 'Goods total after returns');
		$crawler = $this->client->request('GET', $returnPath);
		$this->client->submit($crawler->selectButton('Post')->form());
		self::assertResponseRedirects();

		$crawler = $this->client->request('GET', $orderPath);
		self::assertResponseIsSuccessful();
		$breakdown = $crawler->filter('.order-show-payment-breakdown');
		self::assertSame('800.00 UAH', $breakdown->filterXPath('.//dt[text()="Original goods total"]/following-sibling::dd')->text());
		self::assertSame($goods . ' UAH', $breakdown->filterXPath('.//dt[text()="Goods total after returns"]/following-sibling::dd')->text());
		self::assertStringContainsString('33.00 UAH', $breakdown->text());
		self::assertStringContainsString('11.00 UAH', $breakdown->text());
		self::assertSelectorTextContains('.order-show-money-list__balance', $due . ' UAH');
		$refundRow = $breakdown->filterXPath('.//dt[text()="Available for refund"]/following-sibling::dd');
		if ((float) $refund > 0) {
			self::assertSame($refund . ' UAH', $refundRow->text());
		} else {
			self::assertCount(0, $refundRow);
		}
		$manager = static::getContainer()->get(EntityManagerInterface::class);
		$savedOrder = $manager->find(Order::class, $orderId);
		self::assertSame('800.0000', $savedOrder->getTotalAmountBase());
		self::assertSame($status, $savedOrder->getPaymentStatus());

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/payment/order/%d/document', $storeId, $orderId));
		self::assertResponseIsSuccessful();
		self::assertCount((float) $paid > 0 ? 1 : 0, $crawler->filter('.document-payment-card'));
		self::assertCount((float) $due > 0 ? 1 : 0, $crawler->selectLink('Add incoming payment'));
		self::assertCount((float) $refund > 0 ? 1 : 0, $crawler->selectLink('Add outgoing refund'));
		if ((float) $due > 0 || (float) $refund > 0) {
			$action = (float) $due > 0 ? 'Add incoming payment' : 'Add outgoing refund';
			$amount = max((float) $due, (float) $refund);
			$actionLink = $crawler->selectLink($action)->link();
			$crawler = $this->client->click($actionLink);
			self::assertSame($amount, (float) $crawler->filter('#payment_amount')->attr('value'));
			if ((float) $refund > 0) {
				$crawler = $this->client->request('GET', sprintf(
					'/admin/store/%d/payment/new?order_id=%d&order_payment_action=refund',
					$storeId,
					$orderId,
				));
			}
			$this->client->submit($crawler->selectButton('Save')->form(), ['payment[amount]' => (string) ($amount + 1)]);
			self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
			if ((float) $refund > 0 && $returnQuantity === '1') {
				self::assertSelectorTextContains('form[name="payment"]', 'Refund amount cannot exceed order overpayment.');
				$crawler = $this->client->click($actionLink);
				$this->client->submit($crawler->selectButton('Save')->form());
				self::assertResponseRedirects();
				$manager = static::getContainer()->get(EntityManagerInterface::class);
				$savedOrder = $manager->find(Order::class, $orderId);
				self::assertSame('400.0000', $savedOrder->getPaidAmountBase());
				self::assertSame(PaymentStatusEnum::PAID, $savedOrder->getPaymentStatus());
			}
		}

		if ($returnQuantity === '2' && $paid === '200.0000') {
			$crawler = $this->client->request('GET', $returnPath);
			$this->client->submit($crawler->selectButton('Cancel')->form());
			self::assertResponseRedirects();
			$crawler = $this->client->request('GET', $orderPath);
			self::assertResponseIsSuccessful();
			self::assertSelectorTextNotContains('.order-show-payment-breakdown', 'Available for refund');
			self::assertSelectorTextContains('.order-show-money-list__balance', '644.00 UAH');
			$manager = static::getContainer()->get(EntityManagerInterface::class);
			self::assertSame(PaymentStatusEnum::PARTIALLY_PAID, $manager->find(Order::class, $orderId)->getPaymentStatus());
		}
	}

	public static function customerReturnBalances(): iterable
	{
		yield 'partial return, unpaid' => ['1', '0.0000', '400.00', '400.00', '0.00', PaymentStatusEnum::UNPAID];
		yield 'partial return, partially paid' => ['1', '200.0000', '400.00', '200.00', '0.00', PaymentStatusEnum::PARTIALLY_PAID];
		yield 'partial return, fully paid' => ['1', '800.0000', '400.00', '0.00', '400.00', PaymentStatusEnum::OVERPAID];
		yield 'full return, unpaid' => ['2', '0.0000', '0.00', '0.00', '0.00', PaymentStatusEnum::UNPAID];
		yield 'full return, partially paid' => ['2', '200.0000', '0.00', '0.00', '200.00', PaymentStatusEnum::OVERPAID];
		yield 'full return, fully paid' => ['2', '800.0000', '0.00', '0.00', '800.00', PaymentStatusEnum::OVERPAID];
	}

	public function testPaymentsTabRecordsRefundAfterPostingFullCustomerReturn(): void
	{
		$admin = $this->createUser('order-return-refund-' . uniqid() . '@example.com');
		$this->client->loginUser($admin);
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('order-return-refund-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '2.0000', '0.0000');
		$order->setTotalAmount('8000.0000')->setTotalAmountBase('8000.0000')
			->setPaidAmountBase('500.0000')->setPaymentStatus(PaymentStatusEnum::PARTIALLY_PAID);
		$order->getOrderEntries()->first()
			->setUnitPrice('4000.0000')->setUnitPriceBase('4000.0000')
			->setTotalPrice('8000.0000')->setTotalPriceBase('8000.0000');
		$this->entityManager->persist((new Payment())
			->setStore($store)->setOrder($order)->setCurrency($store->getBaseCurrency())
			->setAmount('500.0000')->setAmountBase('500.0000'));
		$this->createWarehouseStock($warehouse, $product, '2.0000', '6.0000');

		$storeId = $store->getId();
		$orderId = $order->getId();
		$orderPath = sprintf('/admin/store/%d/order/%d/show', $storeId, $orderId);
		$paymentsPath = sprintf('/admin/store/%d/payment/order/%d/document', $storeId, $orderId);
		$shipment = $this->createShipmentThroughAdmin($orderPath, $order);
		$inventoryPath = sprintf('/admin/store/%d/inventory-document', $storeId);
		$crawler = $this->client->request('GET', sprintf('%s/%d/show', $inventoryPath, $shipment->getId()));
		$this->client->submit($crawler->selectButton('Post')->form());
		self::assertResponseRedirects();

		$crawler = $this->client->request('GET', $orderPath);
		$this->submitQuickAction($crawler->filter('[id^="order-return-modal-"] form')->form());
		self::assertResponseIsSuccessful();
		$manager = static::getContainer()->get(EntityManagerInterface::class);
		$return = $manager->getRepository(InventoryDocument::class)->findOneBy([
			'order' => $orderId,
			'type' => InventoryDocumentType::CUSTOMER_RETURN,
		]);
		self::assertInstanceOf(InventoryDocument::class, $return);

		$crawler = $this->client->request('GET', sprintf('%s/%d/show', $inventoryPath, $return->getId()));
		$this->client->submit($crawler->selectButton('Post')->form());
		self::assertResponseRedirects();
		$this->client->request('GET', $orderPath);
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.order-show-money-list__balance', '0.00 UAH');

		$crawler = $this->client->request('GET', $paymentsPath);
		self::assertResponseIsSuccessful();
		self::assertCount(1, $crawler->filter('.document-payment-card'));
		self::assertCount(0, $crawler->selectLink('Add incoming payment'));
		self::assertSelectorNotExists('form[name="payment"]');
		self::assertSelectorTextContains('.document-payment-status', 'Net paid amount: 500.00 UAH');
		$refundLink = $crawler->selectLink('Add outgoing refund')->link();

		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$viewer = $this->createUser('order-refund-viewer-' . uniqid() . '@example.com');
		$permission = $this->entityManager->getRepository(Permission::class)->findOneBy(['code' => 'payment.create']);
		if (!$permission instanceof Permission) {
			$permission = (new Permission())->setCode('payment.create')->setName('Create payments')->setCategory('Payments');
			$this->entityManager->persist($permission);
		}
		$viewer->addPermissionOverride((new UserPermissionOverride())
			->setPermission($permission)->setEffect(PermissionOverrideEffect::DENY));
		$this->entityManager->flush();
		$this->client->loginUser($viewer);
		$crawler = $this->client->request('GET', $paymentsPath);
		self::assertResponseIsSuccessful();
		self::assertCount(0, $crawler->selectLink('Add outgoing refund'));
		$this->client->click($refundLink);
		self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

		$this->client->loginUser($admin);
		$crawler = $this->client->click($refundLink);
		self::assertResponseIsSuccessful();
		self::assertSelectorExists('#payment_direction option[value="outgoing"][selected]');
		self::assertSame(500.0, (float) $crawler->filter('#payment_amount')->attr('value'));

		$this->client->submit($crawler->selectButton('Save')->form());
		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d&active_tab=payments', $storeId, $orderId));

		$crawler = $this->client->request('GET', $paymentsPath);
		self::assertResponseIsSuccessful();
		self::assertCount(2, $crawler->filter('.document-payment-card'));
		self::assertCount(0, $crawler->selectLink('Add outgoing refund'));
		self::assertCount(0, $crawler->selectLink('Add incoming payment'));
		self::assertSelectorTextContains('.document-payment-status', 'Net paid amount: 0.00 UAH');

		$manager = static::getContainer()->get(EntityManagerInterface::class);
		$payments = $manager->getRepository(Payment::class);
		$incoming = $payments->findOneBy(['order' => $orderId, 'direction' => PaymentDirectionEnum::INCOMING]);
		$outgoing = $payments->findOneBy(['order' => $orderId, 'direction' => PaymentDirectionEnum::OUTGOING]);
		self::assertInstanceOf(Payment::class, $incoming);
		self::assertInstanceOf(Payment::class, $outgoing);
		self::assertNull($incoming->getReversedByPayment());
		self::assertNull($outgoing->getReversesPayment());
		self::assertSame('500.0000', $outgoing->getAmountBase());
		self::assertSame(PaymentStatusEnum::REFUNDED, $outgoing->getOrder()?->getPaymentStatus());

		$manualPath = sprintf('/admin/store/%d/payment/new?order_id=%d&order_payment_action=refund', $storeId, $orderId);
		$crawler = $this->client->request('GET', $manualPath);
		$this->client->submit($crawler->selectButton('Save')->form(), ['payment[amount]' => '500']);
		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
		self::assertSelectorTextContains('form[name="payment"]', 'Refund amount cannot exceed net paid order amount.');
		self::assertSame(2, static::getContainer()->get(EntityManagerInterface::class)
			->getRepository(Payment::class)->count(['order' => $orderId]));
	}

	public function testRefuseEntryRemainingSetsCanceledQuantity(): void
	{
		$this->client->loginUser($this->createUser('order-refuse-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('order-refuse-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '5.0000', '0.0000');
		$this->createWarehouseStock($warehouse, $product, '5.0000', '6.0000');
		$orderId = $order->getId();

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $orderId));
		self::assertResponseIsSuccessful();

		$this->client->submit($crawler->selectButton('Confirm refusal')->form(), ['quantity' => '2']);
		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d&page=1', $store->getId(), $orderId));

		$this->entityManager->clear();
		$refusedOrder = $this->entityManager->getRepository(Order::class)->find($orderId);

		self::assertInstanceOf(Order::class, $refusedOrder);
		self::assertSame('2.0000', $refusedOrder->getOrderEntries()->first()->getCanceledQuantity());
	}

	private function createShipmentThroughAdmin(string $orderPath, Order $order): InventoryDocument
	{
		$this->submitQuickAction($this->client->request('GET', $orderPath)->selectButton('Create shipment')->form());
		self::assertResponseIsSuccessful();
		$shipment = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'order' => $order,
			'type' => InventoryDocumentType::SALE_SHIPMENT,
			'status' => InventoryDocumentStatus::DRAFT,
		]);
		self::assertInstanceOf(InventoryDocument::class, $shipment);

		return $shipment;
	}

	private function submitQuickAction(Form $form): void
	{
		$this->client->request($form->getMethod(), $form->getUri(), $form->getValues(), [], [
			'HTTP_ACCEPT' => 'application/json',
			'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
		]);
	}

	public static function draftQuantitiesAfterRefusal(): iterable
	{
		yield 'full draft exceeds remaining unit' => ['2', false];
		yield 'partial draft still fits' => ['1', true];
	}

	#[DataProvider('draftQuantitiesAfterRefusal')]
	public function testPostingAfterManagerRefusesOneUnit(string $draftQuantity, bool $canPost): void
	{
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct(uniqid('refusal-'));
		$manager = $this->createStoreUser($store, 'manager');
		$stockkeeper = $this->createStoreUser($store, 'stockkeeper');
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '2.0000', '0.0000');
		$entry = $order->getOrderEntries()->first();
		$stock = $this->createWarehouseStock($warehouse, $product, '2.0000', '6.0000');
		static::getContainer()->get(StockReservationService::class)->reserve($entry, $stock, '2.0000');
		$orderUrl = sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId());

		$this->client->loginUser($stockkeeper);
		$crawler = $this->client->request('GET', $orderUrl);
		$this->client->submit($crawler->selectButton('Create shipment')->form(), ['lines' => [$entry->getId() => $draftQuantity]]);
		self::assertResponseRedirects();
		$document = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy(['order' => $order]);
		self::assertInstanceOf(InventoryDocument::class, $document);
		self::assertSame($draftQuantity . '.0000', $document->getLines()->first()->getQuantity());

		$this->client->loginUser($manager);
		$crawler = $this->client->request('GET', $orderUrl);
		$this->client->submit($crawler->selectButton('Confirm refusal')->form(), ['quantity' => '1']);
		self::assertResponseRedirects();

		$this->entityManager->clear();
		$stock = $this->entityManager->find(WarehouseStock::class, $stock->getId());
		self::assertSame('2.0000', $stock->getQuantityOnHand());
		self::assertSame('1.0000', $stock->getReservedQuantity());
		self::assertSame(0, $this->entityManager->getRepository(StockMovement::class)->count(['warehouseStock' => $stock]));

		$this->client->loginUser($stockkeeper);
		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/inventory-document/%d/show', $store->getId(), $document->getId()));
		$form = $crawler->selectButton('Post')->form();
		$this->client->xmlHttpRequest($form->getMethod(), $form->getUri(), $form->getPhpValues(), [], ['HTTP_ACCEPT' => 'application/json']);
		self::assertResponseStatusCodeSame($canPost ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
		$response = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertContains(
			$canPost ? 'Inventory document posted.' : 'Requested shipment quantity cannot exceed the remaining quantity of a position.',
			array_column($response['flashes'], 'message'),
		);

		$this->entityManager->clear();
		$document = $this->entityManager->find(InventoryDocument::class, $document->getId());
		$stock = $this->entityManager->find(WarehouseStock::class, $stock->getId());
		$entry = $this->entityManager->find(OrderEntry::class, $entry->getId());
		self::assertSame('1.0000', $entry->getCanceledQuantity());
		self::assertSame($canPost ? '1.0000' : '0.0000', $entry->getShippedQuantity());
		self::assertSame($canPost ? OrderStatus::SHIPPED : OrderStatus::READY_TO_SHIP, $entry->getOrder()->getStatus());
		self::assertSame($canPost ? InventoryDocumentStatus::POSTED : InventoryDocumentStatus::DRAFT, $document->getStatus());
		self::assertSame($canPost ? '1.0000' : '2.0000', $stock->getQuantityOnHand());
		self::assertSame($canPost ? '0.0000' : '1.0000', $stock->getReservedQuantity());
		self::assertSame($canPost ? 1 : 0, $this->entityManager->getRepository(StockMovement::class)->count([
			'warehouseStock' => $stock,
		]));
	}

	private function createStoreUser(Store $store, string $groupCode): User
	{
		$group = $this->entityManager->getRepository(UserGroup::class)->findOneBy(['code' => $groupCode]);
		self::assertInstanceOf(UserGroup::class, $group);
		$user = $this->createUser(uniqid($groupCode) . '@example.com', RoleEnum::ROLE_USER);
		$user->addGroup($group)->addManagerStore($store);
		$this->entityManager->flush();

		return $user;
	}

	public static function linkedProductionCases(): array
	{
		return ['original output' => [false], 'reversed and replaced output' => [true]];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('linkedProductionCases')]
	public function testLinkedProductionShipment(bool $reverse): void
	{
		$this->client->loginUser($this->createUser(uniqid('linked') . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct(uniqid('linked'));
		$store->setCostingMethod(CostingMethodEnum::FIFO);
		$product->setCanBeManufactured(true);
		$material = (new Product())->setStore($store)->setCategory($product->getCategory())->setUnit($product->getUnit())
			->setCanBeSold(false)->setCanBePurchased(true)->setCanBeManufactured(false)
			->setName('Board')->setCode(uniqid('board'))->setProductKind(ProductKindEnum::MATERIAL);
		$this->entityManager->persist($material);
		$this->entityManager->persist((new ProductionRecipe())->setStore($store)->setProduct($product)->setName('Assembly')
			->setIsDefault(true)->addItem((new ProductionRecipeItem())->setMaterial($material)->setQuantity('1.0000')));
		$stock = $this->createWarehouseStock($warehouse, $product, '1.0000', '0.0000');
		$otherBatch = (new WarehouseStockBatch())->setWarehouseStock($stock)->setInitialQuantity('1.0000')
			->setRemainingQuantity('1.0000')->setUnitCost('0.0000')->setReceivedAt(new \DateTimeImmutable('yesterday'));
		$this->entityManager->persist($otherBatch);
		$this->createWarehouseStock($warehouse, $material, '1.0000', '5700.0000');
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::DRAFT, '1.0000', '0.0000');
		$entry = $order->getOrderEntries()->first();
		$entry->setFulfillmentSource(OrderEntryFulfillmentSource::PRODUCTION);
		$this->entityManager->flush();
		$base = '/admin/store/' . $store->getId();
		$orderPage = $base . '/order/' . $order->getId() . '/show';
		$this->submitCardAction($orderPage, 'Confirm');
		$complete = function () use ($base, $entry): ProductionOrder {
			$production = $this->entityManager->getRepository(ProductionOrder::class)->findOneBy(['sourceOrderEntry' => $entry, 'status' => ProductionOrderStatus::PLANNED]);
			self::assertInstanceOf(ProductionOrder::class, $production);
			$page = $base . '/production/order/' . $production->getId() . '/show';
			foreach (['Reserve materials', 'Start', 'Complete'] as $action) {
				$this->submitCardAction($page, $action);
			}
			return $production;
		};
		$production = $complete();
		$this->submitCardAction($orderPage, 'Create shipment');
		$draft = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy(['order' => $order, 'type' => InventoryDocumentType::SALE_SHIPMENT]);
		self::assertInstanceOf(InventoryDocument::class, $draft);
		$shipmentPage = $base . '/inventory-document/' . $draft->getId() . '/show';
		$reservations = $this->entityManager->getRepository(StockReservation::class);
		$reserved = $reservations->findOneBy(['orderEntry' => $entry, 'status' => StockReservationStatus::ACTIVE]);
		self::assertInstanceOf(StockReservation::class, $reserved);
		if ($reverse) {
			$output = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy(['productionOrder' => $production, 'type' => InventoryDocumentType::PRODUCTION]);
			$this->submitCardAction($base . '/inventory-document/' . $output->getId() . '/show', 'Cancel');
			$this->entityManager->clear();
			$oldJob = $this->entityManager->find(ProductionOrder::class, $production->getId());
			self::assertSame(ProductionOrderStatus::CANCELED, $oldJob->getStatus());
			self::assertSame('0.0000', $oldJob->getCompletedQuantity());
			self::assertSame(OrderStatus::AWAITING_STOCK, $this->entityManager->find(Order::class, $order->getId())->getStatus());
			$released = $reservations->find($reserved->getId());
			self::assertSame(StockReservationStatus::CANCELED, $released->getStatus());
			self::assertSame('0.0000', $released->getWarehouseStock()->getReservedQuantity());
			self::assertSame('0.0000', $released->getWarehouseStockBatch()->getRemainingQuantity());
			$this->submitCardAction($shipmentPage, 'Post', 422);
			$result = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
			self::assertSame('Shipment requires reserved output from linked production.', $result['flashes'][0]['message']);
			self::assertSame(InventoryDocumentStatus::DRAFT, $this->entityManager->find(InventoryDocument::class, $draft->getId())->getStatus());
			$this->submitCardAction($orderPage, 'Plan production');
			$complete();
			$reserved = $reservations->findOneBy(['orderEntry' => $entry, 'status' => StockReservationStatus::ACTIVE]);
		}
		$this->submitCardAction($shipmentPage, 'Post');
		$this->entityManager->clear();
		$posted = $this->entityManager->find(InventoryDocument::class, $draft->getId());
		self::assertSame(OrderStatus::SHIPPED, $posted->getOrder()->getStatus());
		$movement = $posted->getLines()->first()->getStockMovements()->first();
		self::assertSame($reserved->getWarehouseStockBatch()->getId(), $movement->getWarehouseStockBatch()->getId());
		self::assertSame('5700.0000', $movement->getUnitCost());
		self::assertSame('1.0000', $this->entityManager->find(WarehouseStockBatch::class, $otherBatch->getId())->getRemainingQuantity());
	}

	private function submitCardAction(string $page, string $button, int $status = 200): void
	{
		$form = $this->client->request('GET', $page)->selectButton($button)->form();
		$this->client->request($form->getMethod(), $form->getUri(), $form->getValues(), [], ['HTTP_ACCEPT' => 'application/json']);
		self::assertResponseStatusCodeSame($status);
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	#[DataProvider('refusalPaymentCases')]
	public function testRefuseRecalculatesOrderObligation(
		string $paid,
		PaymentStatusEnum $expectedStatus,
		string $expectedBalance,
		string $expectedPaymentAmount,
	): void {
		$this->client->loginUser($this->createUser('refusal-payment-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('refusal-payment-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::READY_TO_SHIP, '2.0000', '0.0000');
		$this->createWarehouseStock($warehouse, $product, '2.0000', '6.0000');
		$order->setTotalAmount('16000.0000')->setTotalAmountBase('16000.0000')->setPaidAmountBase($paid);
		$order->getOrderEntries()->first()
			->setUnitPrice('8000.0000')->setUnitPriceBase('8000.0000')
			->setTotalPrice('16000.0000')->setTotalPriceBase('16000.0000');

		if ($paid !== '0.0000') {
			$order->setPaymentStatus(PaymentStatusEnum::PARTIALLY_PAID);
			$payment = (new Payment())->setStore($store)->setCurrency($order->getCurrency())
				->setOrder($order)->setAmount($paid)->setAmountBase($paid);
			$this->entityManager->persist($payment);
		}
		$this->entityManager->flush();

		$storeId = $store->getId();
		$orderId = $order->getId();
		$orderShowUrl = sprintf('/admin/store/%d/order/%d/show', $storeId, $orderId);
		$crawler = $this->client->request('GET', $orderShowUrl);
		self::assertResponseIsSuccessful();
		$this->client->submit($crawler->selectButton('Confirm refusal')->form(), ['quantity' => '1']);
		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d&page=1', $storeId, $orderId));

		$this->entityManager->clear();
		$refusedOrder = $this->entityManager->find(Order::class, $orderId);
		self::assertSame('1.0000', $refusedOrder->getOrderEntries()->first()->getCanceledQuantity());
		self::assertSame('16000.0000', $refusedOrder->getTotalAmount());
		self::assertSame($paid, $refusedOrder->getPaidAmountBase());
		self::assertSame($expectedStatus, $refusedOrder->getPaymentStatus());
		self::assertCount($paid === '0.0000' ? 0 : 1, $refusedOrder->getPayments());
		$history = $this->entityManager->getRepository(OrderHistory::class)->findOneBy([
			'order' => $refusedOrder,
			'eventKey' => 'order.entry_updated',
		]);
		self::assertSame(['from' => '16000.0000', 'to' => '8000.0000'], $history?->getChanges()['currentGoodsTotal']);

		$this->client->request('GET', $orderShowUrl);
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.order-show-money-list__total dd', '8 000.00 UAH');
		self::assertSelectorTextContains('.order-show-money-list__balance dd', $expectedBalance . ' UAH');

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/payment/order/%d/document', $storeId, $orderId));
		self::assertResponseIsSuccessful();
		$isOverpaid = $expectedStatus === PaymentStatusEnum::OVERPAID;
		self::assertCount($isOverpaid ? 0 : 1, $crawler->selectLink('Add incoming payment'));
		self::assertCount($isOverpaid ? 1 : 0, $crawler->selectLink('Add outgoing refund'));
		$paymentLink = $crawler->selectLink($isOverpaid ? 'Add outgoing refund' : 'Add incoming payment')->link();
		$form = $this->client->click($paymentLink);
		self::assertResponseIsSuccessful();
		self::assertSame((float) $expectedPaymentAmount, (float) $form->filter('#payment_amount')->attr('value'));

		if ($isOverpaid) {
			$unlockedForm = $this->client->request('GET', str_replace('lock_prefilled_document_fields=1', 'lock_prefilled_document_fields=0', $paymentLink->getUri()));
			$refundForm = $unlockedForm->selectButton('Save')->form();
			$this->client->submit($refundForm, ['payment[amount]' => '4001']);
			self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
			self::assertSelectorTextContains('body', 'Refund amount cannot exceed order overpayment.');
			$form = $this->client->click($paymentLink);
			$this->client->submit($form->selectButton('Save')->form());
			self::assertResponseRedirects();

			$this->entityManager->clear();
			$refundedOrder = $this->entityManager->find(Order::class, $orderId);
			self::assertSame('8000.0000', $refundedOrder->getPaidAmountBase());
			self::assertSame(PaymentStatusEnum::PAID, $refundedOrder->getPaymentStatus());
			self::assertNotNull($this->entityManager->getRepository(Payment::class)->findOneBy([
				'order' => $refundedOrder,
				'direction' => PaymentDirectionEnum::OUTGOING,
				'amountBase' => '4000.0000',
			]));
		}
	}

	public static function refusalPaymentCases(): iterable
	{
		yield 'unpaid' => ['0.0000', PaymentStatusEnum::UNPAID, '8 000.00', '8000'];
		yield 'partially paid' => ['3000.0000', PaymentStatusEnum::PARTIALLY_PAID, '5 000.00', '5000'];
		yield 'overpaid after refusal' => ['12000.0000', PaymentStatusEnum::OVERPAID, '0.00', '4000'];
	}

	private function createUser(string $email, RoleEnum $role = RoleEnum::ROLE_SUPER_ADMIN): User
	{
		$user = (new User())
			->setEmail($email)
			->setNickname(str_replace(['@', '.'], '-', $email))
			->setFirstName('Admin')
			->setLastName('User')
			->setDateOfBirth(new DateTime('1990-01-01'))
			->setPassword('password')
			->setRoles([$role->name]);

		$this->entityManager->persist($user);
		$this->entityManager->flush();

		return $user;
	}

	/**
	 * @return array{Store, Warehouse, Product}
	 */
	private function createStoreWarehouseAndProduct(string $slug): array
	{
		$currency = $this->createCurrency();
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($currency);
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

	public function testOperatingReportFromDashboard(): void
	{
		$this->client->loginUser($this->createUser('profit-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('profit-' . uniqid());
		$order = $this->createOrder($store, $warehouse, $product, OrderStatus::SHIPPED, '12', '12');
		$entry = $order->getOrderEntries()->first()->setTotalPriceBase('71880');
		$stock = $this->createWarehouseStock($warehouse, $product, '2', '3866');
		foreach ([[InventoryDocumentType::PRODUCTION, 14], [InventoryDocumentType::SALE_SHIPMENT, -12]] as [$type, $quantity]) {
			$document = (new InventoryDocument())->setStore($store)->setType($type)->setStatus(InventoryDocumentStatus::POSTED)->setNumber(uniqid());
			$line = (new \App\Entity\InventoryDocumentLine())->setWarehouse($warehouse)->setProduct($product)->setQuantity((string) abs($quantity));
			if ($quantity < 0) {
				$line->setOrderEntry($entry)->setTotalPriceBase('71880');
			}
			$document->addLine($line);
			$this->entityManager->persist($document);
			$this->entityManager->persist((new \App\Entity\StockMovement())->setWarehouseStock($stock)->setInventoryDocumentLine($line)
				->setUnitCost('3866')->setQuantityChange((string) $quantity));
		}
		foreach (['incoming' => '71880', 'outgoing' => '54124'] as $direction => $amount) {
			$this->entityManager->persist((new \App\Entity\Payment())->setStore($store)->setCurrency($store->getBaseCurrency())
				->setDirection(\App\Enum\PaymentDirectionEnum::from($direction))->setAmountBase($amount)->setAmount($amount));
		}
		$this->entityManager->flush();
		$page = $this->client->request('GET', sprintf('/admin/store/%d/main', $store->getId()));
		$page = $this->client->click($page->selectLink('Store profit and planning')->link());
		self::assertResponseIsSuccessful();
		foreach (['71 880.00','46 392.00','25 488.00','7 732.00','17 756.00','Incomplete data'] as $expected) {
			self::assertSelectorTextContains('main.content', $expected);
		}
		$plan = ['price'=>'5990','cost'=>'3866','fixed'=>'6402.34','variable'=>'1364.20','produced'=>'14','sold'=>'12',
			'productionMinutes'=>'25','saleMinutes'=>'20','fixedMinutes'=>'300'];
		$fields = [];
		foreach ($plan as $key => $value) {
			$fields['plan[' . $key . ']'] = $value;
		}
		$page = $this->client->submit($page->selectButton('Calculate')->form(), $fields);
		self::assertResponseIsSuccessful();
		self::assertSame('9', $page->filterXPath('//dt[text()="Break-even units"]/following-sibling::dd[1]')->text());
		self::assertSelectorTextContains('main.content', '14 h 50 min');
		$page = $this->client->submit($page->selectButton('Calculate')->form(), ['plan[price]'=>'5230.20']);
		self::assertSame('No positive margin', $page->filterXPath('//dt[text()="Break-even units"]/following-sibling::dd[1]')->text());
		$page = $this->client->submit($page->selectButton('Calculate')->form(), ['plan[price]'=>'3866']);
		self::assertSelectorTextContains('main.content','No positive margin');
		foreach ([['fixed', 'Rent', ['amount'=>'6402.34']], ['own','Assembly',['plannedMinutes'=>'350','actualMinutes'=>'360']]] as [$kind,$category,$values]) {
			$values += ['kind'=>$kind,'category'=>$category,'accruedOn'=>date('Y-m-d')];
			$fields = [];
			foreach ($values as $key => $value) {
				$fields['operating_entry[' . $key . ']'] = $value;
			}
			$this->client->submit($page->selectButton('Record entry')->form(), $fields);
			self::assertResponseRedirects();
			$page = $this->client->followRedirect();
		}
		self::assertSelectorTextContains('main.content','19 085.66');
		$settlement = $page->selectButton('Complete entry')->form();
		$this->client->submit($settlement, ['paidOn'=>date('Y-m-d')]);
		self::assertResponseRedirects();
		$this->client->followRedirect();
		self::assertSelectorTextContains('main.content','11 353.66');
		$this->client->submit($settlement, ['paidOn'=>date('Y-m-d')]);
		self::assertResponseStatusCodeSame(409);
		foreach ([1 => '23 364.00', 11 => '0.00'] as $quantity => $expectedGross) {
			$em = static::getContainer()->get(EntityManagerInterface::class);
			$document = (new InventoryDocument())->setStore($em->getReference(Store::class, $store->getId()))
				->setType(InventoryDocumentType::CUSTOMER_RETURN)->setStatus(InventoryDocumentStatus::POSTED)->setNumber(uniqid());
			$line = (new \App\Entity\InventoryDocumentLine())->setWarehouse($em->getReference(Warehouse::class,$warehouse->getId()))
				->setProduct($em->getReference(Product::class,$product->getId()))->setQuantity((string)$quantity)
				->setOrderEntry($em->getReference(OrderEntry::class,$entry->getId()));
			$document->addLine($line);
			$em->persist($document);
			$em->persist((new \App\Entity\StockMovement())->setWarehouseStock($em->getReference(WarehouseStock::class,$stock->getId()))
				->setInventoryDocumentLine($line)->setUnitCost('3866')->setQuantityChange((string)$quantity));
			$em->flush();
			$page = $this->client->request('GET',sprintf('/admin/store/%d/profit',$store->getId()));
			self::assertSame($expectedGross, $page->filterXPath('//dt[text()="Gross profit"]/following-sibling::dd[1]')->text());
		}
	}

	private function createOrder(
		Store $store,
		Warehouse $warehouse,
		Product $product,
		OrderStatus $status,
		string $quantity,
		string $shippedQuantity,
	): Order {
		$order = (new Order())
			->setStore($store)
			->setNumber('SO-' . substr(uniqid(), -8))
			->setStatus($status)
			->setCurrency($store->getBaseCurrency())
			->setExchangeRateToBase('1.00000000')
			->setCustomerNameSnapshot('Customer')
			->setTotalAmount('20.0000')
			->setTotalAmountBase('20.0000');
		$entry = (new OrderEntry())
			->setOrder($order)
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity($quantity)
			->setShippedQuantity($shippedQuantity)
			->setUnitPrice('10.0000')
			->setUnitPriceBase('10.0000')
			->setTotalPrice('20.0000')
			->setTotalPriceBase('20.0000')
			->setProductNameSnapshot((string) $product->getName())
			->setProductCodeSnapshot((string) $product->getCode())
			->setUnitCodeSnapshot('pc')
			->setUnitNameSnapshot('Piece');

		$order->addOrderEntry($entry);
		$this->entityManager->persist($order);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		return $order;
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
