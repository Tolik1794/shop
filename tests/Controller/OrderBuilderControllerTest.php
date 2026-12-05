<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Customer;
use App\Entity\Delivery\CarrierAccount;
use App\Entity\Delivery\CarrierShipmentDefaults;
use App\Entity\Delivery\CarrierStoreLink;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\ExchangeRate;
use App\Entity\LegalEntity;
use App\Entity\Order;
use App\Entity\OrderComment;
use App\Entity\OrderEntry;
use App\Entity\OrderEntryFulfillmentSource;
use App\Entity\OrderHistory;
use App\Entity\OrderHistorySource;
use App\Entity\OrderStatus;
use App\Entity\Payment;
use App\Entity\Permission;
use App\Entity\Product;
use App\Entity\ProductDiscountRule;
use App\Entity\ProductDiscountTarget;
use App\Entity\ProductRelation;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Entity\User\UserPermissionOverride;
use App\Entity\Warehouse;
use App\Entity\WarehouseStock;
use App\Entity\WarehouseStockBatch;
use App\Enum\CommentTypeEnum;
use App\Enum\DeliveryAddressType;
use App\Enum\LegalEntityTypeEnum;
use App\Enum\OrderDiscountModeEnum;
use App\Enum\PaymentDirectionEnum;
use App\Enum\PaymentStatusEnum;
use App\Enum\PaymentTypeEnum;
use App\Enum\PermissionOverrideEffect;
use App\Enum\ProductDiscountTargetTypeEnum;
use App\Enum\ProductKindEnum;
use App\Enum\ProductRelationTypeEnum;
use App\Enum\TaxSystemEnum;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class OrderBuilderControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testNewOrderBuilderPageIsAvailable(): void
	{
		$this->client->loginUser($this->createUser('order-builder-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-store-' . uniqid());
		$this->createCustomer($store);

		$this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', 'New order');
		self::assertSelectorTextContains('.navbar-page-header__title', 'New order');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Orders');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'New');
		self::assertSelectorExists('[data-controller~="order-form"]');
		self::assertSelectorExists('[data-controller~="delivery-address"]');
		self::assertSelectorExists('[data-controller~="draft-order-comments"]');
		self::assertSelectorExists('[data-controller~="draft-order-comments"] .order-discussion-scroll-frame');
		self::assertSelectorExists('[data-controller~="draft-order-comments"] [data-draft-order-comments-target~="newType"]');
		self::assertSelectorExists('[data-controller~="draft-order-comments"] [data-draft-order-comments-target~="newImportant"]');
		self::assertSelectorExists('[data-controller~="draft-order-comments"] .order-comment-template-chip');
		self::assertSelectorNotExists('.order-discussion-scroll-frame--compact');
			self::assertSelectorExists('[data-order-form-target="prototype"]');
			self::assertSelectorExists('.order-delivery .btn-secondary[data-delivery-address-target~="manualAction"]');
			self::assertSelectorCount(3, '.order-delivery-types .btn-check');
			self::assertSelectorExists('.order-delivery-city-search [data-delivery-address-target~="cityInput"]');
			self::assertSelectorExists('[data-delivery-address-target~="commentField"]');
			self::assertSelectorExists('.order-summary [data-delivery-address-target~="previewCarrier"]');
			self::assertSelectorExists('[data-delivery-address-target~="notice"] .btn-warning');
			self::assertSelectorExists('.order-builder > .container-fluid > .form-actions');
		self::assertSelectorCount(2, '.form-actions button[type="submit"][form="order-form-new"]');
		self::assertSelectorExists('.form-actions button[name="save"][value="stay"][form="order-form-new"]');
		self::assertSelectorTextContains('.form-actions', 'Save');
		self::assertSelectorTextContains('.form-actions', 'Save and continue');
		self::assertSelectorTextContains('.form-actions', 'Cancel');
	}

	public function testOrderIndexShowsFiltersAboveListWithoutFilterTab(): void
	{
		$this->client->loginUser($this->createUser('order-index-filter-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-index-filter-store-' . uniqid());

		$this->client->request('GET', sprintf('/admin/store/%d/order/?order_filter%%5Bnumber%%5D=SO', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('#order-quick-search');
		self::assertSelectorExists('button[data-bs-target="#order_filter-advanced-filters"]');
		self::assertSelectorExists('#order_filter-advanced-filters form[name="order_filter"]');
		self::assertSelectorExists('.order-quick-filters');
		self::assertSelectorTextContains('.order-quick-filters', 'All');
		self::assertSelectorTextContains('.order-quick-filters', 'Drafts');
		self::assertSelectorTextContains('.order-quick-filters', 'Unpaid');
		self::assertSelectorExists('.order-filter-chips');
		self::assertSelectorNotExists('.tab-search-link');
	}

	public function testOrderIndexQuickUnpaidFilterIncludesUnpaidAndPartiallyPaidOrders(): void
	{
		$this->client->loginUser($this->createUser('order-index-quick-unpaid-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-index-quick-unpaid-store-' . uniqid());
		$unpaidOrder = $this->createOrder(
			$store,
			'SO unpaid quick ' . uniqid(),
			OrderStatus::CONFIRMED,
			PaymentStatusEnum::UNPAID,
		);
		$partiallyPaidOrder = $this->createOrder(
			$store,
			'SO partially paid quick ' . uniqid(),
			OrderStatus::CONFIRMED,
			PaymentStatusEnum::PARTIALLY_PAID,
		);
		$paidOrder = $this->createOrder(
			$store,
			'SO paid quick ' . uniqid(),
			OrderStatus::COMPLETED,
			PaymentStatusEnum::PAID,
		);

		$this->client->request('GET', sprintf('/admin/store/%d/order/?order_filter%%5Bquick%%5D=unpaid', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.order-quick-filter-chip.is-active');
		self::assertSelectorTextContains('.order-quick-filter-chip.is-active', 'Unpaid');
		self::assertSelectorTextContains('body', $unpaidOrder->getNumber());
		self::assertSelectorTextContains('body', $partiallyPaidOrder->getNumber());
		self::assertStringNotContainsString($paidOrder->getNumber(), $this->client->getResponse()->getContent());
	}

	public function testOrderIndexNumberSearchIgnoresCaseAndExtraSpaces(): void
	{
		$this->client->loginUser($this->createUser('order-index-number-search-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-index-number-search-store-' . uniqid());
		$matchingOrder = $this->createOrder(
			$store,
			'SO Search Match ' . uniqid(),
			OrderStatus::CONFIRMED,
			PaymentStatusEnum::UNPAID,
		);
		$otherOrder = $this->createOrder(
			$store,
			'SO Other Number ' . uniqid(),
			OrderStatus::CONFIRMED,
			PaymentStatusEnum::UNPAID,
		);

		$this->client->request('GET', sprintf('/admin/store/%d/order/?order_filter%%5Bnumber%%5D=%%20so%%20%%20%%20search%%20match%%20', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', $matchingOrder->getNumber());
		self::assertStringNotContainsString($otherOrder->getNumber(), $this->client->getResponse()->getContent());
	}

	public function testOrderIndexRestoresActiveTabFromQuery(): void
	{
		$this->client->loginUser($this->createUser('order-index-active-tab-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-index-active-tab-store-' . uniqid());
		$order = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-active-tab-' . uniqid())
			->setCustomerNameSnapshot('Active Tab Customer')
			->setTotalAmount('100.0000')
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase('0.0000');

		$this->entityManager->persist($order);
		$this->entityManager->flush();

		foreach ([
			'show' => 'tab-1',
			'payments' => 'tab-2',
			'comments' => 'tab-3',
			'customer' => 'tab-4',
			'history' => 'tab-5',
		] as $tabKey => $paneId) {
			$this->client->request('GET', sprintf('/admin/store/%d/order/?id=%d&active_tab=%s', $store->getId(), $order->getId(), $tabKey));

			self::assertResponseIsSuccessful();
			self::assertSelectorExists(sprintf('.nav-link.active[data-tab-key="%s"]', $tabKey));
			self::assertSelectorExists(sprintf('#%s.tab-pane.active', $paneId));
		}
	}

	public function testOrderIndexFallsBackToShowTabForInvalidActiveTab(): void
	{
		$this->client->loginUser($this->createUser('order-index-invalid-tab-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-index-invalid-tab-store-' . uniqid());
		$order = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-invalid-tab-' . uniqid())
			->setCustomerNameSnapshot('Invalid Tab Customer')
			->setTotalAmount('100.0000')
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase('0.0000');

		$this->entityManager->persist($order);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/order/?id=%d&active_tab=bad-tab', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.nav-link.active[data-tab-key="show"]');
		self::assertSelectorExists('#tab-1.tab-pane.active');
	}

	public function testOrderIndexRestoresSelectedOrderFromQuery(): void
	{
		$this->client->loginUser($this->createUser('order-index-selected-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-index-selected-store-' . uniqid());
		$firstOrder = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-selected-first-' . uniqid())
			->setCustomerNameSnapshot('First Customer')
			->setTotalAmount('100.0000')
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase('0.0000');
		$secondOrder = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-selected-second-' . uniqid())
			->setCustomerNameSnapshot('Second Customer')
			->setTotalAmount('100.0000')
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase('0.0000');

		$this->entityManager->persist($firstOrder);
		$this->entityManager->persist($secondOrder);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/order/?id=%d', $store->getId(), $firstOrder->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists(sprintf('tr.table-active[id="%d"]', $firstOrder->getId()));
		self::assertSelectorExists(sprintf('tr[id="%d"][data-breadcrumb-label="%s"]', $firstOrder->getId(), $firstOrder->getNumber()));
		self::assertSelectorTextContains('#admin-navbar-breadcrumb', $firstOrder->getNumber());
		self::assertSelectorTextContains('.order-show-card', 'First Customer');
	}

	public function testOrderShowGroupsDetailsWithFallbacksAndAlignedAmounts(): void
	{
		$this->client->loginUser($this->createUser('order-show-details-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-show-details-store-' . uniqid());
		$product = $this->createProduct($store, 'Show card desk');
		$order = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-show-' . uniqid())
			->setCustomerNameSnapshot('Marina Kurceva')
			->setCustomerPhoneSnapshot('+380956554307')
			->setCustomerEmailSnapshot(null)
			->setDeliveryAddress(null)
			->setTotalAmount('10000.0000')
			->setTotalAmountBase('10000.0000')
			->setPaidAmountBase('0.0000');
		$entry = (new OrderEntry())
			->setProduct($product)
			->setProductNameSnapshot('Show card desk')
			->setProductCodeSnapshot($product->getCode())
			->setUnitCodeSnapshot($product->getUnit()?->getCode() ?? 'pc')
			->setUnitNameSnapshot($product->getUnit()?->getName() ?? 'Piece')
			->setQuantity('1.0000')
			->setUnitPrice('10000.0000')
			->setUnitPriceBase('10000.0000')
			->setTotalPrice('10000.0000')
			->setTotalPriceBase('10000.0000');
		$order->addOrderEntry($entry);

		$this->entityManager->persist($order);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.order-show-summary');
		self::assertSelectorTextContains('.order-show-card', $order->getNumber());
		self::assertSelectorTextContains('.order-show-summary', 'Marina Kurceva');
		self::assertSelectorTextContains('.order-show-summary', '+380956554307');
		self::assertSelectorTextContains('.order-show-summary', 'Draft');
		self::assertSelectorTextContains('.order-show-summary', 'Unpaid');
		self::assertSelectorTextContains('.order-show-card .card-title', $order->getNumber());
		self::assertSelectorExists('.order-show-summary__copyable .order-copy-action[data-clipboard-text-value="+380956554307"]');
		self::assertSelectorExists('.order-show-summary__item--statuses.order-show-summary__item--wide .order-show-summary__statuses');
		self::assertSelectorExists('.order-show-grid');
		self::assertSelectorTextContains('.order-show-card', 'Customer details');
		self::assertSelectorTextContains('.order-show-card', 'Payment');
		self::assertSelectorTextContains('.order-show-card', 'Delivery');
		self::assertSelectorTextContains('.order-show-card', 'Products');
		self::assertSelectorTextContains('.order-show-card', 'Inventory documents');
		self::assertSelectorTextContains('.order-show-card', 'Not specified');
		self::assertSelectorTextContains('.order-show-money-list__balance', '10 000.00 UAH');
		self::assertSelectorTextContains('.order-show-money-list', '0.00 UAH');
		self::assertSelectorTextContains('.order-show-product-card', 'Show card desk');
		self::assertSelectorTextContains('.order-show-product-card', '1 pc');
		self::assertSelectorTextContains('.order-show-product-card', '10 000.00 UAH');
		self::assertSelectorExists('.order-show-product-card .order-copy-action[data-clipboard-message-value="Copied"]');
		self::assertSelectorExists('.order-show-product-card [data-controller~="clipboard"]');
		self::assertSelectorExists('.order-show-product-action[aria-label="Open product"]');
	}

	public function testOrderShowPaymentSummaryShowsRemainingDueAndPaidAmounts(): void
	{
		$this->client->loginUser($this->createUser('order-show-payment-summary-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-show-payment-summary-store-' . uniqid());
		$partiallyPaidOrder = $this->createOrder(
			$store,
			'SO-payment-summary-partial-' . uniqid(),
			OrderStatus::CONFIRMED,
			PaymentStatusEnum::PARTIALLY_PAID,
		)
			->setTotalAmount('10000.0000')
			->setTotalAmountBase('10000.0000')
			->setPaidAmountBase('2500.0000');

		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $partiallyPaidOrder->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.order-show-money-list__balance', '7 500.00 UAH');
		self::assertSelectorTextContains('.order-show-money-list', '2 500.00 UAH');
		self::assertSelectorTextContains('.order-show-payment-meta', '7 500.00');
		self::assertSelectorTextContains('.order-show-payment-meta', '2 500.00');
	}

	public function testOrderShowPaidPaymentSummaryShowsZeroDue(): void
	{
		$this->client->loginUser($this->createUser('order-show-payment-paid-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-show-payment-paid-store-' . uniqid());
		$paidOrder = $this->createOrder(
			$store,
			'SO-payment-summary-paid-' . uniqid(),
			OrderStatus::COMPLETED,
			PaymentStatusEnum::PAID,
		)
			->setTotalAmount('10000.0000')
			->setTotalAmountBase('10000.0000')
			->setPaidAmountBase('10000.0000');

		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $paidOrder->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.order-show-money-list__balance', '0.00 UAH');
		self::assertSelectorTextContains('.order-show-money-list', '10 000.00 UAH');
	}

	public function testOrderPaymentsTabUsesPaymentCardsInsteadOfTable(): void
	{
		$this->client->loginUser($this->createUser('order-payment-cards-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-payment-cards-store-' . uniqid());
		$order = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-payments-' . uniqid())
			->setCustomerNameSnapshot('Paid Customer')
			->setTotalAmount('10000.0000')
			->setTotalAmountBase('10000.0000')
			->setPaidAmountBase('10000.0000')
			->setPaymentStatus(PaymentStatusEnum::PAID);
		$payment = (new Payment())
			->setStore($store)
			->setOrder($order)
			->setCurrency($store->getBaseCurrency())
			->setDirection(PaymentDirectionEnum::INCOMING)
			->setType(PaymentTypeEnum::CASH)
			->setAmount('10000.0000')
			->setAmountBase('10000.0000')
			->setPaidAt(new DateTimeImmutable('2026-05-30 17:14:00'));
		$order->addPayment($payment);

		$this->entityManager->persist($order);
		$this->entityManager->persist($payment);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/payment/order/%d/document', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSame(0, $this->client->getCrawler()->selectLink('Full form')->count());
		self::assertSame(0, $this->client->getCrawler()->selectLink('Add incoming payment')->count());
		self::assertSame(0, $this->client->getCrawler()->selectLink('Add outgoing refund')->count());
		self::assertSelectorNotExists('.table-responsive table');
		self::assertSelectorExists('.document-payment-list');
		self::assertSelectorTextContains('.document-payment-card', 'Payment #1');
		self::assertSelectorTextContains('.document-payment-card', '30.05.2026 17:14');
		self::assertSelectorTextContains('.document-payment-card', 'Incoming · Cash');
		self::assertSelectorTextContains('.document-payment-card', '10 000.00 UAH');
		self::assertSelectorTextContains('.document-payment-card', 'Correction');
		self::assertSelectorTextContains('.document-payment-card', '—');
		self::assertSelectorTextContains('.document-payment-status', 'This document is fully paid.');
	}

	public function testUnpaidOrderPaymentsTabShowsIncomingPaymentAction(): void
	{
		$this->client->loginUser($this->createUser('order-payment-action-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-payment-action-store-' . uniqid());
		$order = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-payment-action-' . uniqid())
			->setStatus(OrderStatus::CONFIRMED)
			->setCustomerNameSnapshot('Unpaid Customer')
			->setTotalAmount('10000.0000')
			->setTotalAmountBase('10000.0000')
			->setPaidAmountBase('2500.0000')
			->setPaymentStatus(PaymentStatusEnum::PARTIALLY_PAID);

		$this->entityManager->persist($order);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/payment/order/%d/document', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSame(1, $this->client->getCrawler()->selectLink('Add incoming payment')->count());
		self::assertSame(0, $this->client->getCrawler()->selectLink('Full form')->count());
		self::assertSame(0, $this->client->getCrawler()->selectLink('Add outgoing refund')->count());
		self::assertSame(1, $this->client->getCrawler()->filterXPath('//h6[contains(., "Add payment")]')->count());
		self::assertStringContainsString(
			'order_payment_action=incoming',
			$this->client->getCrawler()->selectLink('Add incoming payment')->link()->getUri(),
		);
	}

	public function testPaymentsTabRecordsPartialPaymentAndThenTheRemainingBalance(): void
	{
		$this->client->loginUser($this->createUser('order-payment-partial-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-payment-partial-' . uniqid());
		$order = $this->createOrder($store, 'SO-payment-partial-' . uniqid(), OrderStatus::CONFIRMED)
			->setTotalAmount('8000.0000')
			->setTotalAmountBase('8000.0000');
		$this->entityManager->flush();

		$storeId = $store->getId();
		$orderId = $order->getId();
		$paymentsPath = sprintf('/admin/store/%d/payment/order/%d/document', $storeId, $orderId);
		$returnPath = sprintf('/admin/store/%d/order/?id=%d&active_tab=payments', $storeId, $orderId);
		$crawler = $this->client->request('GET', $paymentsPath);
		self::assertResponseIsSuccessful();
		$paymentLink = $crawler->selectLink('Add incoming payment')->link();
		$crawler = $this->client->click($paymentLink);
		self::assertResponseIsSuccessful();
		self::assertSelectorExists('#payment_order[disabled] option[value="' . $orderId . '"][selected]');
		self::assertSelectorExists('#payment_direction[disabled] option[value="incoming"][selected]');
		self::assertSelectorExists('#payment_currency[disabled]');
		self::assertSame(8000.0, (float) $crawler->filter('#payment_amount')->attr('value'));

		$form = $crawler->selectButton('Save')->form();
		$this->client->submit($form, ['payment[amount]' => '8001']);
		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
		self::assertSelectorTextContains('form[name="payment"]', 'Payment amount cannot exceed remaining order amount.');

		$crawler = $this->client->click($paymentLink);
		$this->client->submit($crawler->selectButton('Save')->form(), ['payment[amount]' => '500']);
		self::assertResponseRedirects($returnPath);

		$storedOrder = static::getContainer()->get(EntityManagerInterface::class)->find(Order::class, $orderId);
		self::assertSame(PaymentStatusEnum::PARTIALLY_PAID, $storedOrder->getPaymentStatus());
		self::assertCount(1, $storedOrder->getPayments());
		$payment = $storedOrder->getPayments()->first();
		self::assertSame(PaymentDirectionEnum::INCOMING, $payment->getDirection());
		self::assertSame('500.0000', $payment->getAmountBase());

		$crawler = $this->client->request('GET', $paymentsPath);
		self::assertResponseIsSuccessful();
		self::assertSame(7500.0, (float) $crawler->filter('#payment_amount')->attr('value'));
		$this->client->submit($crawler->selectButton('Add payment')->form());
		self::assertResponseRedirects($returnPath);

		$storedOrder = static::getContainer()->get(EntityManagerInterface::class)->find(Order::class, $orderId);
		self::assertSame(PaymentStatusEnum::PAID, $storedOrder->getPaymentStatus());
		self::assertSame('8000.0000', $storedOrder->getPaidAmountBase());
		self::assertCount(2, $storedOrder->getPayments());
	}

	public function testDraftOrderPaymentsTabDoesNotShowIncomingPaymentActions(): void
	{
		$this->client->loginUser($this->createUser('order-payment-draft-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-payment-draft-store-' . uniqid());
		$order = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-payment-draft-' . uniqid())
			->setStatus(OrderStatus::DRAFT)
			->setCustomerNameSnapshot('Draft Customer')
			->setTotalAmount('10000.0000')
			->setTotalAmountBase('10000.0000')
			->setPaidAmountBase('0.0000')
			->setPaymentStatus(PaymentStatusEnum::UNPAID);

		$this->entityManager->persist($order);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/payment/order/%d/document', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSame(0, $this->client->getCrawler()->selectLink('Add incoming payment')->count());
		self::assertSame(0, $this->client->getCrawler()->selectLink('Add outgoing refund')->count());
		self::assertSame(0, $this->client->getCrawler()->filterXPath('//h6[contains(., "Add payment")]')->count());
	}

	public function testCanceledUnpaidOrderPaymentsTabDoesNotShowIncomingPaymentActions(): void
	{
		$this->client->loginUser($this->createUser('order-payment-canceled-unpaid-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-payment-canceled-unpaid-store-' . uniqid());
		$order = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-payment-canceled-unpaid-' . uniqid())
			->setStatus(OrderStatus::CANCELED)
			->setCustomerNameSnapshot('Canceled Unpaid Customer')
			->setTotalAmount('10000.0000')
			->setTotalAmountBase('10000.0000')
			->setPaidAmountBase('0.0000')
			->setPaymentStatus(PaymentStatusEnum::UNPAID);

		$this->entityManager->persist($order);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/payment/order/%d/document', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSame(0, $this->client->getCrawler()->selectLink('Add incoming payment')->count());
		self::assertSame(0, $this->client->getCrawler()->selectLink('Add outgoing refund')->count());
		self::assertSame(0, $this->client->getCrawler()->filterXPath('//h6[contains(., "Add payment")]')->count());
	}

	public function testCanceledPaidOrderShowsManualRefundReviewWarning(): void
	{
		$this->client->loginUser($this->createUser('order-payment-review-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-payment-review-store-' . uniqid());
		$order = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-payment-review-' . uniqid())
			->setStatus(OrderStatus::CANCELED)
			->setCustomerNameSnapshot('Paid Canceled Customer')
			->setTotalAmount('10000.0000')
			->setTotalAmountBase('10000.0000')
			->setPaidAmountBase('10000.0000')
			->setPaymentStatus(PaymentStatusEnum::PAID);
		$payment = (new Payment())
			->setStore($store)
			->setOrder($order)
			->setCurrency($store->getBaseCurrency())
			->setDirection(PaymentDirectionEnum::INCOMING)
			->setType(PaymentTypeEnum::CASH)
			->setAmount('10000.0000')
			->setAmountBase('10000.0000')
			->setPaidAt(new DateTimeImmutable('2026-05-30 17:14:00'));
		$order->addPayment($payment);

		$this->entityManager->persist($order);
		$this->entityManager->persist($payment);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.order-show-card', 'Canceled order still has received payment.');
		self::assertSelectorTextContains('.order-show-card', 'Net paid amount: 10 000.00');

		$this->client->request('GET', sprintf('/admin/store/%d/payment/order/%d/document', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.document-payment-status', 'Canceled order still has received payment.');
		self::assertSelectorTextContains('.document-payment-status', 'Review refund with accounting before closing the financial process.');
		self::assertSelectorTextContains('.document-payment-status', 'Net paid amount: 10 000.00');
		self::assertSelectorTextNotContains('.document-payment-status', 'This document is fully paid.');
		self::assertSame(0, $this->client->getCrawler()->selectLink('Add incoming payment')->count());
		self::assertSame(1, $this->client->getCrawler()->selectLink('Add outgoing refund')->count());
		self::assertSame(0, $this->client->getCrawler()->filterXPath('//h6[contains(., "Add payment")]')->count());
		self::assertStringContainsString(
			'order_payment_action=refund',
			$this->client->getCrawler()->selectLink('Add outgoing refund')->link()->getUri(),
		);
	}

	public function testManualOrderRefundPersistsAsOutgoingAndReducesNetPaidAmount(): void
	{
		$this->client->loginUser($this->createUser('manual-refund-' . uniqid() . '@example.com'));
		$store = $this->createStore('manual-refund-' . uniqid());
		$order = $this->createOrder($store, 'SO-' . uniqid(), OrderStatus::CONFIRMED, PaymentStatusEnum::PARTIALLY_PAID);
		$incomingPayment = (new Payment())
			->setStore($store)
			->setOrder($order)
			->setCurrency($store->getBaseCurrency())
			->setAmount('50.0000')
			->setAmountBase('50.0000');
		$this->entityManager->persist($incomingPayment);
		$this->entityManager->flush();

		$this->submitManualOrderPayment($order, 'outgoing');

		self::assertResponseRedirects();
		$entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$entityManager->clear();
		$refund = $entityManager->getRepository(Payment::class)->findOneBy([
			'order' => $order->getId(),
			'direction' => PaymentDirectionEnum::OUTGOING,
		]);
		self::assertInstanceOf(Payment::class, $refund);
		self::assertSame(PaymentDirectionEnum::OUTGOING, $refund->getDirection());
		self::assertSame('10.0000', $refund->getAmount());
		self::assertSame('10.0000', $refund->getAmountBase());
		self::assertSame('40.0000', $refund->getOrder()?->getPaidAmountBase());
		self::assertSame(2, $entityManager->getRepository(Payment::class)->count(['order' => $order->getId()]));
	}

	#[DataProvider('invalidManualPaymentDirections')]
	public function testManualOrderPaymentRejectsInvalidDirection(
		OrderStatus $status,
		string $direction,
		string $message,
	): void
	{
		$this->client->loginUser($this->createUser('manual-payment-rejected-' . uniqid() . '@example.com'));
		$store = $this->createStore('manual-payment-rejected-' . uniqid());
		$order = $this->createOrder($store, 'SO-' . uniqid(), $status);

		$this->submitManualOrderPayment($order, $direction);

		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
		self::assertSelectorTextContains('form[name="payment"]', $message);
		self::assertSelectorExists(sprintf('#payment_direction option[value="%s"][selected]', $direction));
		$entityManager = static::getContainer()->get(EntityManagerInterface::class);
		self::assertSame(0, $entityManager->getRepository(Payment::class)->count(['order' => $order->getId()]));
	}

	public static function invalidManualPaymentDirections(): iterable
	{
		yield 'refund on unpaid order' => [
			OrderStatus::CONFIRMED,
			'outgoing',
			'Refund amount cannot exceed net paid order amount.',
		];
		yield 'incoming on canceled order' => [
			OrderStatus::CANCELED,
			'incoming',
			'Order payments are allowed only after draft and before cancellation.',
		];
		yield 'empty direction' => [OrderStatus::CONFIRMED, '', 'Select direction.'];
	}

	private function submitManualOrderPayment(Order $order, string $direction): void
	{
		$url = sprintf('/admin/store/%d/payment/new', $order->getStore()->getId());
		$crawler = $this->client->request('GET', $url);
		self::assertResponseIsSuccessful();
		self::assertSelectorExists('#payment_direction option[value=""]');
		self::assertSelectorNotExists('#payment_direction option[value="incoming"][selected]');

		$this->client->request('POST', $url, ['payment' => [
			'direction' => $direction,
			'type' => 'cash',
			'amount' => '10.0000',
			'paidAt' => '2026-05-18T10:00',
			'currency' => $order->getCurrency()?->getCode(),
			'documentType' => 'order',
			'order' => (string) $order->getId(),
			'idempotencyKey' => $crawler->filter('#payment_idempotencyKey')->attr('value'),
			'_token' => $crawler->filter('#payment__token')->attr('value'),
		]]);
	}

	public function testOrderQuickStatusActionReturnsHistoryAndPaymentsFragments(): void
	{
		$this->client->loginUser($this->createUser('order-quick-status-fragments-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-quick-status-fragments-store-' . uniqid());
		$product = $this->createProduct($store, 'Quick status fragment product');
		$order = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-quick-fragments-' . uniqid())
			->setStatus(OrderStatus::DRAFT)
			->setCustomerNameSnapshot('Quick Fragment Customer')
			->setTotalAmount('100.0000')
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase('0.0000')
			->setPaymentStatus(PaymentStatusEnum::UNPAID);
		$entry = (new OrderEntry())
			->setProduct($product)
			->setProductNameSnapshot($product->getName())
			->setProductCodeSnapshot($product->getCode())
			->setUnitCodeSnapshot($product->getUnit()?->getCode() ?? 'pc')
			->setUnitNameSnapshot($product->getUnit()?->getName() ?? 'Piece')
			->setQuantity('1.0000')
			->setUnitPrice('100.0000')
			->setUnitPriceBase('100.0000')
			->setTotalPrice('100.0000')
			->setTotalPriceBase('100.0000');
		$order->addOrderEntry($entry);

		$this->entityManager->persist($order);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId()));
		$form = $crawler
			->filter('form[data-action="submit->reload-card#submitQuickAction"]')
			->first()
			->form();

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

		self::assertArrayHasKey('fragments', $data);
		self::assertArrayHasKey('card', $data['fragments']);
		self::assertArrayHasKey('row', $data['fragments']);
		self::assertArrayHasKey('history', $data['fragments']);
		self::assertArrayHasKey('payments', $data['fragments']);
		self::assertStringContainsString('Awaiting stock', $data['fragments']['row']);
		self::assertStringContainsString('Status changed', $data['fragments']['history']);
		self::assertStringContainsString('Draft', $data['fragments']['history']);
		self::assertStringContainsString('Confirmed', $data['fragments']['history']);
		self::assertStringContainsString('Add incoming payment', $data['fragments']['payments']);
		self::assertStringContainsString('Add payment', $data['fragments']['payments']);
		self::assertStringContainsString('data-reload-card-target="paymentsCard"', $data['fragments']['payments']);
	}

	public function testConfirmProductionOrderWithoutDefaultRecipeReturnsUserSafeQuickActionError(): void
	{
		$this->client->loginUser($this->createUser('order-confirm-production-recipe-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-confirm-production-recipe-store-' . uniqid());
		$product = $this->createProduct($store, 'Production product without recipe', true);
		$warehouse = $this->createWarehouse($store);
		$order = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-production-recipe-' . uniqid())
			->setStatus(OrderStatus::DRAFT)
			->setCustomerNameSnapshot('Production Recipe Customer')
			->setTotalAmount('100.0000')
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase('0.0000')
			->setPaymentStatus(PaymentStatusEnum::UNPAID);
		$entry = (new OrderEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setFulfillmentSource(OrderEntryFulfillmentSource::PRODUCTION)
			->setProductNameSnapshot($product->getName())
			->setProductCodeSnapshot($product->getCode())
			->setUnitCodeSnapshot($product->getUnit()?->getCode() ?? 'pc')
			->setUnitNameSnapshot($product->getUnit()?->getName() ?? 'Piece')
			->setQuantity('1.0000')
			->setUnitPrice('100.0000')
			->setUnitPriceBase('100.0000')
			->setTotalPrice('100.0000')
			->setTotalPriceBase('100.0000');
		$order->addOrderEntry($entry);
		$this->entityManager->persist($order);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId()));
		$form = $crawler->filter('form[action$="/confirm"]')->form();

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

		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame(
			'Product "Production product without recipe" requires an active default production recipe.',
			$data['flashes'][0]['message'] ?? null,
		);
		self::assertArrayHasKey('card', $data['fragments']);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId()));
		$form = $crawler->filter('form[action$="/confirm"]')->form();
		$this->client->request($form->getMethod(), $form->getUri(), $form->getValues());
		self::assertResponseRedirects();

		$reloadedOrder = $this->entityManager->getRepository(Order::class)->find($order->getId());
		self::assertInstanceOf(Order::class, $reloadedOrder);
		self::assertSame(OrderStatus::DRAFT, $reloadedOrder->getStatus());
	}

	public function testNewOrderBuilderFormCanBeSubmitted(): void
	{
		$this->client->loginUser($this->createUser('order-builder-submit-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-submit-store-' . uniqid());
		$customer = $this->createCustomer($store);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$this->client->submit($crawler->filter('#order-form-new')->form(), [
			'order[customer]' => $customer->getId(),
			'order[customerPhone]' => $customer->getPhone(),
			'order[customerName]' => $customer->getName(),
			'order[customerLastName]' => $customer->getLastName(),
			'order[currency]' => $store->getBaseCurrency()?->getCode(),
			'order[deliveryType]' => DeliveryAddressType::MANUAL->value,
			'order[deliveryCityRef]' => 'stale-city-ref',
			'order[deliveryCityName]' => 'Stale city',
			'order[deliveryWarehouseRef]' => 'stale-warehouse-ref',
			'order[deliveryWarehouseName]' => 'Stale warehouse',
			'order[deliveryAddress]' => 'Test delivery address',
			'order[deliveryComment]' => 'Hidden stale courier comment',
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/', $store->getId()));
		$order = $this->entityManager->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]);
			self::assertInstanceOf(Order::class, $order);
			self::assertSame(DeliveryAddressType::MANUAL, $order->getDeliveryType());
			self::assertSame('Test delivery address', $order->getDeliveryAddress());
			self::assertNull($order->getDeliveryCityRef());
			self::assertNull($order->getDeliveryWarehouseRef());
			self::assertNull($this->entityManager->getRepository(OrderComment::class)->findOneBy(['body' => 'Hidden stale courier comment']));
		}

	public function testNewOrderBuilderSavesCourierDeliveryAndRendersSavedType(): void
	{
		$this->client->loginUser($this->createUser('order-builder-courier-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-courier-store-' . uniqid());
		$customer = $this->createCustomer($store);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$this->client->submit($crawler->filter('#order-form-new')->form(), [
			'order[customer]' => $customer->getId(),
			'order[customerPhone]' => $customer->getPhone(),
			'order[customerName]' => $customer->getName(),
			'order[customerLastName]' => $customer->getLastName(),
			'order[currency]' => $store->getBaseCurrency()?->getCode(),
			'order[deliveryType]' => DeliveryAddressType::COURIER->value,
			'order[deliveryCityRef]' => 'city-ref',
			'order[deliveryCityName]' => 'Kyiv (Kyiv region)',
			'order[deliveryWarehouseRef]' => 'stale-warehouse-ref',
			'order[deliveryWarehouseName]' => 'Stale warehouse',
			'order[deliveryAddress]' => 'Khreshchatyk Street, 1',
			'order[deliveryComment]' => 'Call before courier delivery',
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/', $store->getId()));
		$order = $this->entityManager->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]);
		self::assertInstanceOf(Order::class, $order);
		self::assertSame(DeliveryAddressType::COURIER, $order->getDeliveryType());
		self::assertSame('city-ref', $order->getDeliveryCityRef());
		self::assertSame('Kyiv (Kyiv region)', $order->getDeliveryCityName());
		self::assertNull($order->getDeliveryWarehouseRef());
		self::assertSame('Khreshchatyk Street, 1', $order->getDeliveryAddress());
		$comment = $this->entityManager->getRepository(OrderComment::class)->findOneBy([
			'order' => $order,
			'body' => 'Call before courier delivery',
		]);
		self::assertInstanceOf(OrderComment::class, $comment);
		self::assertSame(CommentTypeEnum::GENERAL, $comment->getType());

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('#da-type-courier[checked]');
		self::assertSelectorExists('[data-delivery-address-target~="preview"]');

		$this->client->submit($crawler->filter(sprintf('#order-form-%d', $order->getId()))->form(), [
			'order[deliveryComment]' => 'Second courier instruction',
		]);

		self::assertResponseRedirects();
		self::assertNotNull($this->entityManager->getRepository(OrderComment::class)->findOneBy([
			'order' => $order,
			'body' => 'Second courier instruction',
		]));
	}

	public function testInvalidOrderSubmitDoesNotSaveDeliveryComment(): void
	{
		$this->client->loginUser($this->createUser('order-builder-invalid-delivery-comment-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-invalid-delivery-comment-store-' . uniqid());

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$this->client->submit($crawler->filter('#order-form-new')->form(), [
			'order[customerPhone]' => '',
			'order[customerName]' => '',
			'order[customerLastName]' => '',
			'order[currency]' => $store->getBaseCurrency()?->getCode(),
			'order[deliveryComment]' => 'Must not be saved',
		]);

		self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
		self::assertNull($this->entityManager->getRepository(OrderComment::class)->findOneBy(['body' => 'Must not be saved']));
	}

	public function testDeliveryCommentFieldIsHiddenWithoutCommentPermission(): void
	{
		$user = $this->createUser('order-builder-no-comment-admin-' . uniqid() . '@example.com');
		$this->denyPermission($user, 'order.comment.manage');
		$this->client->loginUser($user);
		$store = $this->createStore('order-builder-no-comment-store-' . uniqid());

		$this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorNotExists('[data-delivery-address-target~="commentField"]');
	}

	public function testDeliveryPayerAndCodControlsAreEditableWithPermission(): void
	{
		$this->client->loginUser($this->createUser('order-builder-payer-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-payer-store-' . uniqid());

		$this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.order-delivery select[name="order[deliveryPayerType]"]');
		self::assertSelectorExists('.order-delivery input[name="order[codEnabled]"]');
		self::assertSelectorTextContains('.order-delivery', 'Recipient');
		self::assertSelectorTextContains('.order-delivery', 'Delivery method');
		self::assertSelectorTextContains('.order-delivery', 'Delivery point');
		self::assertSelectorTextContains('.order-delivery', 'Delivery payment');
		self::assertSelectorNotExists('.order-delivery .order-delivery-section--summary');
		self::assertSelectorExists('.order-summary.order-summary--compact');
		self::assertSelectorTextContains('.order-summary', 'Delivery cost');
		self::assertSelectorExists('.order-summary [data-order-form-target~="deliveryEstimateTotal"]');
		self::assertSelectorExists('.order-summary [data-order-form-target~="deliveryEstimateCodFee"]');
		self::assertSelectorExists('.order-summary [data-order-form-target~="deliveryEstimateState"]');
		self::assertSelectorExists('.order-summary [data-order-form-target~="summaryDiscountLine"][hidden]');
		self::assertSelectorExists('.order-summary [data-order-form-target~="deliveryEstimateCodFeeLine"][hidden]');
		self::assertSelectorExists('.order-summary [data-delivery-cod-chip][hidden]');
		self::assertSelectorTextContains('.order-delivery [data-delivery-address-target~="status"]', 'Not filled');
		self::assertSelectorTextContains('.order-delivery [data-delivery-address-target~="manualAction"]', 'Enter delivery address manually');
		self::assertSelectorExists('.order-delivery input[data-delivery-address-target~="cityInput"]');
		self::assertSelectorExists('.order-delivery input[data-delivery-address-target~="warehouseInput"][disabled]');
		self::assertSelectorExists('.order-delivery [data-delivery-address-target~="cityResults"][hidden]');
		self::assertSelectorExists('.order-delivery [data-delivery-address-target~="warehouseResults"][hidden]');
		self::assertSelectorNotExists('.order-delivery select[data-delivery-address-target~="citySelect"]');
		self::assertSelectorNotExists('.order-delivery select[data-delivery-address-target~="warehouseSelect"]');
		self::assertSelectorExists('.order-delivery input[name="order[deliveryCityRef]"]');
		self::assertSelectorExists('.order-delivery input[name="order[deliveryCityName]"]');
		self::assertSelectorExists('.order-delivery input[name="order[deliveryWarehouseRef]"]');
		self::assertSelectorExists('.order-delivery input[name="order[deliveryWarehouseName]"]');
		self::assertSelectorExists('.order-summary [data-delivery-address-target~="previewPayer"]');
		self::assertSelectorExists('.order-summary [data-delivery-address-target~="previewCod"]');
		self::assertSelectorExists('.order-delivery [data-delivery-address-target~="codDetails"][hidden]');
	}

	public function testDeliveryPayerFieldIsReadOnlyWithoutPermission(): void
	{
		$user = $this->createUser('order-builder-no-payer-admin-' . uniqid() . '@example.com');
		$this->denyPermission($user, 'order.delivery_payer.manage');
		$this->client->loginUser($user);
		$store = $this->createStore('order-builder-no-payer-store-' . uniqid());

		$this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));

		self::assertResponseIsSuccessful();
		// The editable select is gone, replaced by a read-only display; COD stays available.
		self::assertSelectorNotExists('.order-delivery select[name="order[deliveryPayerType]"]');
		self::assertSelectorExists('.order-delivery input.form-control[readonly][data-delivery-address-target~="payerReadonly"]');
		self::assertSelectorExists('.order-delivery input[name="order[codEnabled]"]');
	}

	public function testDeliveryPayerFieldPreselectsCarrierDefault(): void
	{
		$this->client->loginUser($this->createUser('order-builder-payer-default-' . uniqid() . '@example.com'));
		$store = $this->createStoreWithLegalEntity('order-builder-payer-default-store-' . uniqid());
		$carrier = $this->configureCarrierDefaultPayer($store, 'Sender');

		$order = $this->createOrder($store, 'ORD-PAYER-' . uniqid());
		$order->setDeliveryCarrier($carrier);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		// The carrier default payer (Sender) is pre-selected when the order has no own value.
		self::assertSelectorExists('select[name="order[deliveryPayerType]"] option[value="Sender"][selected]');
	}

	public function testNewOrderBuilderFormSavesDraftCommentsWithOrder(): void
	{
		$this->client->loginUser($this->createUser('order-builder-comment-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-comment-store-' . uniqid());
		$customer = $this->createCustomer($store);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/new', $store->getId()), [
			'order' => [
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'draftComments' => [[
					'body' => 'Created with the order',
					'type' => 'warehouse',
					'important' => '1',
				]],
				'_token' => $token,
			],
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/', $store->getId()));

		$order = $this->entityManager->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]);

		self::assertInstanceOf(Order::class, $order);
		$comment = $this->entityManager->getRepository(OrderComment::class)->findOneBy([
			'order' => $order,
			'body' => 'Created with the order',
		]);
		self::assertInstanceOf(OrderComment::class, $comment);
		self::assertSame(CommentTypeEnum::WAREHOUSE, $comment->getType());
		self::assertTrue($comment->isImportant());
	}

	public function testNewOrderBuilderRendersStructuredDraftCommentAfterInvalidSubmit(): void
	{
		$this->client->loginUser($this->createUser('order-builder-invalid-draft-comment-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-invalid-draft-comment-store-' . uniqid());

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/new', $store->getId()), [
			'order' => [
				'customerPhone' => '',
				'customerName' => '',
				'customerLastName' => '',
				'currency' => $store->getBaseCurrency()?->getCode(),
				'draftComments' => [[
					'body' => 'Draft survives invalid submit',
					'type' => 'accounting',
					'important' => '1',
				]],
				'_token' => $token,
			],
		]);

		self::assertResponseStatusCodeSame(422);
		self::assertSelectorTextContains('[data-draft-order-comments-item]', 'Draft survives invalid submit');
		self::assertSelectorTextContains('[data-draft-order-comments-item] [data-draft-order-comments-meta]', 'Accounting');
		self::assertSelectorTextContains('[data-draft-order-comments-item] [data-draft-order-comments-meta]', 'Important');
		self::assertSelectorExists('[data-draft-order-comments-field-name="body"][value="Draft survives invalid submit"]');
		self::assertSelectorExists('[data-draft-order-comments-field-name="type"][value="accounting"]');
		self::assertSelectorExists('[data-draft-order-comments-field-name="important"][value="1"]');
	}

	public function testNewOrderBuilderFormCreatesCustomerWhenCustomerIsNotSelected(): void
	{
		$this->client->loginUser($this->createUser('order-builder-new-customer-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-new-customer-store-' . uniqid());
		$phone = '050 123-45-67';

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$this->client->submit($crawler->filter('#order-form-new')->form(), [
			'order[customerPhone]' => $phone,
			'order[customerName]' => 'Inline',
			'order[customerLastName]' => 'Customer',
			'order[currency]' => $store->getBaseCurrency()?->getCode(),
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/', $store->getId()));

		$customer = $this->entityManager->getRepository(Customer::class)->findOneBy([
			'store' => $store,
			'phone' => '+380501234567',
		]);

		self::assertInstanceOf(Customer::class, $customer);
		self::assertSame('Inline', $customer->getName());
		self::assertSame('Customer', $customer->getLastName());
		self::assertSame('+380501234567', $customer->getPhone());
		self::assertNotNull($this->entityManager->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]));
	}

	public function testNewOrderBuilderFormCanBeSubmittedWithEntry(): void
	{
		$this->client->loginUser($this->createUser('order-builder-entry-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-entry-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store);
		$discountRule = $this->createProductDiscountRule($store, $product, '10.0000');

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/new', $store->getId()), [
			'order' => [
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [
					[
						'product' => $product->getId(),
						'quantity' => '2',
						'unitPrice' => '10.0000',
						'discountMode' => 'rule',
						'discountRule' => $discountRule->getId(),
						'discountPercent' => '10.0000',
					],
				],
				'_token' => $token,
			],
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/', $store->getId()));

		$order = $this->entityManager->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]);

		self::assertInstanceOf(Order::class, $order);
		self::assertSame('18.0000', $order->getTotalAmount());
		self::assertCount(1, $order->getOrderEntries());

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorCount(2, '[data-order-form-target~="entries"] [data-order-entry-target~="discountRule"] option');
		self::assertSelectorTextContains('[data-order-form-target~="entries"] [data-order-entry-target~="discountRule"]', 'No discount');
		self::assertSelectorTextContains('[data-order-form-target~="entries"] [data-order-entry-target~="discountRule"]', $discountRule->getName());
		self::assertSelectorTextContains('[data-order-form-target~="entries"] .order-entry-head__avail', (string) $product->getUnit()?->getCode());
		self::assertSelectorExists('[data-order-form-target~="entries"] .order-entry-discount.col-md-3');
		self::assertSelectorExists('[data-order-form-target~="entries"] .order-entry-discount > .order-entry-discount-select .form-select.form-select-sm');
		self::assertSelectorExists('[data-order-form-target~="entries"] .order-entry-discount > .order-entry-manual-field .input-group.input-group-sm');
		self::assertSelectorExists('[data-order-form-target~="entries"] .order-entry-total.col-md-4');
	}

	public function testDashboardCountsOrderOnlyAfterConfirmation(): void
	{
		$this->client->loginUser($this->createUser('dashboard-order-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('dashboard-order-store-' . uniqid());
		$otherStore = $this->createStore('dashboard-other-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store);
		$product->setBaseSalePrice('8000.0000');
		$warehouse = $this->createWarehouse($store);
		$this->createWarehouseStock($warehouse, $product, '1.0000');

		foreach ([$store, $otherStore] as $fixtureStore) {
			$this->entityManager->persist((new Order())
				->setStore($fixtureStore)
				->setCurrency($fixtureStore->getBaseCurrency())
				->setNumber('SO-dashboard-' . uniqid())
				->setStatus(OrderStatus::CONFIRMED)
				->setTotalAmount('1000.0000')
				->setTotalAmountBase('1000.0000')
				->setPaidAmountBase('200.0000')
				->setPaymentStatus(PaymentStatusEnum::PARTIALLY_PAID));
		}
		$this->entityManager->flush();

		$from = new DateTimeImmutable('yesterday');
		$to = new DateTimeImmutable('tomorrow');
		$dashboardPath = sprintf('/admin/store/%d/main?from=%s&to=%s', $store->getId(), $from->format('Y-m-d'), $to->format('Y-m-d'));
		$this->assertDashboardOrderMetrics($dashboardPath, '1', '1 000.00 UAH', '800.00 UAH');

		$newOrderPath = sprintf('/admin/store/%d/order/new', $store->getId());
		$crawler = $this->client->request('GET', $newOrderPath);
		$this->client->request('POST', $newOrderPath, [
			'order' => [
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()->getCode(),
				'orderEntries' => [
					[
						'product' => $product->getId(),
						'fulfillmentSource' => OrderEntryFulfillmentSource::STOCK->value,
						'warehouse' => $warehouse->getId(),
						'quantity' => '1',
						'unitPrice' => '8000.0000',
					],
				],
				'_token' => $crawler->filter('input[name="order[_token]"]')->attr('value'),
			],
		]);
		self::assertResponseRedirects(sprintf('/admin/store/%d/order/', $store->getId()));

		$order = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]);
		self::assertInstanceOf(Order::class, $order);
		self::assertSame(OrderStatus::DRAFT, $order->getStatus());
		self::assertSame('8000.0000', $order->getTotalAmountBase());
		$this->assertDashboardOrderMetrics($dashboardPath, '1', '1 000.00 UAH', '800.00 UAH');

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/show', $store->getId(), $order->getId()));
		$form = $crawler->filter('form[data-action="submit->reload-card#submitQuickAction"]')->first()->form();
		$this->client->submit($form, [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
		self::assertResponseIsSuccessful();
		$this->assertDashboardOrderMetrics($dashboardPath, '2', '4 500.00 UAH', '8 800.00 UAH');
	}

	public function testExplicitNoDiscountDoesNotApplyDefaultRule(): void
	{
		$this->client->loginUser($this->createUser('order-builder-no-discount-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-no-discount-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store);
		$this->createProductDiscountRule($store, $product, '10.0000');

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/new', $store->getId()), [
			'order' => [
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [
					[
						'product' => $product->getId(),
						'quantity' => '2',
						'unitPrice' => '10.0000',
						'discountMode' => 'none',
						'discountRule' => '',
						'discountPercent' => '',
					],
				],
				'_token' => $token,
			],
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/', $store->getId()));

		$order = $this->entityManager->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]);

		self::assertInstanceOf(Order::class, $order);
		self::assertSame('20.0000', $order->getTotalAmount());
		self::assertNull($order->getDiscountAmount());
		self::assertSame(OrderDiscountModeEnum::NONE, $order->getOrderEntries()->first()->getDiscountMode());
		self::assertNull($order->getOrderEntries()->first()->getDiscountRule());
	}

	public function testOrderEntryValidationErrorsAreRendered(): void
	{
		$this->client->loginUser($this->createUser('order-builder-entry-error-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-entry-error-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/new', $store->getId()), [
			'order' => [
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [
					[
						'product' => $product->getId(),
						'quantity' => '0',
						'unitPrice' => '10.0000',
					],
				],
				'_token' => $token,
			],
		]);

		self::assertResponseStatusCodeSame(422);
		self::assertSelectorTextContains('.order-entry-item .form-error', 'Quantity must be greater than zero.');
	}

	public function testPcsOrderEntryQuantityMustBeInteger(): void
	{
		$this->client->loginUser($this->createUser('order-builder-entry-integer-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-entry-integer-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/new', $store->getId()), [
			'order' => [
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [
					[
						'product' => $product->getId(),
						'quantity' => '1.0000',
						'unitPrice' => '10.0000',
					],
				],
				'_token' => $token,
			],
		]);

		self::assertResponseStatusCodeSame(422);
		self::assertSelectorTextContains('.order-entry-item .form-error', 'Quantity must be an integer.');
	}

	public function testStockOrderEntryQuantityCannotExceedAvailableQuantity(): void
	{
		$this->client->loginUser($this->createUser('order-builder-entry-stock-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-entry-stock-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store);
		$warehouse = $this->createWarehouse($store);
		$this->createWarehouseStock($warehouse, $product, '2.00', '1.0000');

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/new', $store->getId()), [
			'order' => [
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [
					[
						'product' => $product->getId(),
						'warehouse' => $warehouse->getId(),
						'quantity' => '2',
						'unitPrice' => '10.0000',
					],
				],
				'_token' => $token,
			],
		]);

		self::assertResponseStatusCodeSame(422);
		self::assertSelectorTextContains('.order-entry-item .form-error', 'Insufficient stock. Available quantity: 1.0000.');
	}

	public function testProductOptionsAreLimitedToCurrentStore(): void
	{
		$this->client->loginUser($this->createUser('order-builder-options-admin-' . uniqid() . '@example.com'));
		$currentStore = $this->createStore('order-builder-options-store-' . uniqid());
		$otherStore = $this->createStore('order-builder-options-other-store-' . uniqid());
		$currentProduct = $this->createProduct($currentStore, 'Shared search product current');
		$otherProduct = $this->createProduct($otherStore, 'Shared search product other');

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/product-search?q=Shared%%20search',
			$currentStore->getId()
		));

		self::assertResponseIsSuccessful();

		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		$ids = array_column($data['products'], 'id');

		self::assertContains($currentProduct->getId(), $ids);
		self::assertNotContains($otherProduct->getId(), $ids);
	}

	public function testRelatedProductsEndpointReturnsRelatedProductsForStore(): void
	{
		$this->client->loginUser($this->createUser('order-builder-related-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-related-store-' . uniqid());
		$table = $this->createProduct($store, 'Related table');
		$chair = $this->createProduct($store, 'Related chair');

		$relation = (new ProductRelation())
			->setProduct($table)
			->setRelatedProduct($chair)
			->setType(ProductRelationTypeEnum::ACCESSORY);
		$this->entityManager->persist($relation);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/related-products?productId=%d',
			$store->getId(),
			$table->getId(),
		));

		self::assertResponseIsSuccessful();

		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		$ids = array_column($data['products'], 'id');

		self::assertContains($chair->getId(), $ids);
		self::assertNotContains($table->getId(), $ids);
	}

	public function testRelatedProductsEndpointReturnsEmptyForProductWithoutRelations(): void
	{
		$this->client->loginUser($this->createUser('order-builder-related-empty-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-related-empty-store-' . uniqid());
		$product = $this->createProduct($store, 'Lonely product');

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/related-products?productId=%d',
			$store->getId(),
			$product->getId(),
		));

		self::assertResponseIsSuccessful();

		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertSame([], $data['products']);
	}

	public function testProductSearchUsesRequestedOrderCurrencyForPrice(): void
	{
		$this->client->loginUser($this->createUser('order-builder-currency-search-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-currency-search-store-' . uniqid());
		$orderCurrency = $this->createCurrencyWithCode('D' . substr(uniqid(), -2), 'Document currency');
		$product = $this->createProduct($store, 'Currency search product');
		$product->setBaseSalePrice('410.0000');
		$this->createExchangeRate($orderCurrency, $store->getBaseCurrency(), $store, '41.00000000');
		$this->entityManager->flush();

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/product-search?q=Currency%%20search&currency=%s',
			$store->getId(),
			$orderCurrency->getCode(),
		));

		self::assertResponseIsSuccessful();

		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertCount(1, $data['products']);
		self::assertSame($product->getId(), $data['products'][0]['id']);
		self::assertSame('10.0000', $data['products'][0]['price']);
	}

	public function testProductSearchReturnsDefaultDiscountForDiscountedPricePreview(): void
	{
		$this->client->loginUser($this->createUser('order-builder-discount-search-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-discount-search-store-' . uniqid());
		$product = $this->createProduct($store, 'Discount search product');
		$discountRule = $this->createProductDiscountRule($store, $product, '10.0000');

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/product-search?q=Discount%%20search',
			$store->getId(),
		));

		self::assertResponseIsSuccessful();

		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertCount(1, $data['products']);
		self::assertSame('10.0000', $data['products'][0]['price']);
		self::assertSame($discountRule->getId(), $data['products'][0]['defaultDiscountRuleId']);
		self::assertSame('10.0000', $data['products'][0]['discountRules'][0]['percent']);
		self::assertTrue($data['products'][0]['discountRules'][0]['isDefault']);
	}

	public function testProductSearchKeepsProductWithoutResolvablePriceAvailableForManualPricing(): void
	{
		$this->client->loginUser($this->createUser('order-builder-no-price-search-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-no-price-search-store-' . uniqid());
		$product = $this->createProduct($store, 'Manual price product');
		$product->setBaseSalePrice(null);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/product-search?q=Manual%%20price',
			$store->getId(),
		));

		self::assertResponseIsSuccessful();

		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertCount(1, $data['products']);
		self::assertSame($product->getId(), $data['products'][0]['id']);
		self::assertNull($data['products'][0]['price']);
	}

	public function testCustomerSearchReturnsOnlyCurrentStoreCustomersByPhone(): void
	{
		$this->client->loginUser($this->createUser('order-builder-customer-search-admin-' . uniqid() . '@example.com'));
		$currentStore = $this->createStore('order-builder-customer-search-store-' . uniqid());
		$otherStore = $this->createStore('order-builder-customer-search-other-store-' . uniqid());
		$currentCustomer = $this->createCustomer($currentStore);
		$otherCustomer = $this->createCustomer($otherStore);
		$currentCustomer->setPhone('+380501234567');
		$otherCustomer->setPhone('+380501234567');
		$this->entityManager->flush();

		foreach (['05012', '+380 (50) 123-45-67', '(050) 123-45-67', '123-45'] as $phone) {
			$this->client->request('GET', sprintf('/api/admin/store/%d/order/customer-search', $currentStore->getId()), [
				'phone' => $phone,
			]);
			self::assertResponseIsSuccessful();

			$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
			self::assertSame([$currentCustomer->getId()], array_column($data['customers'], 'id'), $phone);
		}
	}

	public function testProductOptionsCanBePaginated(): void
	{
		$this->client->loginUser($this->createUser('order-builder-options-page-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-options-page-store-' . uniqid());
		$firstProduct = $this->createProduct($store, 'Paged search product A');
		$secondProduct = $this->createProduct($store, 'Paged search product B');

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/product-search?q=Paged%%20search&page=1&limit=1',
			$store->getId()
		));

		self::assertResponseIsSuccessful();
		$firstPage = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertTrue($firstPage['hasMore']);
		self::assertSame(1, $firstPage['page']);
		self::assertCount(1, $firstPage['products']);
		self::assertSame($firstProduct->getId(), $firstPage['products'][0]['id']);

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/product-search?q=Paged%%20search&page=2&limit=1',
			$store->getId()
		));

		self::assertResponseIsSuccessful();
		$secondPage = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertFalse($secondPage['hasMore']);
		self::assertSame(2, $secondPage['page']);
		self::assertCount(1, $secondPage['products']);
		self::assertSame($secondProduct->getId(), $secondPage['products'][0]['id']);
	}

	public function testProductSearchExcludesAlreadySelectedOrderEntryOptions(): void
	{
		$this->client->loginUser($this->createUser('order-builder-options-exclude-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-options-exclude-store-' . uniqid());
		$product = $this->createProduct($store, 'Filtered option product');
		$firstWarehouse = $this->createWarehouse($store);
		$secondWarehouse = $this->createWarehouse($store);
		$this->createWarehouseStock($firstWarehouse, $product, '5.00');
		$this->createWarehouseStock($secondWarehouse, $product, '7.00');

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/product-search?q=Filtered%%20option&excludedOptions[]=stock:%d:%d',
			$store->getId(),
			$product->getId(),
			$firstWarehouse->getId(),
		));

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertCount(1, $data['products']);
		self::assertSame($product->getId(), $data['products'][0]['id']);
		self::assertCount(1, $data['products'][0]['stockOptions']);
		self::assertSame($secondWarehouse->getId(), $data['products'][0]['stockOptions'][0]['warehouseId']);

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/product-search?q=Filtered%%20option&excludedOptions[]=stock:%d:%d&excludedOptions[]=stock:%d:%d',
			$store->getId(),
			$product->getId(),
			$firstWarehouse->getId(),
			$product->getId(),
			$secondWarehouse->getId(),
		));

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertSame([], $data['products']);
	}

	public function testProductSearchShowsWarehouseBatchesAsSeparateOldestFirstOptions(): void
	{
		$this->client->loginUser($this->createUser('order-builder-batch-options-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-batch-options-store-' . uniqid());
		$product = $this->createProduct($store, 'Batch option product');
		$warehouse = $this->createWarehouse($store);
		$warehouseStock = $this->createWarehouseStock($warehouse, $product, '5.0000');
		$olderBatch = $this->createWarehouseStockBatch($warehouseStock, '2.0000', '11.0000', '2026-01-01 00:00:00');
		$newerBatch = $this->createWarehouseStockBatch($warehouseStock, '3.0000', '12.0000', '2026-01-02 00:00:00');

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/product-search?q=Batch%%20option',
			$store->getId(),
		));

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertCount(1, $data['products']);
		self::assertCount(2, $data['products'][0]['stockOptions']);
		self::assertSame($olderBatch->getId(), $data['products'][0]['stockOptions'][0]['batchId']);
		self::assertSame('2.0000', $data['products'][0]['stockOptions'][0]['available']);
		self::assertSame('11.0000', $data['products'][0]['stockOptions'][0]['price']);
		self::assertSame($newerBatch->getId(), $data['products'][0]['stockOptions'][1]['batchId']);
		self::assertSame('3.0000', $data['products'][0]['stockOptions'][1]['available']);
		self::assertSame('12.0000', $data['products'][0]['stockOptions'][1]['price']);

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/product-search?q=Batch%%20option&excludedOptions[]=stock:%d:%d:%d',
			$store->getId(),
			$product->getId(),
			$warehouse->getId(),
			$olderBatch->getId(),
		));

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertCount(1, $data['products']);
		self::assertCount(1, $data['products'][0]['stockOptions']);
		self::assertSame($newerBatch->getId(), $data['products'][0]['stockOptions'][0]['batchId']);
	}

	public function testProductSearchExcludesAlreadySelectedProductionOption(): void
	{
		$this->client->loginUser($this->createUser('order-builder-options-production-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-options-production-store-' . uniqid());
		$product = $this->createProduct($store, 'Filtered production product', true);

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/order/product-search?q=Filtered%%20production&excludedOptions[]=production:%d',
			$store->getId(),
			$product->getId(),
		));

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertSame([], $data['products']);
	}

	public function testOrderSummaryCanBeCalculatedByAjax(): void
	{
		$this->client->loginUser($this->createUser('order-builder-summary-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-summary-store-' . uniqid());
		$product = $this->createProduct($store);

		$this->client->request('POST', sprintf('/api/admin/store/%d/order/summary', $store->getId()), [
			'order' => [
				'orderEntries' => [
					'0' => [
						'product' => $product->getId(),
						'quantity' => '2.0000',
						'unitPrice' => '15.0000',
						'discountAmount' => '5.0000',
					],
				],
			],
		], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertSame(1, $data['count']);
		self::assertSame('30.00', $data['subtotal']);
		self::assertSame('5.00', $data['discount']);
		self::assertSame('25.00', $data['total']);
		self::assertSame('0.00', $data['deliveryCost']);
		self::assertSame('0.00', $data['codFee']);
		self::assertSame('25.00', $data['payableTotal']);
		self::assertSame('25.00', $data['lineTotals'][0]);
	}

	public function testOrderSummaryIncludesDeliveryAndCodFeeInPayableTotal(): void
	{
		$this->client->loginUser($this->createUser('order-builder-summary-delivery-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-summary-delivery-store-' . uniqid());
		$product = $this->createProduct($store);

		$this->client->request('POST', sprintf('/api/admin/store/%d/order/summary', $store->getId()), [
			'order' => [
				'deliveryCost' => '42.0000',
				'codEnabled' => '1',
				'codFee' => '14.0000',
				'orderEntries' => [
					'0' => [
						'product' => $product->getId(),
						'quantity' => '2.0000',
						'unitPrice' => '15.0000',
						'discountAmount' => '5.0000',
					],
				],
			],
		], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertSame('25.00', $data['total']);
		self::assertSame('42.00', $data['deliveryCost']);
		self::assertSame('14.00', $data['codFee']);
		self::assertSame('81.00', $data['payableTotal']);
	}

	public function testOrderSummaryIgnoresCodFeeWhenCodIsDisabled(): void
	{
		$this->client->loginUser($this->createUser('order-builder-summary-no-cod-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-summary-no-cod-store-' . uniqid());

		$this->client->request('POST', sprintf('/api/admin/store/%d/order/summary', $store->getId()), [
			'order' => [
				'deliveryCost' => '10.0000',
				'codEnabled' => '0',
				'codFee' => '99.0000',
				'orderEntries' => [
					'0' => [
						'quantity' => '1.0000',
						'unitPrice' => '20.0000',
					],
				],
			],
		], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertSame('20.00', $data['total']);
		self::assertSame('10.00', $data['deliveryCost']);
		self::assertSame('0.00', $data['codFee']);
		self::assertSame('30.00', $data['payableTotal']);
	}

	public function testOrderSummaryKeepsExistingEntryWhenProductIsNotSubmitted(): void
	{
		$this->client->loginUser($this->createUser('order-builder-summary-existing-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-summary-existing-store-' . uniqid());

		$this->client->request('POST', sprintf('/api/admin/store/%d/order/summary', $store->getId()), [
			'order' => [
				'orderEntries' => [
					'0' => [
						'quantity' => '3.0000',
						'unitPrice' => '10.0000',
						'discountAmount' => '2.0000',
					],
				],
			],
		], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertSame(1, $data['count']);
		self::assertSame('30.00', $data['subtotal']);
		self::assertSame('2.00', $data['discount']);
		self::assertSame('28.00', $data['total']);
		self::assertSame('28.00', $data['lineTotals'][0]);
	}

	public function testOrderSummaryAcceptsDiscountAlias(): void
	{
		$this->client->loginUser($this->createUser('order-builder-summary-discount-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-summary-discount-store-' . uniqid());
		$product = $this->createProduct($store);

		$this->client->request('POST', sprintf('/api/admin/store/%d/order/summary', $store->getId()), [
			'order' => [
				'orderEntries' => [
					'0' => [
						'product' => $product->getId(),
						'quantity' => '4.0000',
						'unitPrice' => '10.0000',
						'discount' => '7.0000',
					],
				],
			],
		], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

		self::assertResponseIsSuccessful();
		$data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

		self::assertSame('40.00', $data['subtotal']);
		self::assertSame('7.00', $data['discount']);
		self::assertSame('33.00', $data['total']);
		self::assertSame('33.00', $data['lineTotals'][0]);
	}

	#[DataProvider('batchBackorderSettings')]
	public function testNewOrderFormHandlesQuantityAboveSelectedBatchStock(bool $allowBackorders): void
	{
		$this->client->loginUser($this->createUser('order-builder-backorder-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-backorder-store-' . uniqid())->setAllowBackorders($allowBackorders);
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store, 'Backorder batch product');
		$warehouse = $this->createWarehouse($store);
		$stock = $this->createWarehouseStock($warehouse, $product, '10.0000');
		$batch = $this->createWarehouseStockBatch($stock, '10.0000', '10.0000', '2026-01-01 00:00:00');
		$orderListUrl = sprintf('/admin/store/%d/order/', $store->getId());
		$crawler = $this->client->request('GET', $orderListUrl . 'new');
		self::assertResponseIsSuccessful();
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');

		$this->client->request('POST', $orderListUrl . 'new', [
			'order' => [
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [[
					'product' => $product->getId(),
					'warehouse' => $warehouse->getId(),
					'warehouseStockBatchId' => $batch->getId(),
					'fulfillmentSource' => OrderEntryFulfillmentSource::STOCK->value,
					'quantity' => '11',
					'unitPrice' => '10.0000',
				]],
				'_token' => $token,
			],
		]);

		$entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$order = $entityManager->getRepository(Order::class)->findOneBy(['store' => $store->getId()]);
		self::assertSame('0.0000', $entityManager->find(WarehouseStock::class, $stock->getId())->getReservedQuantity());
		if (!$allowBackorders) {
			self::assertResponseStatusCodeSame(422);
			self::assertSelectorTextContains('.order-entry-item .form-error', 'Insufficient stock. Available quantity: 10.0000.');
			self::assertNull($order);
			return;
		}

		self::assertResponseRedirects();
		self::assertInstanceOf(Order::class, $order);
		self::assertSame(OrderStatus::DRAFT, $order->getStatus());
		self::assertCount(2, $order->getOrderEntries());
		$allocated = $order->getOrderEntries()->findFirst(static fn (int $index, OrderEntry $entry): bool => $entry->getWarehouseStockBatch() !== null);
		$backorder = $order->getOrderEntries()->findFirst(static fn (int $index, OrderEntry $entry): bool => $entry->getWarehouseStockBatch() === null);
		self::assertSame('10.0000', $allocated?->getQuantity());
		self::assertSame($batch->getId(), $allocated->getWarehouseStockBatch()?->getId());
		self::assertSame('1.0000', $backorder?->getQuantity());
		self::assertSame($warehouse->getId(), $backorder->getWarehouse()?->getId());
		self::assertSame($allocated->getUnitPrice(), $backorder->getUnitPrice());

		$confirmUrl = $orderListUrl . $order->getId() . '/confirm';
		$crawler = $this->client->request('GET', $orderListUrl . '?id=' . $order->getId());
		$confirmToken = $crawler->filter(sprintf('form[action="%s"] input[name="_token"]', $confirmUrl))->attr('value');
		$this->client->request('POST', $confirmUrl, ['_token' => $confirmToken]);
		self::assertResponseRedirects();

		$entityManager = static::getContainer()->get(EntityManagerInterface::class);
		self::assertSame(OrderStatus::AWAITING_STOCK, $entityManager->find(Order::class, $order->getId())->getStatus());
		self::assertSame('10.0000', $entityManager->find(WarehouseStock::class, $stock->getId())->getReservedQuantity());
		$reservations = $entityManager->find(OrderEntry::class, $allocated->getId())->getStockReservations();
		self::assertCount(1, $reservations);
		self::assertSame('10.0000', $reservations->first()->getQuantity());
		self::assertSame($batch->getId(), $reservations->first()->getWarehouseStockBatch()?->getId());
		self::assertCount(0, $entityManager->find(OrderEntry::class, $backorder->getId())->getStockReservations());
	}

	public static function batchBackorderSettings(): iterable
	{
		yield 'enabled' => [true];
		yield 'disabled' => [false];
	}

	public function testExistingOrderEntryKeepsProductWhenEditFormIsSubmittedWithoutProductField(): void
	{
		$this->client->loginUser($this->createUser('order-builder-edit-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-edit-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/new', $store->getId()), [
			'order' => [
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [
					[
						'product' => $product->getId(),
						'quantity' => '1',
						'unitPrice' => '10.0000',
					],
				],
				'_token' => $token,
			],
		]);

		$order = $this->entityManager->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]);
		self::assertInstanceOf(Order::class, $order);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));
		self::assertSelectorTextContains('.navbar-page-header__title', 'Edit order');
		self::assertSelectorTextContains('.navbar-page-header__subtitle', $order->getNumber());
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', $order->getNumber());
		self::assertSelectorCount(2, sprintf('.form-actions button[type="submit"][form="order-form-%d"]', $order->getId()));
		self::assertSame('1', $crawler->filter('[data-order-entry-target~="quantity"]')->attr('value'));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');
		$version = $crawler->filter('input[name="order[version]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()), [
			'order' => [
				'version' => $version,
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [
					[
						'quantity' => '3',
						'unitPrice' => '10.0000',
					],
				],
				'_token' => $token,
			],
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d', $store->getId(), $order->getId()));
		$this->entityManager->refresh($order);
		self::assertSame('30.0000', $order->getTotalAmount());
		self::assertSame($product->getId(), $order->getOrderEntries()->first()->getProduct()?->getId());
	}

	public function testEntryCardHidesSourceSelectorAndShowsWarehouseOnlyForProduction(): void
	{
		$this->client->loginUser($this->createUser('order-builder-entry-source-ui-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-entry-source-ui-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$stockProduct = $this->createProduct($store, 'Stock source UI product');
		$productionProduct = $this->createProduct($store, 'Production source UI product', true);
		$serviceProduct = $this->createProduct($store, 'Service source UI product')->setProductKind(ProductKindEnum::SERVICE);
		$warehouse = $this->createWarehouse($store);
		$order = (new Order())
			->setStore($store)
			->setCustomer($customer)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-source-ui-' . uniqid());
		$stockEntry = $this->orderEntry($stockProduct, OrderEntryFulfillmentSource::STOCK, $warehouse);
		$productionEntry = $this->orderEntry($productionProduct, OrderEntryFulfillmentSource::PRODUCTION, $warehouse);
		$serviceEntry = $this->orderEntry($serviceProduct, OrderEntryFulfillmentSource::SERVICE);
		$order
			->addOrderEntry($stockEntry)
			->addOrderEntry($productionEntry)
			->addOrderEntry($serviceEntry);
		$this->entityManager->persist($order);
		$this->entityManager->persist($stockEntry);
		$this->entityManager->persist($productionEntry);
		$this->entityManager->persist($serviceEntry);
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorCount(3, '[data-order-form-target~="entries"] [data-order-entry-target~="source"].d-none');
		self::assertSelectorNotExists('[data-order-form-target~="entries"] label + [data-order-entry-target~="source"].form-select');
		self::assertSelectorExists('[data-order-form-target~="entries"] [data-source-type="production"] [data-order-entry-target~="warehouseField"]:not(.d-none)');
		self::assertSelectorCount(2, '[data-order-form-target~="entries"] [data-order-entry-target~="warehouseField"].d-none');
	}

	public function testStockEntryWithoutWarehouseShowsCompactWarehouseChoiceWithAvailability(): void
	{
		$this->client->loginUser($this->createUser('order-builder-missing-warehouse-ui-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-missing-warehouse-ui-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store, 'Missing warehouse product');
		$recommendedWarehouse = $this->createWarehouse($store);
		$otherWarehouse = $this->createWarehouse($store);
		$this->createWarehouseStock($recommendedWarehouse, $product, '8.0000', '2.0000');
		$this->createWarehouseStock($otherWarehouse, $product, '5.0000', '1.0000');
		$order = (new Order())
			->setStore($store)
			->setCustomer($customer)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-missing-warehouse-ui-' . uniqid());
		$entry = $this->orderEntry($product, OrderEntryFulfillmentSource::STOCK);
		$order->addOrderEntry($entry);
		$this->entityManager->persist($order);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('[data-source-type="stock"] [data-order-entry-target~="warehouseField"]:not(.d-none)');
		self::assertSelectorTextContains('[data-order-entry-target~="sourceLabel"]', 'Warehouse not selected');
		$options = $crawler->filter('[data-order-entry-target~="warehouse"] option[value]');
		self::assertSame((string) $recommendedWarehouse->getId(), $options->eq(1)->attr('value'));
		self::assertSame('6.0000', $options->eq(1)->attr('data-available'));
		self::assertSame('1', $options->eq(1)->attr('data-recommended'));
		self::assertStringContainsString('Recommended', $options->eq(1)->text());
		self::assertSame((string) $otherWarehouse->getId(), $options->eq(2)->attr('value'));
	}

	public function testExistingStockEntryWithoutWarehouseCanReceiveWarehouseOnce(): void
	{
		$this->client->loginUser($this->createUser('order-builder-missing-warehouse-submit-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-missing-warehouse-submit-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store, 'Assignable warehouse product');
		$warehouse = $this->createWarehouse($store);
		$warehouseStock = $this->createWarehouseStock($warehouse, $product, '5.0000');
		$batch = $this->createWarehouseStockBatch($warehouseStock, '5.0000', '10.0000', '2026-01-01 00:00:00');
		$order = (new Order())
			->setStore($store)
			->setCustomer($customer)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-assign-warehouse-' . uniqid());
		$entry = $this->orderEntry($product, OrderEntryFulfillmentSource::STOCK);
		$order->addOrderEntry($entry);
		$this->entityManager->persist($order);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');
		$version = $crawler->filter('input[name="order[version]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()), [
			'order' => [
				'version' => $version,
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [[
					'fulfillmentSource' => OrderEntryFulfillmentSource::PRODUCTION->value,
					'warehouse' => $warehouse->getId(),
					'warehouseStockBatchId' => $batch->getId(),
					'quantity' => '1',
					'unitPrice' => '10.0000',
				]],
				'_token' => $token,
			],
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d', $store->getId(), $order->getId()));
		$savedOrder = $this->entityManager->getRepository(Order::class)->find($order->getId());
		self::assertInstanceOf(Order::class, $savedOrder);
		self::assertSame(OrderEntryFulfillmentSource::STOCK, $savedOrder->getOrderEntries()->first()->getFulfillmentSource());
		self::assertSame($warehouse->getId(), $savedOrder->getOrderEntries()->first()->getWarehouse()?->getId());
		self::assertNull($savedOrder->getOrderEntries()->first()->getWarehouseStockBatch());
	}

	public function testMissingWarehouseEntryCanBeSavedAsRowsDistributedAcrossWarehouses(): void
	{
		$this->client->loginUser($this->createUser('order-builder-distributed-warehouse-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-distributed-warehouse-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store, 'Distributed warehouse product');
		$firstWarehouse = $this->createWarehouse($store);
		$secondWarehouse = $this->createWarehouse($store);
		$this->createWarehouseStock($firstWarehouse, $product, '5.0000');
		$this->createWarehouseStock($secondWarehouse, $product, '3.0000');
		$order = (new Order())
			->setStore($store)
			->setCustomer($customer)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-distributed-warehouse-' . uniqid());
		$entry = $this->orderEntry($product, OrderEntryFulfillmentSource::STOCK)->setQuantity('8.0000');
		$order->addOrderEntry($entry);
		$this->entityManager->persist($order);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');
		$version = $crawler->filter('input[name="order[version]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()), [
			'order' => [
				'version' => $version,
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [
					[
						'fulfillmentSource' => OrderEntryFulfillmentSource::STOCK->value,
						'warehouse' => $firstWarehouse->getId(),
						'quantity' => '5',
						'unitPrice' => '10.0000',
					],
					[
						'product' => $product->getId(),
						'fulfillmentSource' => OrderEntryFulfillmentSource::STOCK->value,
						'warehouse' => $secondWarehouse->getId(),
						'quantity' => '3',
						'unitPrice' => '10.0000',
					],
				],
				'_token' => $token,
			],
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d', $store->getId(), $order->getId()));
		$savedOrder = $this->entityManager->getRepository(Order::class)->find($order->getId());
		self::assertInstanceOf(Order::class, $savedOrder);
		self::assertCount(2, $savedOrder->getOrderEntries());
		$entriesByWarehouse = [];
		foreach ($savedOrder->getOrderEntries() as $savedEntry) {
			$entriesByWarehouse[$savedEntry->getWarehouse()?->getId()] = $savedEntry->getQuantity();
		}
		self::assertSame('5.0000', $entriesByWarehouse[$firstWarehouse->getId()] ?? null);
		self::assertSame('3.0000', $entriesByWarehouse[$secondWarehouse->getId()] ?? null);
	}

	public function testExistingOrderEntryFulfillmentSourceCannotBeChangedBySubmit(): void
	{
		$this->client->loginUser($this->createUser('order-builder-entry-source-submit-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-entry-source-submit-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store, 'Immutable production source product', true);
		$warehouse = $this->createWarehouse($store);
		$newProductionWarehouse = $this->createWarehouse($store);
		$order = (new Order())
			->setStore($store)
			->setCustomer($customer)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-source-submit-' . uniqid());
		$entry = $this->orderEntry($product, OrderEntryFulfillmentSource::PRODUCTION, $warehouse);
		$order->addOrderEntry($entry);
		$this->entityManager->persist($order);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');
		$version = $crawler->filter('input[name="order[version]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()), [
			'order' => [
				'version' => $version,
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [[
					'fulfillmentSource' => OrderEntryFulfillmentSource::STOCK->value,
					'warehouse' => $newProductionWarehouse->getId(),
					'quantity' => '1',
					'unitPrice' => '10.0000',
				]],
				'_token' => $token,
			],
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d', $store->getId(), $order->getId()));
		$savedOrder = $this->entityManager->getRepository(Order::class)->find($order->getId());
		self::assertInstanceOf(Order::class, $savedOrder);
		self::assertSame(OrderEntryFulfillmentSource::PRODUCTION, $savedOrder->getOrderEntries()->first()->getFulfillmentSource());
		self::assertSame($newProductionWarehouse->getId(), $savedOrder->getOrderEntries()->first()->getWarehouse()?->getId());
	}

	public function testExistingStockEntryWarehouseCannotBeChangedBySubmit(): void
	{
		$this->client->loginUser($this->createUser('order-builder-entry-stock-warehouse-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-entry-stock-warehouse-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store, 'Immutable stock warehouse product');
		$warehouse = $this->createWarehouse($store);
		$otherWarehouse = $this->createWarehouse($store);
		$this->createWarehouseStock($warehouse, $product, '2.0000');
		$this->createWarehouseStock($otherWarehouse, $product, '2.0000');
		$order = (new Order())
			->setStore($store)
			->setCustomer($customer)
			->setCurrency($store->getBaseCurrency())
			->setNumber('SO-stock-warehouse-' . uniqid());
		$entry = $this->orderEntry($product, OrderEntryFulfillmentSource::STOCK, $warehouse);
		$order->addOrderEntry($entry);
		$this->entityManager->persist($order);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');
		$version = $crawler->filter('input[name="order[version]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()), [
			'order' => [
				'version' => $version,
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [[
					'fulfillmentSource' => OrderEntryFulfillmentSource::PRODUCTION->value,
					'warehouse' => $otherWarehouse->getId(),
					'quantity' => '1',
					'unitPrice' => '10.0000',
				]],
				'_token' => $token,
			],
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d', $store->getId(), $order->getId()));
		$savedOrder = $this->entityManager->getRepository(Order::class)->find($order->getId());
		self::assertInstanceOf(Order::class, $savedOrder);
		self::assertSame(OrderEntryFulfillmentSource::STOCK, $savedOrder->getOrderEntries()->first()->getFulfillmentSource());
		self::assertSame($warehouse->getId(), $savedOrder->getOrderEntries()->first()->getWarehouse()?->getId());
	}

	public function testInvalidProductionEntryKeepsWarehouseFieldVisibleAndSelected(): void
	{
		$this->client->loginUser($this->createUser('order-builder-production-rerender-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('order-builder-production-rerender-store-' . uniqid());
		$customer = $this->createCustomer($store);
		$product = $this->createProduct($store, 'Production rerender product', true);
		$warehouse = $this->createWarehouse($store);
		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$token = $crawler->filter('input[name="order[_token]"]')->attr('value');

		$this->client->request('POST', sprintf('/admin/store/%d/order/new', $store->getId()), [
			'order' => [
				'customer' => $customer->getId(),
				'customerPhone' => $customer->getPhone(),
				'customerName' => $customer->getName(),
				'customerLastName' => $customer->getLastName(),
				'currency' => $store->getBaseCurrency()?->getCode(),
				'orderEntries' => [[
					'product' => $product->getId(),
					'fulfillmentSource' => OrderEntryFulfillmentSource::PRODUCTION->value,
					'warehouse' => $warehouse->getId(),
					'quantity' => '0',
					'unitPrice' => '10.0000',
				]],
				'_token' => $token,
			],
		]);

		self::assertResponseStatusCodeSame(422);
		self::assertSelectorExists('[data-order-form-target~="entries"] [data-source-type="production"] [data-order-entry-target~="warehouseField"]:not(.d-none)');
		self::assertSelectorExists(sprintf('[data-order-form-target~="entries"] [data-order-entry-target~="warehouse"] option[value="%d"][selected]', $warehouse->getId()));
		self::assertSelectorTextContains('.order-entry-item .form-error', 'Quantity must be greater than zero.');
	}

	public function testEditPageShowsCommentsAndHistory(): void
	{
		$user = $this->createUser('order-builder-edit-history-admin-' . uniqid() . '@example.com');
		$this->client->loginUser($user);
		$store = $this->createStore('order-builder-edit-history-store-' . uniqid());
		$customer = $this->createCustomer($store);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$this->client->submit($crawler->filter('#order-form-new')->form(), [
			'order[customer]' => $customer->getId(),
			'order[customerPhone]' => $customer->getPhone(),
			'order[customerName]' => $customer->getName(),
			'order[customerLastName]' => $customer->getLastName(),
			'order[currency]' => $store->getBaseCurrency()?->getCode(),
		]);

		$order = $this->entityManager->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]);
		self::assertInstanceOf(Order::class, $order);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));
		self::assertSelectorNotExists('.order-history-compact__toggle');
		$commentForm = $crawler->selectButton('Add comment')->form([
			'body' => 'Visible on edit page',
		]);
		$this->client->submit($commentForm);
		self::assertResponseRedirects(sprintf('/admin/store/%d/order/?id=%d&page=1', $store->getId(), $order->getId()));

		$this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', 'Visible on edit page');
		self::assertSelectorTextContains('body', 'History');
		self::assertSelectorTextContains('body', 'Order created');
		self::assertSelectorExists('.order-discussion > .order-history-card');
		self::assertSelectorNotExists('.order-history-card > .card-header');
		self::assertSelectorExists(sprintf('.order-history-compact [data-bs-target="#order-history-%d-details"]', $order->getId()));
		self::assertSelectorExists('.order-history-compact__scroll-frame > .order-history-compact__scroll > .order-history-compact__entry');
		self::assertSelectorExists(sprintf('.order-history-compact__scroll-frame > .order-history-compact__scroll > #order-history-%d-details', $order->getId()));
		self::assertSelectorNotExists(sprintf('#order-history-%d-details.show', $order->getId()));
		self::assertSelectorExists(sprintf('.order-history-compact__toggle[aria-expanded="false"][aria-controls="order-history-%d-details"]', $order->getId()));
		self::assertSelectorNotExists(sprintf('#order-history-%d-details .order-history-compact__scroll-frame', $order->getId()));
		self::assertSelectorExists('.order-history-compact__toggle-icon--closed.fa-chevron-down');
		self::assertSelectorExists('.order-history-compact__toggle-icon--open.fa-chevron-up');
		self::assertSelectorNotExists('.order-history-compact a');
	}

	public function testHistoryCardEndpointUsesSharedCardForAjaxRefresh(): void
	{
		$user = $this->createUser('order-builder-index-history-admin-' . uniqid() . '@example.com');
		$this->client->loginUser($user);
		$store = $this->createStore('order-builder-index-history-store-' . uniqid());
		$order = $this->createOrder($store, 'ORDER-HISTORY-' . uniqid());
		foreach (['Order created', 'Order updated'] as $title) {
			$this->entityManager->persist(
				(new OrderHistory())
					->setOrder($order)
					->setEventKey('order.test')
					->setSource(OrderHistorySource::SYSTEM)
					->setTitle($title),
			);
		}
		$this->entityManager->flush();

		$this->client->request('GET', sprintf('/admin/store/%d/order/%d/history', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.order-history-card[data-reload-card-target~="historyCard"]');
		self::assertSelectorExists('.order-history-card > .card-body > .order-history-compact');
		self::assertSelectorNotExists('.order-history-card > .card-header');
		self::assertSelectorExists(sprintf('#order-history-%d-details.show', $order->getId()));
		self::assertSelectorExists(sprintf('.order-history-compact__toggle[aria-expanded="true"][aria-controls="order-history-%d-details"]', $order->getId()));
	}

	public function testCommentsCardOnIndexPageIsPreparedForAjaxRefresh(): void
	{
		$user = $this->createUser('order-builder-index-comments-admin-' . uniqid() . '@example.com');
		$this->client->loginUser($user);
		$store = $this->createStore('order-builder-index-comments-store-' . uniqid());
		$customer = $this->createCustomer($store);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$this->client->submit($crawler->filter('#order-form-new')->form(), [
			'order[customer]' => $customer->getId(),
			'order[customerPhone]' => $customer->getPhone(),
			'order[customerName]' => $customer->getName(),
			'order[customerLastName]' => $customer->getLastName(),
			'order[currency]' => $store->getBaseCurrency()?->getCode(),
		]);

		$order = $this->entityManager->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]);
		self::assertInstanceOf(Order::class, $order);

		$this->client->request('GET', sprintf('/admin/store/%d/order/%d/comments', $store->getId(), $order->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('[data-controller~="order-discussion"]');
		self::assertSelectorExists('[data-order-discussion-refresh-comments-url-value]');
		self::assertSelectorExists('[data-order-discussion-refresh-history-url-value]');
	}

	public function testEditPageAddsCommentWithoutRedirectForXmlHttpRequest(): void
	{
		$user = $this->createUser('order-builder-edit-ajax-comment-admin-' . uniqid() . '@example.com');
		$this->client->loginUser($user);
		$store = $this->createStore('order-builder-edit-ajax-comment-store-' . uniqid());
		$customer = $this->createCustomer($store);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$this->client->submit($crawler->filter('#order-form-new')->form(), [
			'order[customer]' => $customer->getId(),
			'order[customerPhone]' => $customer->getPhone(),
			'order[customerName]' => $customer->getName(),
			'order[customerLastName]' => $customer->getLastName(),
			'order[currency]' => $store->getBaseCurrency()?->getCode(),
		]);

		$order = $this->entityManager->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]);
		self::assertInstanceOf(Order::class, $order);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));
		$commentForm = $crawler->selectButton('Add comment')->form([
			'body' => 'Added without page reload',
		]);

		$this->client->request(
			$commentForm->getMethod(),
			$commentForm->getUri(),
			$commentForm->getValues(),
			[],
			['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
		);

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', 'Added without page reload');
		self::assertSelectorExists('[data-controller~="order-discussion"]');
		self::assertSelectorTextContains('body', 'Comment added');
	}

	public function testEditPageEditsAndDeletesCommentWithoutRedirectForXmlHttpRequest(): void
	{
		$user = $this->createUser('order-builder-edit-ajax-update-comment-admin-' . uniqid() . '@example.com');
		$this->client->loginUser($user);
		$store = $this->createStore('order-builder-edit-ajax-update-comment-store-' . uniqid());
		$customer = $this->createCustomer($store);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/new', $store->getId()));
		$this->client->submit($crawler->filter('#order-form-new')->form(), [
			'order[customer]' => $customer->getId(),
			'order[customerPhone]' => $customer->getPhone(),
			'order[customerName]' => $customer->getName(),
			'order[customerLastName]' => $customer->getLastName(),
			'order[currency]' => $store->getBaseCurrency()?->getCode(),
		]);

		$order = $this->entityManager->getRepository(Order::class)->findOneBy([
			'store' => $store,
			'customer' => $customer,
		]);
		self::assertInstanceOf(Order::class, $order);

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/order/%d/edit', $store->getId(), $order->getId()));
		$commentForm = $crawler->selectButton('Add comment')->form([
			'body' => 'Comment before edit',
		]);
		$crawler = $this->client->request(
			$commentForm->getMethod(),
			$commentForm->getUri(),
			$commentForm->getValues(),
			[],
			['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
		);

		$editForm = $crawler->filter('[data-order-discussion-target~="editForm"]')->form([
			'body' => 'Comment after edit',
		]);
		$crawler = $this->client->request(
			$editForm->getMethod(),
			$editForm->getUri(),
			$editForm->getValues(),
			[],
			['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
		);

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', 'Comment after edit');
		self::assertSelectorTextContains('body', 'Comment edited');

		$deleteForm = $crawler->filter('form[data-confirm="Delete comment?"]')->form();
		$this->client->request(
			$deleteForm->getMethod(),
			$deleteForm->getUri(),
			$deleteForm->getValues(),
			[],
			['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
		);

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', 'No comments.');
		self::assertSelectorNotExists('[data-order-discussion-comment]');
		self::assertSelectorTextContains('body', 'Comment deleted');
	}

	private function assertDashboardOrderMetrics(string $path, string $count, string $average, string $unpaid): void
	{
		$crawler = $this->client->request('GET', $path);
		self::assertResponseIsSuccessful();
		self::assertSame($count, $crawler->filterXPath('//div[normalize-space(.)="Orders"]/following-sibling::h4')->text());
		self::assertSame($average, $crawler->filterXPath('//div[normalize-space(.)="Average order value"]/following-sibling::h4')->text());
		self::assertSame($unpaid, $crawler->filterXPath('//div[normalize-space(.)="Unpaid orders"]/following-sibling::h4')->text());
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

	private function denyPermission(User $user, string $code): void
	{
		$permission = $this->entityManager->getRepository(Permission::class)->findOneBy(['code' => $code]);
		if (!$permission instanceof Permission) {
			$permission = (new Permission())
				->setCode($code)
				->setName($code)
				->setCategory('Orders');
			$this->entityManager->persist($permission);
		}

		$user->addPermissionOverride(
			(new UserPermissionOverride())
				->setPermission($permission)
				->setEffect(PermissionOverrideEffect::DENY)
		);
		$this->entityManager->flush();
	}

	private function createStore(string $slug): Store
	{
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($this->createCurrency());

		$this->entityManager->persist($store);
		$this->entityManager->flush();

		return $store;
	}

	private function createStoreWithLegalEntity(string $slug): Store
	{
		$legalEntity = (new LegalEntity())
			->setName('LE-' . $slug)
			->setType(LegalEntityTypeEnum::FOP)
			->setTaxNumber(substr(str_replace('.', '', uniqid('', true)), 0, 12))
			->setTaxSystem(TaxSystemEnum::SIMPLIFIED);
		$this->entityManager->persist($legalEntity);

		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($this->createCurrency())
			->setLegalEntity($legalEntity);

		$this->entityManager->persist($store);
		$this->entityManager->flush();

		return $store;
	}

	private function configureCarrierDefaultPayer(Store $store, string $payerType): DeliveryCarrier
	{
		$carrier = $this->entityManager->getRepository(DeliveryCarrier::class)->findOneBy(['code' => 'nova_poshta'])
			?? throw new \RuntimeException('Nova Poshta carrier must be seeded by migration.');

		$account = (new CarrierAccount())
			->setCarrier($carrier)
			->setLegalEntity($store->getLegalEntity())
			->setEnabled(true)
			->setIsDefault(true);
		$link = (new CarrierStoreLink())->setStore($store)->setAccount($account)->setEnabled(true);
		$defaults = (new CarrierShipmentDefaults())->setStoreLink($link)->setPayerType($payerType);

		$this->entityManager->persist($account);
		$this->entityManager->persist($link);
		$this->entityManager->persist($defaults);
		$this->entityManager->flush();

		return $carrier;
	}

	private function createCurrency(): Currency
	{
		return $this->createCurrencyWithCode('UAH', 'Ukrainian hryvnia');
	}

	private function createCurrencyWithCode(string $code, string $name): Currency
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find($code);

		if ($currency instanceof Currency) {
			return $currency;
		}

		$currency = (new Currency())
			->setCode($code)
			->setName($name)
			->setSymbol($code)
			->setDecimalPlaces(2);

		$this->entityManager->persist($currency);
		$this->entityManager->flush();

		return $currency;
	}

	private function createOrder(
		Store $store,
		string $number,
		OrderStatus $status = OrderStatus::DRAFT,
		PaymentStatusEnum $paymentStatus = PaymentStatusEnum::UNPAID,
	): Order
	{
		$order = (new Order())
			->setStore($store)
			->setCurrency($store->getBaseCurrency())
			->setNumber($number)
			->setStatus($status)
			->setCustomerNameSnapshot('Filter Customer')
			->setTotalAmount('100.0000')
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase($paymentStatus === PaymentStatusEnum::UNPAID ? '0.0000' : '50.0000')
			->setPaymentStatus($paymentStatus);

		$this->entityManager->persist($order);
		$this->entityManager->flush();

		return $order;
	}

	private function createExchangeRate(Currency $fromCurrency, ?Currency $toCurrency, Store $store, string $rate): ExchangeRate
	{
		$exchangeRate = (new ExchangeRate())
			->setFromCurrency($fromCurrency)
			->setToCurrency($toCurrency)
			->setStore($store)
			->setRate($rate)
			->setValidFrom(new DateTimeImmutable('2026-01-01 00:00:00'));

		$this->entityManager->persist($exchangeRate);
		$this->entityManager->flush();

		return $exchangeRate;
	}

	private function createCustomer(Store $store): Customer
	{
		$customer = (new Customer())
			->setName('Order customer ' . uniqid())
			->setLastName('Test')
			->setPhone('+380' . random_int(100000000, 999999999))
			->setEmail('order-customer-' . uniqid() . '@example.com')
			->setStore($store);

		$this->entityManager->persist($customer);
		$this->entityManager->flush();

		return $customer;
	}

	private function createProduct(Store $store, ?string $name = null, bool $canBeManufactured = false): Product
	{
		$category = (new Category())
			->setName('Order category ' . uniqid())
			->setLevel(1)
			->setStore($store);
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
			->setName($name ?? 'Order product ' . uniqid())
			->setCode('order-product-' . uniqid())
			->setBaseSalePrice('10.0000')
			->setCanBeSold(true)
			->setCanBePurchased(false)
			->setCanBeManufactured($canBeManufactured);

		$this->entityManager->persist($category);
		$this->entityManager->persist($unit);
		$this->entityManager->persist($product);
		$this->entityManager->flush();

		return $product;
	}

	private function createProductDiscountRule(Store $store, Product $product, string $percent): ProductDiscountRule
	{
		$rule = (new ProductDiscountRule())
			->setStore($store)
			->setName('Order discount ' . uniqid())
			->setPercent($percent)
			->setIsDefault(true);
		$rule->addTarget((new ProductDiscountTarget())
			->setTargetType(ProductDiscountTargetTypeEnum::PRODUCT)
			->setProduct($product));

		$this->entityManager->persist($rule);
		$this->entityManager->flush();

		return $rule;
	}

	private function createWarehouse(Store $store): Warehouse
	{
		$warehouse = (new Warehouse())
			->setName('Order warehouse ' . uniqid())
			->setStore($store);

		$this->entityManager->persist($warehouse);
		$this->entityManager->flush();

		return $warehouse;
	}

	private function orderEntry(
		Product $product,
		OrderEntryFulfillmentSource $fulfillmentSource,
		?Warehouse $warehouse = null,
	): OrderEntry {
		return (new OrderEntry())
			->setProduct($product)
			->setWarehouse($warehouse)
			->setFulfillmentSource($fulfillmentSource)
			->setProductNameSnapshot($product->getName())
			->setProductCodeSnapshot($product->getCode())
			->setUnitCodeSnapshot($product->getUnit()?->getCode() ?? 'pc')
			->setUnitNameSnapshot($product->getUnit()?->getName() ?? 'Piece')
			->setQuantity('1.0000')
			->setUnitPrice('10.0000')
			->setUnitPriceBase('10.0000')
			->setTotalPrice('10.0000')
			->setTotalPriceBase('10.0000');
	}

	private function createWarehouseStock(Warehouse $warehouse, Product $product, string $quantityOnHand, string $reservedQuantity = '0.0000'): WarehouseStock
	{
		$warehouseStock = (new WarehouseStock())
			->setWarehouse($warehouse)
			->setProduct($product)
			->setQuantityOnHand($quantityOnHand)
			->setReservedQuantity($reservedQuantity)
			->setAverageCost('0.0000');
		$product->addWarehouseStock($warehouseStock);

		$this->entityManager->persist($warehouseStock);
		$this->entityManager->flush();

		return $warehouseStock;
	}

	private function createWarehouseStockBatch(WarehouseStock $warehouseStock, string $quantity, string $salePrice, string $receivedAt): WarehouseStockBatch
	{
		$batch = (new WarehouseStockBatch())
			->setWarehouseStock($warehouseStock)
			->setInitialQuantity($quantity)
			->setRemainingQuantity($quantity)
			->setUnitCost('1.0000')
			->setSalePrice($salePrice)
			->setReceivedAt(new DateTimeImmutable($receivedAt));
		$warehouseStock->addWarehouseStockBatch($batch);

		$this->entityManager->persist($batch);
		$this->entityManager->flush();

		return $batch;
	}
}
