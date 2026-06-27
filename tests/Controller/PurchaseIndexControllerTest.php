<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Product;
use App\Entity\Purchase;
use App\Entity\PurchaseEntry;
use App\Entity\PurchaseStatus;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Entity\Warehouse;
use App\Enum\PaymentStatusEnum;
use App\Enum\ProductKindEnum;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class PurchaseIndexControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testPurchaseIndexShowsOrderStyleToolbarAndTabs(): void
	{
		$this->client->loginUser($this->createUser('purchase-index-toolbar-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('purchase-index-toolbar-store-' . uniqid());

		$this->client->request('GET', sprintf('/admin/store/%d/purchase/?purchase_filter%%5Bnumber%%5D=PO', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('#purchase-quick-search');
		self::assertSelectorExists('button[data-bs-target="#purchase_filter-advanced-filters"]');
		self::assertSelectorExists('#purchase_filter-advanced-filters form[name="purchase_filter"]');
		self::assertSelectorExists('.order-quick-filters');
		self::assertSelectorTextContains('.order-quick-filters', 'All');
		self::assertSelectorTextContains('.order-quick-filters', 'Drafts');
		self::assertSelectorTextContains('.order-quick-filters', 'Unpaid');
		self::assertSelectorTextContains('.order-quick-filters', 'Returned');
		self::assertSelectorExists('.order-filter-chips');
		self::assertSelectorNotExists('.tab-search-link');
		self::assertStringContainsString('class="sticky-top tab tab-card"', (string) $this->client->getResponse()->getContent());
	}

	public function testPurchaseFormUsesNavbarHeaderAndStickyActions(): void
	{
		$this->client->loginUser($this->createUser('purchase-form-layout-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('purchase-form-layout-store-' . uniqid());

		$this->client->request('GET', sprintf('/admin/store/%d/purchase/new', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__title', 'New purchase');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'Purchases');
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', 'New');
		self::assertSelectorNotExists('main.content h1');
		self::assertSelectorExists('main.purchase-form.collection-form');
		self::assertSelectorExists('#purchase-form > .form-actions');
		self::assertSelectorTextContains('.form-actions', 'Save');
		self::assertSelectorTextContains('.form-actions', 'Save and continue');
		self::assertSelectorTextContains('.form-actions', 'Cancel');
		self::assertSelectorTextContains('button[data-action="purchase-form#addEntry"]', 'Add product');
		self::assertSelectorExists('.purchase-form-summary');
		self::assertSelectorExists('.purchase-form-summary__empty[data-purchase-form-target~="summaryEmpty"]');
		self::assertSelectorExists('.purchase-form-summary__content[data-purchase-form-target~="summaryContent"]');
		self::assertSelectorTextContains('.purchase-form-summary__group--operations', 'Operational');
		self::assertSelectorTextContains('.purchase-form-summary__group--financial', 'Financial');
		self::assertSelectorExists('[data-purchase-form-target~="summaryPurchaseWithDelivery"]');
		self::assertSelectorExists('[data-purchase-form-target~="summaryMargin"]');

		$purchase = $this->createPurchase($store, 'PO-form-layout-' . uniqid(), 'Form Layout Supplier');

		$this->client->request('GET', sprintf('/admin/store/%d/purchase/%d/edit', $store->getId(), $purchase->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.navbar-page-header__title', 'Edit purchase');
		self::assertSelectorTextContains('.navbar-page-header__subtitle', $purchase->getNumber());
		self::assertSelectorTextContains('.navbar-page-header__breadcrumb', $purchase->getNumber());
		self::assertSelectorNotExists('main.content h1');
		self::assertSelectorExists('#purchase-form > .form-actions');
		self::assertSelectorExists('.purchase-entry');
		self::assertSelectorExists('.purchase-entry.collection-form-entry');
		self::assertSelectorExists('.purchase-entry.collection-form-entry--persisted[data-collection-entry-state="persisted"]');
		self::assertSelectorExists('template .purchase-entry.collection-form-entry--new[data-collection-entry-state="new"]');
		self::assertSelectorNotExists('.purchase-entry.is-empty, .purchase-entry.is-filled');
		self::assertSelectorExists('.purchase-entry-list');
		self::assertSelectorExists('.purchase-entry-list.collection-form-entry-list');
		self::assertSelectorExists('.purchase-entry__fields');
		self::assertSelectorExists('.purchase-entry > .purchase-entry__remove[data-action="purchase-form#removeEntry"]');
		self::assertSelectorExists('.purchase-entry > .collection-form-entry__remove.purchase-entry__remove');
		self::assertSelectorExists('.purchase-entry__top-row > .purchase-entry__field--product');
		self::assertSelectorExists('.purchase-entry__top-row > .purchase-entry__field--warehouse');
		self::assertSelectorExists('.purchase-entry__numbers-row > .purchase-entry__field--quantity');
		self::assertSelectorExists('.purchase-entry__numbers-row > .purchase-entry__field--unit-cost');
		self::assertSelectorExists('.purchase-entry__numbers-row > .purchase-entry__field--sale-price');
		self::assertSelectorExists('.purchase-entry__field--product');
		self::assertSelectorExists('.purchase-entry__field--warehouse');
		self::assertSelectorExists('.purchase-entry__field--quantity');
		self::assertSelectorExists('.purchase-entry__field--unit-cost');
		self::assertSelectorExists('.purchase-entry__field--sale-price');
		self::assertSelectorExists('.purchase-entry select.select2[data-purchase-form-target~="product"]');
		self::assertSelectorExists('.purchase-entry select.select2[data-purchase-form-target~="warehouse"]');
		self::assertSelectorExists('[data-purchase-form-target~="quantity"][data-action="input->purchase-form#recalculate"]');
		self::assertSelectorExists('[data-purchase-form-target~="unitCost"][data-action="input->purchase-form#recalculate"]');
		self::assertSelectorExists('[data-purchase-form-target~="salePrice"][data-action="input->purchase-form#recalculate"]');
		self::assertSelectorTextContains('.purchase-entry__field--unit-cost', 'Unit cost');
		self::assertSelectorTextContains('.purchase-entry__field--unit-cost', 'UAH / unit');
		self::assertSelectorTextContains('.purchase-entry__field--sale-price', 'UAH / unit');
		self::assertSelectorExists('[data-purchase-form-target~="rowSummary"]');
		self::assertSelectorExists('[data-purchase-form-target~="rowMarginPercent"]');
		self::assertSelectorTextContains('label[for="purchase_invoiceNumber"]', 'Invoice number');
		self::assertSelectorTextContains('label[for="purchase_deliveryCost"]', 'Delivery cost');
		self::assertSelectorTextNotContains('.col-12.col-xl-8', 'Total base');
	}

	public function testPurchaseProductSearchUsesSharedRankingFiltersAndPagination(): void
	{
		$this->client->loginUser($this->createUser('purchase-product-search-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('purchase-product-search-store-' . uniqid());
		$otherStore = $this->createStore('purchase-product-search-other-store-' . uniqid());
		[, $firstProduct] = $this->createWarehouseAndProduct($store, 'purchase-product-search-first');
		[, $secondProduct] = $this->createWarehouseAndProduct($store, 'purchase-product-search-second');
		[, $notPurchasable] = $this->createWarehouseAndProduct($store, 'purchase-product-search-disabled');
		[, $otherStoreProduct] = $this->createWarehouseAndProduct($otherStore, 'purchase-product-search-other');

		$purchaseCategory = $firstProduct->getCategory();
		self::assertInstanceOf(Category::class, $purchaseCategory);
		$purchaseCategory->setName('Purchase category match');
		$secondProduct->setCategory($purchaseCategory);
		$notPurchasable->setCategory($purchaseCategory);
		$otherStoreProduct->getCategory()?->setName('Purchase category match');
		$firstProduct->setName('Shared Alpha product');
		$secondProduct->setName('Shared Beta product');
		$notPurchasable->setName('Shared Disabled product');
		$otherStoreProduct->setName('Shared Other product');
		$firstProduct->setCode('shared-purchase-a');
		$secondProduct->setCode('shared-purchase-b');
		$notPurchasable->setCode('shared-purchase-disabled')->setCanBePurchased(false);
		$otherStoreProduct->setCode('shared-purchase-other');
		$this->entityManager->flush();

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/purchase/product-search?q=shared%%20category&page=1&limit=1',
			$store->getId(),
		));

		self::assertResponseIsSuccessful();
		$firstPage = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertCount(1, $firstPage['results']);
		self::assertSame($firstProduct->getId(), $firstPage['results'][0]['id']);
		self::assertSame(['more' => true], $firstPage['pagination']);

		$this->client->request('GET', sprintf(
			'/api/admin/store/%d/purchase/product-search?q=shared%%20category&page=2&limit=1',
			$store->getId(),
		));

		self::assertResponseIsSuccessful();
		$secondPage = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame([$secondProduct->getId()], array_column($secondPage['results'], 'id'));
		self::assertSame(['more' => false], $secondPage['pagination']);

		$this->client->request('GET', sprintf('/api/admin/store/%d/purchase/product-search?q=sh', $store->getId()));

		self::assertResponseIsSuccessful();
		$shortQuery = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame(['results' => [], 'pagination' => ['more' => false]], $shortQuery);
	}

	public function testPurchaseFormShowsEntryValidationErrorsInline(): void
	{
		$this->client->loginUser($this->createUser('purchase-form-validation-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('purchase-form-validation-store-' . uniqid());
		$purchase = $this->createPurchase($store, 'PO-form-validation-' . uniqid(), 'Validation Supplier');

		$crawler = $this->client->request('GET', sprintf('/admin/store/%d/purchase/%d/edit', $store->getId(), $purchase->getId()));
		$form = $crawler->selectButton('Save')->form();
		$form['purchase[purchaseEntries][0][quantity]'] = '0';
		$form['purchase[purchaseEntries][0][unitCost]'] = '-1';

		$this->client->submit($form);

		self::assertResponseStatusCodeSame(422);
		self::assertSelectorExists('.purchase-entry.border-danger');
		self::assertSelectorTextContains('.purchase-entry', 'Quantity must be greater than zero.');
		self::assertSelectorTextContains('.purchase-entry', 'Unit cost cannot be negative.');
	}

	public function testPurchaseIndexQuickUnpaidFilterIncludesUnpaidAndPartiallyPaidPurchases(): void
	{
		$this->client->loginUser($this->createUser('purchase-index-quick-unpaid-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('purchase-index-quick-unpaid-store-' . uniqid());
		$unpaidPurchase = $this->createPurchase($store, 'PO-unpaid-' . uniqid(), 'Unpaid Supplier', PurchaseStatus::ORDERED, PaymentStatusEnum::UNPAID);
		$partiallyPaidPurchase = $this->createPurchase($store, 'PO-partial-' . uniqid(), 'Partial Supplier', PurchaseStatus::ORDERED, PaymentStatusEnum::PARTIALLY_PAID);
		$paidPurchase = $this->createPurchase($store, 'PO-complete-' . uniqid(), 'Paid Supplier', PurchaseStatus::COMPLETED, PaymentStatusEnum::PAID);

		$this->client->request('GET', sprintf('/admin/store/%d/purchase/?purchase_filter%%5Bquick%%5D=unpaid', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.order-quick-filter-chip.is-active');
		self::assertSelectorTextContains('.order-quick-filter-chip.is-active', 'Unpaid');
		self::assertSelectorTextContains('body', $unpaidPurchase->getNumber());
		self::assertSelectorTextContains('body', $partiallyPaidPurchase->getNumber());
		self::assertStringNotContainsString((string) $paidPurchase->getNumber(), (string) $this->client->getResponse()->getContent());
	}

	public function testPurchaseIndexQuickReturnedFilterIncludesReturnedAndPartiallyReturnedPurchases(): void
	{
		$this->client->loginUser($this->createUser('purchase-index-quick-returned-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('purchase-index-quick-returned-store-' . uniqid());
		$returnedPurchase = $this->createPurchase($store, 'PO-returned-' . uniqid(), 'Returned Supplier', PurchaseStatus::RETURNED);
		$partiallyReturnedPurchase = $this->createPurchase($store, 'PO-partial-return-' . uniqid(), 'Partial Returned Supplier', PurchaseStatus::PARTIALLY_RETURNED);
		$canceledPurchase = $this->createPurchase($store, 'PO-canceled-' . uniqid(), 'Canceled Supplier', PurchaseStatus::CANCELED);

		$this->client->request('GET', sprintf('/admin/store/%d/purchase/?purchase_filter%%5Bquick%%5D=returned', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.order-quick-filter-chip.is-active');
		self::assertSelectorTextContains('.order-quick-filter-chip.is-active', 'Returned');
		self::assertSelectorTextContains('body', $returnedPurchase->getNumber());
		self::assertSelectorTextContains('body', $partiallyReturnedPurchase->getNumber());
		self::assertStringNotContainsString((string) $canceledPurchase->getNumber(), (string) $this->client->getResponse()->getContent());
	}

	public function testPurchaseIndexQuickSearchMatchesNumberOrSupplier(): void
	{
		$this->client->loginUser($this->createUser('purchase-index-search-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('purchase-index-search-store-' . uniqid());
		$numberMatch = $this->createPurchase($store, 'PO Search Match ' . uniqid(), 'Number Supplier');
		$supplierMatch = $this->createPurchase($store, 'PO Other ' . uniqid(), 'Acme Materials ' . uniqid());
		$otherPurchase = $this->createPurchase($store, 'PO Hidden ' . uniqid(), 'Hidden Supplier');

		$this->client->request('GET', sprintf('/admin/store/%d/purchase/?purchase_filter%%5Bnumber%%5D=%%20po%%20%%20search%%20match%%20', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', $numberMatch->getNumber());
		self::assertStringNotContainsString((string) $supplierMatch->getNumber(), (string) $this->client->getResponse()->getContent());
		self::assertStringNotContainsString((string) $otherPurchase->getNumber(), (string) $this->client->getResponse()->getContent());

		$this->client->request('GET', sprintf('/admin/store/%d/purchase/?purchase_filter%%5Bnumber%%5D=acme', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', $supplierMatch->getNumber());
		self::assertStringNotContainsString((string) $numberMatch->getNumber(), (string) $this->client->getResponse()->getContent());
		self::assertStringNotContainsString((string) $otherPurchase->getNumber(), (string) $this->client->getResponse()->getContent());
	}

	public function testPurchaseShowPanelUsesCompactSummaryAndReadableSections(): void
	{
		$this->client->loginUser($this->createUser('purchase-show-polish-admin-' . uniqid() . '@example.com'));
		$store = $this->createStore('purchase-show-polish-store-' . uniqid());
		$purchase = $this->createPurchase($store, 'PO-show-polish-' . uniqid(), 'Long Supplier Materials Company');
		$paidPurchase = $this->createPurchase($store, 'PO-show-paid-' . uniqid(), 'Paid Supplier', PurchaseStatus::COMPLETED, PaymentStatusEnum::PAID);
		$multiEntryPurchase = $this->createPurchase($store, 'PO-show-more-items-' . uniqid(), 'Multi Entry Supplier', entryCount: 4);

		$this->client->request('GET', sprintf('/admin/store/%d/purchase/?id=%d', $store->getId(), $purchase->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorNotExists('.purchase-show-card > .card-header');
		self::assertSelectorExists('.purchase-show-actions form[data-action="submit->reload-card#submitQuickAction"]');
		self::assertSelectorExists('.purchase-show-actions a.purchase-show-action');
		self::assertSelectorTextContains('.purchase-show-actions', 'Edit');
		self::assertSelectorTextContains('.purchase-show-actions', 'Order');
		self::assertSelectorTextContains('.purchase-show-actions .dropdown-menu', 'Cancel');
		self::assertSelectorExists('.purchase-show-summary__number + .purchase-show-summary__statuses');
		self::assertSelectorExists('.purchase-show-summary__supplier + .purchase-show-summary__total');
		self::assertSelectorTextContains('.purchase-show-summary', (string) $purchase->getNumber());
		self::assertSelectorTextContains('.purchase-show-summary__number', 'Document date');
		self::assertSelectorTextContains('.purchase-show-summary', 'Long Supplier Materials Company');
		self::assertStringNotContainsString('+380000000001', $this->client->getCrawler()->filter('.purchase-show-summary')->text());
		self::assertSelectorTextContains('.purchase-show-supplier-fields', '+380000000001');
		self::assertSelectorTextContains('.purchase-show-supplier-fields', 'supplier-');
		self::assertStringNotContainsString('Document date', $this->client->getCrawler()->filter('.purchase-show-supplier-fields')->text());
		self::assertSelectorExists('.tab-card .nav-tabs .nav-link[title="Document"][aria-label="Document"]');
		self::assertSelectorExists('.tab-card .nav-tabs .nav-link[title="Payments"][aria-label="Payments"]');
		self::assertSelectorExists('.tab-card .nav-tabs .nav-link[title="History"][aria-label="History"]');
		self::assertSelectorTextContains('.tab-card .nav-tabs .nav-link.active', 'Document');
		self::assertSelectorTextContains('.order-show-payment-total--due', '100.00 UAH');
		self::assertSelectorTextContains('.order-show-payment-total--paid', '0.00 UAH');
		self::assertSelectorNotExists('.purchase-show-payment-totals--paid');
		self::assertSelectorTextContains('.order-show-payment-meta', 'Currency');
		self::assertSelectorTextContains('.order-show-payment-meta', 'UAH');
		self::assertSelectorTextContains('body', 'Delivery cost');
		self::assertSelectorExists('.purchase-show-products-table');
		self::assertSelectorTextContains('.purchase-show-products-table', 'Purchase unit price');
		self::assertSelectorTextContains('.purchase-show-products-table', 'Delivery (allocated)');
		self::assertSelectorTextContains('.purchase-show-products-table tfoot', '100.00 UAH');
		self::assertSelectorTextContains('.purchase-show-products-table__line-total', '100.00 UAH');
		self::assertSelectorTextContains('.purchase-show-product-card .purchase-show-product-total', '100.00 UAH');
		self::assertSelectorTextContains('.purchase-show-product-sku', 'purchase-product-');

		$this->client->request('GET', sprintf('/admin/store/%d/purchase/?id=%d', $store->getId(), $paidPurchase->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorExists('.purchase-show-payment-totals--paid');
		self::assertSelectorTextContains('.order-show-payment-total--due', '0.00 UAH');
		self::assertSelectorTextContains('.order-show-payment-total--paid', '100.00 UAH');

		$this->client->request('GET', sprintf('/admin/store/%d/purchase/?id=%d', $store->getId(), $multiEntryPurchase->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.document-list-card__item-more', '+ 1 more product');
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

	private function createPurchase(
		Store $store,
		string $number,
		string $supplierName,
		PurchaseStatus $status = PurchaseStatus::DRAFT,
		PaymentStatusEnum $paymentStatus = PaymentStatusEnum::UNPAID,
		int $entryCount = 1,
	): Purchase {
		[$warehouse, $product] = $this->createWarehouseAndProduct($store, $number);
		$totalAmount = number_format(100 * $entryCount, 4, '.', '');
		$paidAmountBase = match ($paymentStatus) {
			PaymentStatusEnum::UNPAID => '0.0000',
			PaymentStatusEnum::PARTIALLY_PAID => '25.0000',
			default => '100.0000',
		};
		$purchase = (new Purchase())
			->setStore($store)
			->setNumber($number)
			->setStatus($status)
			->setCurrency($store->getBaseCurrency())
			->setExchangeRateToBase('1.00000000')
			->setSupplierNameSnapshot($supplierName)
			->setSupplierPhoneSnapshot('+380000000001')
			->setSupplierEmailSnapshot('supplier-' . substr(md5($number), 0, 8) . '@example.com')
			->setTotalAmount($totalAmount)
			->setTotalAmountBase($totalAmount)
			->setPaidAmountBase($paidAmountBase)
			->setPaymentStatus($paymentStatus);

		$this->entityManager->persist($purchase);

		for ($index = 1; $index <= $entryCount; ++$index) {
			$entry = (new PurchaseEntry())
				->setPurchase($purchase)
				->setProduct($product)
				->setWarehouse($warehouse)
				->setQuantity('2.0000')
				->setUnitCost('50.0000')
				->setUnitCostBase('50.0000')
				->setTotalCost('100.0000')
				->setTotalCostBase('100.0000')
				->setProductNameSnapshot((string) $product->getName())
				->setProductCodeSnapshot((string) $product->getCode() . '-' . $index)
				->setUnitCodeSnapshot('pc')
				->setUnitNameSnapshot('Piece');

			$purchase->addPurchaseEntry($entry);
			$this->entityManager->persist($entry);
		}

		$this->entityManager->flush();

		return $purchase;
	}

	/**
	 * @return array{Warehouse, Product}
	 */
	private function createWarehouseAndProduct(Store $store, string $seed): array
	{
		$suffix = substr(md5($seed), 0, 8);
		$category = (new Category())
			->setStore($store)
			->setName('Purchase category ' . $suffix)
			->setLevel(1);
		$unit = (new Unit())
			->setStore($store)
			->setCode('pc-' . $suffix)
			->setName('Piece')
			->setPrecision(0);
		$warehouse = (new Warehouse())
			->setStore($store)
			->setName('Purchase warehouse ' . $suffix);
		$product = (new Product())
			->setStore($store)
			->setCategory($category)
			->setUnit($unit)
			->setName('Purchase product ' . $suffix)
			->setCode('purchase-product-' . $suffix)
			->setCanBeSold(true)
			->setCanBePurchased(true)
			->setCanBeManufactured(false)
			->setProductKind(ProductKindEnum::FINISHED_PRODUCT);

		$this->entityManager->persist($category);
		$this->entityManager->persist($unit);
		$this->entityManager->persist($warehouse);
		$this->entityManager->persist($product);
		$this->entityManager->flush();

		return [$warehouse, $product];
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
