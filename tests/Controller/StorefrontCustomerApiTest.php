<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\Customer;
use App\Entity\LegalEntity;
use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Enum\LegalEntityTypeEnum;
use App\Enum\TaxSystemEnum;
use App\Service\Storefront\StorefrontTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class StorefrontCustomerApiTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
	}

	public function testExactPhoneLookupReturnsAutofillFieldsWithoutInternalId(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$this->entityManager->persist((new Customer())
			->setStore($store)
			->setName('Jane')
			->setLastName('Doe')
			->setPhone('050 123-45-67')
			->setEmail('jane@example.com'));
		$this->entityManager->flush();

		$payload = $this->post($token, ['phone' => '+380501234567']);

		self::assertResponseIsSuccessful();
		self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
		self::assertTrue($payload['found']);
		self::assertSame([
			'firstName' => 'Jane',
			'lastName' => 'Doe',
			'email' => 'jane@example.com',
		], $payload['customer']);
		self::assertArrayNotHasKey('id', $payload['customer']);
	}

	public function testLookupIsStoreScopedAndReturnsNeutralMiss(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		[, $otherToken] = $this->createStoreWithToken();
		$this->entityManager->persist((new Customer())
			->setStore($store)
			->setName('Jane')
			->setLastName('Doe')
			->setPhone('+380501234567'));
		$this->entityManager->flush();

		self::assertTrue($this->post($token, ['phone' => '+380501234567'])['found']);
		self::assertSame(['found' => false], $this->post($otherToken, ['phone' => '+380501234567']));
	}

	public function testInvalidPhoneReturnsValidationProblem(): void
	{
		[, $token] = $this->createStoreWithToken();

		$payload = $this->post($token, ['phone' => '050123']);

		self::assertResponseStatusCodeSame(422);
		self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
		self::assertSame('phone', $payload['violations'][0]['path']);
	}

	public function testResolveReturnsPublicIdForExistingCustomer(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		$customer = (new Customer())
			->setStore($store)
			->setName('Jane')
			->setLastName('Doe')
			->setPhone('050 123-45-67')
			->setEmail('jane@example.com');
		$this->entityManager->persist($customer);
		$this->entityManager->flush();

		$payload = $this->post($token, ['phone' => '+380501234567'], '/api/storefront/v1/customers/resolve');

		self::assertResponseIsSuccessful();
		self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
		self::assertTrue($payload['found']);
		self::assertSame([
			'publicId' => $customer->getPublicId(),
			'firstName' => 'Jane',
			'lastName' => 'Doe',
			'email' => 'jane@example.com',
		], $payload['customer']);
		self::assertNotEmpty($customer->getPublicId());
	}

	public function testResolveReturnsNeutralMissAndCreatesNothing(): void
	{
		[, $token] = $this->createStoreWithToken();

		$before = $this->entityManager->getRepository(Customer::class)->count([]);
		$payload = $this->post($token, ['phone' => '+380501234567'], '/api/storefront/v1/customers/resolve');
		$after = $this->entityManager->getRepository(Customer::class)->count([]);

		self::assertResponseIsSuccessful();
		self::assertSame(['found' => false], $payload);
		self::assertSame($before, $after);
	}

	public function testResolveIsStoreScoped(): void
	{
		[$store, $token] = $this->createStoreWithToken();
		[, $otherToken] = $this->createStoreWithToken();
		$this->entityManager->persist((new Customer())
			->setStore($store)
			->setName('Jane')
			->setPhone('+380501234567'));
		$this->entityManager->flush();

		self::assertTrue($this->post($token, ['phone' => '+380501234567'], '/api/storefront/v1/customers/resolve')['found']);
		self::assertSame(['found' => false], $this->post($otherToken, ['phone' => '+380501234567'], '/api/storefront/v1/customers/resolve'));
	}

	/**
	 * @param array<string, mixed> $payload
	 *
	 * @return array<string, mixed>
	 */
	private function post(string $token, array $payload, string $uri = '/api/storefront/v1/customers/lookup'): array
	{
		$this->client->request('POST', $uri, [], [], [
			'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
			'CONTENT_TYPE' => 'application/json',
		], json_encode($payload, JSON_THROW_ON_ERROR));

		return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
	}

	/**
	 * @return array{0: Store, 1: string}
	 */
	private function createStoreWithToken(): array
	{
		$store = $this->persistStore();
		$token = (new StorefrontTokenService())->generate();
		$this->entityManager->persist((new StorefrontIntegration())
			->setPublicId($token->publicId)
			->setName('customer-' . uniqid())
			->setTokenHash($token->hash)
			->setWebhookSecret('encrypted')
			->setStore($store));
		$this->entityManager->flush();

		return [$store, $token->plaintext];
	}

	private function persistStore(): Store
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find('UAH')
			?? (new Currency())->setCode('UAH')->setName('Hryvnia')->setSymbol('₴')->setDecimalPlaces(2);
		$legalEntity = (new LegalEntity())
			->setName('Customer LE ' . uniqid())
			->setType(LegalEntityTypeEnum::FOP)
			->setTaxNumber(substr(str_replace('.', '', uniqid('', true)), 0, 12))
			->setTaxSystem(TaxSystemEnum::SIMPLIFIED);
		$store = (new Store())
			->setName('Customer Store ' . uniqid())
			->setSlug('customer-' . uniqid())
			->setPhone('+380000000000')
			->setEmail('customer-store-' . uniqid() . '@example.com')
			->setBaseCurrency($currency)
			->setLegalEntity($legalEntity);
		$this->entityManager->persist($currency);
		$this->entityManager->persist($legalEntity);
		$this->entityManager->persist($store);

		return $store;
	}
}
