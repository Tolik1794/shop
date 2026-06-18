<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Enum\StorefrontIntegrationStatus;
use App\Service\Storefront\StorefrontToken;
use App\Service\Storefront\StorefrontTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class StorefrontApiAuthTest extends WebTestCase
{
	private const PING = '/api/storefront/v1/ping';

	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

		if (!$this->entityManager->getConnection()->createSchemaManager()->tablesExist(['storefront_integration'])) {
			self::markTestSkipped('The test database has not applied the storefront integration migration yet.');
		}
	}

	public function testMissingTokenReturnsUnauthorizedProblem(): void
	{
		$this->client->request('GET', self::PING);

		self::assertResponseStatusCodeSame(401);
		$problem = $this->assertProblemResponse();
		self::assertSame('invalid_token', $problem['code']);
		self::assertSame(401, $problem['status']);
		self::assertNotEmpty($problem['requestId']);
		self::assertNotEmpty($this->client->getResponse()->headers->get('X-Request-Id'));
	}

	public function testInvalidTokenReturnsUnauthorized(): void
	{
		$this->request('Bearer sfi_deadbeefdeadbeefdeadbeefdeadbeef_' . str_repeat('a', 43));

		self::assertResponseStatusCodeSame(401);
		self::assertSame('invalid_token', $this->assertProblemResponse()['code']);
	}

	public function testValidActiveTokenReturnsPingAndEchoesRequestId(): void
	{
		$token = (new StorefrontTokenService())->generate();
		$this->persistIntegration($token, StorefrontIntegrationStatus::ACTIVE);

		$this->request('Bearer ' . $token->plaintext, ['HTTP_X_REQUEST_ID' => 'client-correlation-1']);

		self::assertResponseIsSuccessful();
		$payload = json_decode((string) $this->client->getResponse()->getContent(), true);
		self::assertSame('ok', $payload['status']);
		self::assertSame($token->publicId, $payload['integration']);
		self::assertSame('client-correlation-1', $payload['requestId']);
		self::assertSame('client-correlation-1', $this->client->getResponse()->headers->get('X-Request-Id'));
	}

	public function testRequestIdIsGeneratedWhenAbsent(): void
	{
		$token = (new StorefrontTokenService())->generate();
		$this->persistIntegration($token, StorefrontIntegrationStatus::ACTIVE);

		$this->request('Bearer ' . $token->plaintext);

		self::assertResponseIsSuccessful();
		$generated = $this->client->getResponse()->headers->get('X-Request-Id');
		self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string) $generated);
	}

	public function testInactiveIntegrationReturnsForbidden(): void
	{
		$token = (new StorefrontTokenService())->generate();
		$this->persistIntegration($token, StorefrontIntegrationStatus::INACTIVE);

		$this->request('Bearer ' . $token->plaintext);

		self::assertResponseStatusCodeSame(403);
		self::assertSame('integration_inactive', $this->assertProblemResponse()['code']);
	}

	public function testRevokedIntegrationReturnsUnauthorized(): void
	{
		$token = (new StorefrontTokenService())->generate();
		$this->persistIntegration($token, StorefrontIntegrationStatus::REVOKED);

		$this->request('Bearer ' . $token->plaintext);

		self::assertResponseStatusCodeSame(401);
	}

	public function testSuccessfulAuthRecordsLastUsedAt(): void
	{
		$token = (new StorefrontTokenService())->generate();
		$id = $this->persistIntegration($token, StorefrontIntegrationStatus::ACTIVE);

		$this->request('Bearer ' . $token->plaintext);
		self::assertResponseIsSuccessful();

		$entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$entityManager->clear();
		$integration = $entityManager->find(StorefrontIntegration::class, $id);
		self::assertNotNull($integration?->getLastUsedAt());
	}

	/**
	 * @param array<string, string> $server
	 */
	private function request(string $authorization, array $server = []): void
	{
		$this->client->request('GET', self::PING, [], [], array_merge(['HTTP_AUTHORIZATION' => $authorization], $server));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function assertProblemResponse(): array
	{
		$response = $this->client->getResponse();
		self::assertStringContainsString('application/problem+json', (string) $response->headers->get('Content-Type'));

		return json_decode((string) $response->getContent(), true);
	}

	private function persistIntegration(StorefrontToken $token, StorefrontIntegrationStatus $status): int
	{
		$integration = (new StorefrontIntegration())
			->setPublicId($token->publicId)
			->setName('storefront-' . uniqid())
			->setTokenHash($token->hash)
			->setWebhookSecret('encrypted')
			->setStatus($status)
			->setStore($this->persistStore());

		$this->entityManager->persist($integration);
		$this->entityManager->flush();

		return (int) $integration->getId();
	}

	private function persistStore(): Store
	{
		$slug = 'storefront-store-' . uniqid();
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($this->persistCurrency());

		$this->entityManager->persist($store);

		return $store;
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
