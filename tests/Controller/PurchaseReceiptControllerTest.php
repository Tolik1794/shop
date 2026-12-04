<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\InventoryDocument;
use App\Entity\InventoryReason;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\Purchase;
use App\Entity\PurchaseEntry;
use App\Entity\PurchaseStatus;
use App\Entity\Store;
use App\Entity\Unit;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use App\Entity\Warehouse;
use App\Entity\WarehouseStockBatch;
use App\Enum\CostingMethodEnum;
use App\Enum\InventoryDirection;
use App\Enum\InventoryDocumentStatus;
use App\Enum\InventoryDocumentType;
use App\Enum\InventoryReasonType;
use App\Enum\ProductKindEnum;
use App\Service\Inventory\PurchaseReceiptUseCase;
use App\Service\Inventory\WriteOffAdjustmentUseCase;
use App\Service\InventoryPostingService;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class PurchaseReceiptControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testReceiveActionCreatesDraftPurchaseReceiptAndRedirectsToInventoryDocument(): void
	{
		$this->client->loginUser($this->createUser('purchase-receipt-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('purchase-receipt-' . uniqid());
		$purchase = $this->createPurchase($store, $warehouse, $product, PurchaseStatus::ORDERED, '3.0000', '0.0000');

		$crawler = $this->client->request('GET', sprintf(
			'/admin/store/%d/purchase/%d/show',
			$store->getId(),
			$purchase->getId(),
		));
		self::assertResponseIsSuccessful();
		self::assertGreaterThan(0, $crawler->selectButton('Receive')->count());

		$this->client->submit($crawler->selectButton('Receive')->form());

		$document = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'purchase' => $purchase,
			'type' => InventoryDocumentType::PURCHASE_RECEIPT,
		]);

		self::assertInstanceOf(InventoryDocument::class, $document);
		self::assertResponseRedirects(sprintf('/admin/store/%d/inventory-document/?id=%d', $store->getId(), $document->getId()));
		self::assertSame(InventoryDocumentStatus::DRAFT, $document->getStatus());
		self::assertSame($store->getId(), $document->getStore()?->getId());
		self::assertSame($purchase->getId(), $document->getPurchase()?->getId());
		self::assertSame($store->getBaseCurrency()?->getCode(), $document->getCurrency()?->getCode());
		self::assertSame('1.00000000', $document->getExchangeRateToBase());
		self::assertCount(1, $document->getLines());

		$line = $document->getLines()->first();

		self::assertSame(InventoryDirection::IN, $line->getDirection());
		self::assertSame('3.0000', $line->getQuantity());
		self::assertSame('4.0000', $line->getUnitPrice());
		self::assertSame('4.0000', $line->getUnitPriceBase());
		self::assertSame($purchase->getPurchaseEntries()->first()->getId(), $line->getPurchaseEntry()?->getId());

		$this->client->request('GET', sprintf(
			'/admin/store/%d/purchase/%d/show',
			$store->getId(),
			$purchase->getId(),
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
		self::assertSelectorTextContains('body', 'Purchase ' . $purchase->getNumber());
		$this->client->submit($this->client->getCrawler()->selectButton('Post')->form());
		self::assertResponseRedirects(sprintf('/admin/store/%d/inventory-document/?id=%d', $store->getId(), $document->getId()));

		$this->entityManager->clear();
		$receivedPurchase = $this->entityManager->getRepository(Purchase::class)->find($purchase->getId());

		self::assertInstanceOf(Purchase::class, $receivedPurchase);
		self::assertSame(PurchaseStatus::RECEIVED, $receivedPurchase->getStatus());
		self::assertSame('3.0000', $receivedPurchase->getPurchaseEntries()->first()->getReceivedQuantity());

		$crawler = $this->client->request('GET', sprintf(
			'/admin/store/%d/purchase/%d/show',
			$store->getId(),
			$purchase->getId(),
		));
		self::assertResponseIsSuccessful();
		self::assertGreaterThan(0, $crawler->selectButton('Complete')->count());

		$this->client->submit($crawler->selectButton('Complete')->form());
		self::assertResponseRedirects(sprintf('/admin/store/%d/purchase/?id=%d&page=1', $store->getId(), $purchase->getId()));

		$this->entityManager->clear();
		$receivedPurchase = $this->entityManager->getRepository(Purchase::class)->find($purchase->getId());

		self::assertInstanceOf(Purchase::class, $receivedPurchase);
		self::assertSame(PurchaseStatus::RECEIVED, $receivedPurchase->getStatus());
	}

	#[TestWith([false], 'selected batch covers the return')]
	#[TestWith([true], 'selected batch partly consumed, other purchase still available')]
	public function testSupplierReturnPostsOnlyAgainstSelectedPurchaseEntry(bool $partlyConsumed): void
	{
		$this->client->loginUser($this->createUser('supplier-return-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('supplier-return-' . uniqid());
		$store->setCostingMethod(CostingMethodEnum::FIFO);
		$receipts = static::getContainer()->get(PurchaseReceiptUseCase::class);
		$posting = static::getContainer()->get(InventoryPostingService::class);
		$selected = $this->createPurchase($store, $warehouse, $product, PurchaseStatus::ORDERED, '2', '0');
		$entry = $selected->getPurchaseEntries()->first();
		$entry->setUnitCost('6000')->setUnitCostBase('6000')->setTotalCost('12000')->setTotalCostBase('12000');
		$selected->setTotalAmount('12000')->setTotalAmountBase('12000');
		$this->entityManager->flush();
		$posting->post($receipts->createDraft($selected));

		if ($partlyConsumed) {
			$reason = (new InventoryReason())->setStore($store)->setName('Damaged')->setType(InventoryReasonType::DAMAGE);
			$this->entityManager->persist($reason);
			$writeOff = static::getContainer()->get(WriteOffAdjustmentUseCase::class);
			$posting->post($writeOff->createWriteOffDraft($store, $product, $warehouse, '1', $reason));
		}

		$older = $this->createPurchase($store, $warehouse, $product, PurchaseStatus::ORDERED, '2', '0');
		$older->setDocumentDate(new DateTimeImmutable('yesterday'));
		$olderEntry = $older->getPurchaseEntries()->first();
		$olderEntry->setUnitCost('0')->setUnitCostBase('0')->setTotalCost('0')->setTotalCostBase('0');
		$older->setTotalAmount('0')->setTotalAmountBase('0');
		$this->entityManager->flush();
		$posting->post($receipts->createDraft($older));

		$baseUrl = sprintf('/admin/store/%d/inventory-document/', $store->getId());
		$crawler = $this->client->request('GET', $baseUrl . 'supplier-return/new');
		$form = $crawler->selectButton('Create supplier return draft')->form();
		$form['inventory_supplier_return_operation[purchaseEntry]'] = (string) $entry->getId();
		$form['inventory_supplier_return_operation[quantity]'] = '2';
		$this->client->submit($form);

		$document = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'purchase' => $selected, 'type' => InventoryDocumentType::SUPPLIER_RETURN,
		]);
		self::assertInstanceOf(InventoryDocument::class, $document);
		self::assertResponseRedirects($baseUrl . '?id=' . $document->getId());
		$crawler = $this->client->request('GET', $baseUrl . $document->getId() . '/show');
		$this->client->submit($crawler->selectButton('Post')->form());
		self::assertResponseRedirects($baseUrl . '?id=' . $document->getId());

		$this->entityManager->clear();
		$document = $this->entityManager->find(InventoryDocument::class, $document->getId());
		$line = $document->getLines()->first();
		$batches = $this->entityManager->getRepository(WarehouseStockBatch::class);
		$selectedBatch = $batches->findOneBy(['purchaseEntry' => $entry]);
		$olderBatch = $batches->findOneBy(['purchaseEntry' => $olderEntry]);
		self::assertSame('2.0000', $olderBatch->getRemainingQuantity());
		if ($partlyConsumed) {
			self::assertSame(InventoryDocumentStatus::DRAFT, $document->getStatus());
			self::assertCount(0, $line->getStockMovements());
			self::assertSame('0.0000', $line->getPurchaseEntry()->getReturnedQuantity());
			self::assertSame('1.0000', $selectedBatch->getRemainingQuantity());
			self::assertSame('3.0000', $selectedBatch->getWarehouseStock()->getQuantityOnHand());
			$this->client->followRedirect();
			self::assertSelectorTextContains('body', 'Not enough available stock from the selected purchase line.');

			return;
		}

		self::assertSame(InventoryDocumentStatus::POSTED, $document->getStatus());
		self::assertSame('2.0000', $line->getPurchaseEntry()->getReturnedQuantity());
		self::assertSame('0.0000', $selectedBatch->getRemainingQuantity());
		self::assertSame('2.0000', $selectedBatch->getWarehouseStock()->getQuantityOnHand());
		self::assertCount(1, $line->getStockMovements());
		$movement = $line->getStockMovements()->first();
		self::assertSame($selectedBatch, $movement->getWarehouseStockBatch());
		self::assertSame('-2.0000', $movement->getQuantityChange());
		self::assertSame('6000.0000', $movement->getUnitCost());
		self::assertSame(12000.0, -(float) $movement->getQuantityChange() * (float) $movement->getUnitCost());
		self::assertSame('2.0000', $movement->getBalanceAfter());
	}

	public function testReceiveActionRejectsInvalidCsrfToken(): void
	{
		$this->client->loginUser($this->createUser('purchase-receipt-csrf-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('purchase-receipt-csrf-' . uniqid());
		$purchase = $this->createPurchase($store, $warehouse, $product, PurchaseStatus::ORDERED, '1.0000', '0.0000');

		$this->client->request('POST', sprintf(
			'/admin/store/%d/purchase/%d/receive',
			$store->getId(),
			$purchase->getId(),
		), [
			'_token' => 'invalid',
		]);

		self::assertResponseRedirects(sprintf('/admin/store/%d/purchase/?id=%d&page=1', $store->getId(), $purchase->getId()));
		self::assertNull($this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'purchase' => $purchase,
			'type' => InventoryDocumentType::PURCHASE_RECEIPT,
		]));
	}

	public function testPostedSupplierReturnsReducePurchaseDebtWithoutCreatingPayments(): void
	{
		$this->client->loginUser($this->createUser('supplier-return-admin-' . uniqid() . '@example.com'));
		[$store, $warehouse, $product] = $this->createStoreWarehouseAndProduct('supplier-return-' . uniqid());
		$purchase = $this->createPurchase($store, $warehouse, $product, PurchaseStatus::ORDERED, '3.0000', '0.0000');
		$entry = $purchase->getPurchaseEntries()->first();
		$purchase->setTotalAmount('12000.0000')->setTotalAmountBase('12000.0000');
		$entry->setUnitCost('4000.0000')->setUnitCostBase('4000.0000')->setTotalCost('12000.0000')->setTotalCostBase('12000.0000');
		$this->entityManager->flush();

		$storePath = sprintf('/admin/store/%d', $store->getId());
		$purchasePath = sprintf('%s/purchase/%d/show', $storePath, $purchase->getId());
		$paymentsPath = sprintf('%s/payment/purchase/%d/document', $storePath, $purchase->getId());
		$newPaymentPath = sprintf('%s/payment/new?purchase_id=%d', $storePath, $purchase->getId());
		$paymentSearchPath = '/api' . $storePath . '/payment/purchase-search?q=' . rawurlencode($purchase->getNumber());
		$amountSelector = 'input[name="payment[amount]"]';

		$this->client->request('GET', $purchasePath);
		$this->client->submit($this->client->getCrawler()->selectButton('Receive')->form());
		self::assertResponseRedirects();
		$receipt = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'purchase' => $purchase,
			'type' => InventoryDocumentType::PURCHASE_RECEIPT,
		]);
		self::assertInstanceOf(InventoryDocument::class, $receipt);
		$this->postInventoryDocument($storePath, $receipt);

		$draft = $this->createSupplierReturn($storePath, $purchase, $entry, '1');
		$this->client->request('GET', $purchasePath);
		self::assertResponseIsSuccessful();
		self::assertSelectorTextSame('.order-show-payment-total--due strong', '12 000.00 UAH');

		$this->postInventoryDocument($storePath, $draft);
		$this->client->request('GET', $purchasePath);
		self::assertResponseIsSuccessful();
		self::assertSelectorTextSame('.order-show-payment-total--due strong', '8 000.00 UAH');
		$crawler = $this->client->request('GET', $paymentsPath);
		self::assertResponseIsSuccessful();
		self::assertSame(8000.0, (float) $crawler->filter($amountSelector)->attr('value'));
		$this->assertPurchaseSearchPaymentAmount($paymentSearchPath, '8000.0000');

		$this->postInventoryDocument($storePath, $this->createSupplierReturn($storePath, $purchase, $entry, '2'));
		$this->client->request('GET', $purchasePath);
		self::assertResponseIsSuccessful();
		self::assertSelectorTextSame('.order-show-payment-total--due strong', '0.00 UAH');
		self::assertSelectorTextContains('body', '12 000.00 UAH');

		$this->client->request('GET', $paymentsPath);
		self::assertResponseIsSuccessful();
		self::assertSelectorNotExists($amountSelector);
		self::assertSelectorTextContains('body', 'No payments.');
		self::assertCount(0, $this->client->getCrawler()->selectLink('Full form'));
		$this->assertPurchaseSearchPaymentAmount($paymentSearchPath, '0.0000');

		$crawler = $this->client->request('GET', $newPaymentPath);
		self::assertResponseIsSuccessful();
		self::assertSame(0.0, (float) $crawler->filter($amountSelector)->attr('value'));
		$this->client->submit($crawler->selectButton('Save')->form(), ['payment[amount]' => '12000']);
		self::assertResponseStatusCodeSame(422);
		self::assertSelectorTextContains('body', 'Payment amount cannot exceed remaining purchase amount after returns.');
		self::assertSame(0, $this->entityManager->getRepository(Payment::class)->count(['purchase' => $purchase]));
	}

	private function assertPurchaseSearchPaymentAmount(string $path, string $amount): void
	{
		$this->client->request('GET', $path);
		self::assertResponseIsSuccessful();
		$data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
		self::assertCount(1, $data['results']);
		self::assertSame($amount, $data['results'][0]['paymentDefaults']['amount']);
	}

	private function createSupplierReturn(string $storePath, Purchase $purchase, PurchaseEntry $entry, string $quantity): InventoryDocument
	{
		$crawler = $this->client->request('GET', $storePath . '/inventory-document/supplier-return/new');
		self::assertResponseIsSuccessful();
		$number = 'SRN-' . uniqid();
		$this->client->submit($crawler->selectButton('Create supplier return draft')->form(), [
			'inventory_supplier_return_operation[purchaseEntry]' => (string) $entry->getId(),
			'inventory_supplier_return_operation[quantity]' => $quantity,
			'inventory_supplier_return_operation[number]' => $number,
		]);
		self::assertResponseRedirects();
		$document = $this->entityManager->getRepository(InventoryDocument::class)->findOneBy([
			'purchase' => $purchase,
			'number' => $number,
		]);
		self::assertInstanceOf(InventoryDocument::class, $document);

		return $document;
	}

	private function postInventoryDocument(string $storePath, InventoryDocument $document): void
	{
		$crawler = $this->client->request('GET', sprintf('%s/inventory-document/%d/show', $storePath, $document->getId()));
		self::assertResponseIsSuccessful();
		$this->client->submit($crawler->selectButton('Post')->form());
		self::assertResponseRedirects();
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

	private function createPurchase(
		Store $store,
		Warehouse $warehouse,
		Product $product,
		PurchaseStatus $status,
		string $quantity,
		string $receivedQuantity,
	): Purchase {
		$purchase = (new Purchase())
			->setStore($store)
			->setNumber('PO-' . substr(uniqid(), -8))
			->setStatus($status)
			->setCurrency($store->getBaseCurrency())
			->setExchangeRateToBase('1.00000000')
			->setSupplierNameSnapshot('Supplier')
			->setTotalAmount('20.0000')
			->setTotalAmountBase('20.0000');
		$entry = (new PurchaseEntry())
			->setPurchase($purchase)
			->setProduct($product)
			->setWarehouse($warehouse)
			->setQuantity($quantity)
			->setReceivedQuantity($receivedQuantity)
			->setUnitCost('4.0000')
			->setUnitCostBase('4.0000')
			->setTotalCost('20.0000')
			->setTotalCostBase('20.0000')
			->setProductNameSnapshot((string) $product->getName())
			->setProductCodeSnapshot((string) $product->getCode())
			->setUnitCodeSnapshot('pc')
			->setUnitNameSnapshot('Piece');

		$purchase->addPurchaseEntry($entry);
		$this->entityManager->persist($purchase);
		$this->entityManager->persist($entry);
		$this->entityManager->flush();

		return $purchase;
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
