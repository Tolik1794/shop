<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\Customer;
use App\Entity\Store;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class CustomerControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private int $storeId;
	private int $otherStoreId;
	private int $customerId;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$currency = $entityManager->find(Currency::class, 'UAH') ?? (new Currency())
			->setCode('UAH')->setName('Ukrainian hryvnia')->setSymbol('UAH')->setDecimalPlaces(2);
		$store = $this->createStore($currency);
		$otherStore = $this->createStore($currency);
		$customer = (new Customer())->setStore($store)->setName('Existing')->setLastName('Customer')->setPhone('0671234567');
		$otherCustomer = (new Customer())->setStore($otherStore)->setName('Outside scope')->setLastName('Customer')->setPhone('+380501234567');

		$user = (new User())
			->setEmail(uniqid('customer-test-') . '@example.com')
			->setNickname(uniqid('customer-test-'))
			->setFirstName('Store')
			->setLastName('Manager')
			->setDateOfBirth(new DateTime('1990-01-01'))
			->setPassword('password')
			->setRoles([RoleEnum::ROLE_STORE_MANAGER->name])
			->addManagerStore($store);

		foreach ([$currency, $store, $otherStore, $customer, $otherCustomer, $user] as $entity) {
			$entityManager->persist($entity);
		}
		$entityManager->flush();
		$this->storeId = $store->getId();
		$this->otherStoreId = $otherStore->getId();
		$this->customerId = $customer->getId();
		$this->client->loginUser($user);
	}

	public function testDuplicatePhoneKeepsSubmittedFieldsInBothFormats(): void
	{
		foreach (['067 123 45 67', '+380671234567'] as $phone) {
			$this->submitNewCustomer($phone);

			self::assertResponseStatusCodeSame(422);
			$crawler = $this->client->getCrawler();
			self::assertStringContainsString(
				'Локальний і міжнародний формати вважаються одним номером.',
				$crawler->filter('#customer_phone')->ancestors()->filter('.mb-3')->first()->text(),
			);
			self::assertInputValueSame('customer[name]', 'Submitted');
			self::assertInputValueSame('customer[lastName]', 'Customer');
			self::assertInputValueSame('customer[phone]', $phone);
			self::assertInputValueSame('customer[email]', 'submitted@example.com');
			self::assertSelectorTextSame('#customer_comment', 'Keep this comment');
			self::assertCount(1, $this->customerRows());
		}
	}

	public function testUniquePhoneCanBeSavedAndKeptWhenEditing(): void
	{
		$this->submitNewCustomer('0931234567');

		self::assertResponseRedirects();
		self::assertSame(['+380671234567', '+380931234567'], array_column($this->customerRows(), 'phone'));

		$crawler = $this->client->request('GET', sprintf('/uk/admin/store/%d/customer/%d/edit', $this->storeId, $this->customerId));
		$this->client->submit($crawler->filter('form[name="customer"] button[type="submit"]')->first()->form([
			'customer[phone]' => '0671234567',
			'customer[comment]' => 'Edited',
		]));

		self::assertResponseRedirects();
		self::assertSame('Edited', $this->customerRows()[0]['comment']);
	}

	public function testPhoneInInaccessibleStoreDoesNotAffectCreation(): void
	{
		$this->client->request('GET', sprintf('/uk/admin/store/%d/customer/new', $this->otherStoreId));
		self::assertResponseStatusCodeSame(403);

		$this->submitNewCustomer('0501234567');

		self::assertResponseRedirects();
		self::assertSame(['+380671234567', '+380501234567'], array_column($this->customerRows(), 'phone'));
	}

	public function testEditingCannotReplacePhoneWithDuplicate(): void
	{
		$this->submitNewCustomer('0931234567');
		self::assertResponseRedirects();
		$newCustomerId = $this->customerRows()[1]['id'];

		$crawler = $this->client->request('GET', sprintf('/uk/admin/store/%d/customer/%d/edit', $this->storeId, $newCustomerId));
		$this->client->submit($crawler->filter('form[name="customer"] button[type="submit"]')->first()->form([
			'customer[phone]' => '0671234567',
			'customer[comment]' => 'Preserve this edit',
		]));

		self::assertResponseStatusCodeSame(422);
		self::assertInputValueSame('customer[phone]', '0671234567');
		self::assertSelectorTextSame('#customer_comment', 'Preserve this edit');
		self::assertSame(['+380671234567', '+380931234567'], array_column($this->customerRows(), 'phone'));
		self::assertSame('Keep this comment', $this->customerRows()[1]['comment']);
	}

	private function submitNewCustomer(string $phone): void
	{
		$crawler = $this->client->request('GET', sprintf('/uk/admin/store/%d/customer/new', $this->storeId));
		self::assertResponseIsSuccessful();
		$this->client->submit($crawler->filter('form[name="customer"] button[type="submit"]')->first()->form([
			'customer[name]' => 'Submitted',
			'customer[lastName]' => 'Customer',
			'customer[phone]' => $phone,
			'customer[email]' => 'submitted@example.com',
			'customer[comment]' => 'Keep this comment',
		]));
	}

	private function createStore(Currency $currency): Store
	{
		$slug = uniqid('customer-test-');

		return (new Store())->setName($slug)->setSlug($slug)
			->setPhone('+380000000000')->setEmail($slug . '@example.com')->setBaseCurrency($currency);
	}

	private function customerRows(): array
	{
		return static::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchAllAssociative(
			'SELECT id, phone, comment FROM customer WHERE store_id = ? ORDER BY id',
			[$this->storeId],
		);
	}
}
