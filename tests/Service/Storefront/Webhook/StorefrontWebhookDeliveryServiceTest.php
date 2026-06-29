<?php

namespace App\Tests\Service\Storefront\Webhook;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Entity\Unit;
use App\Repository\StorefrontIntegrationRepository;
use App\Repository\StorefrontOutboxEventRepository;
use App\Service\Catalog\PublicIdGenerator;
use App\Service\ExternalApi\ExternalApiRequestRecorder;
use App\Service\Observability\SentryBreadcrumbRecorder;
use App\Service\Storefront\Catalog\CursorCodec;
use App\Service\Storefront\StorefrontSecretCipher;
use App\Service\Storefront\StorefrontTokenService;
use App\Service\Storefront\Webhook\StorefrontWebhookDeliveryService;
use App\Service\Storefront\Webhook\StorefrontWebhookSigner;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class StorefrontWebhookDeliveryServiceTest extends KernelTestCase
{
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		self::bootKernel();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

		if (!$this->entityManager->getConnection()->createSchemaManager()->tablesExist(['storefront_outbox_event'])) {
			self::markTestSkipped('The test database has not applied the storefront outbox migration yet.');
		}
	}

	public function testSuccessfulDeliveryAdvancesCursorAndSignsRequest(): void
	{
		$integration = $this->createIntegrationWithPendingEvent($store);
		$maxSeq = (int) static::getContainer()->get(StorefrontOutboxEventRepository::class)->maxSequenceForStore($store);

		$captured = [];
		$client = new MockHttpClient(function (string $method, string $url, array $options) use (&$captured): MockResponse {
			$captured = $options['headers'] ?? [];

			return new MockResponse('ok', ['http_code' => 200]);
		});

		$result = $this->service($client)->deliver($integration);

		self::assertSame(StorefrontWebhookDeliveryService::RESULT_DELIVERED, $result);
		self::assertTrue($this->hasSignatureHeader($captured));

		$this->entityManager->clear();
		$reloaded = $this->entityManager->find(StorefrontIntegration::class, $integration->getId());
		self::assertSame($maxSeq, $reloaded->getWebhookDeliveredSeq());
	}

	public function testFailedDeliveryRecordsBackoff(): void
	{
		$integration = $this->createIntegrationWithPendingEvent($store);

		$client = new MockHttpClient(static fn (): MockResponse => new MockResponse('boom', ['http_code' => 500]));
		$result = $this->service($client)->deliver($integration);

		self::assertSame(StorefrontWebhookDeliveryService::RESULT_FAILED, $result);

		$this->entityManager->clear();
		$reloaded = $this->entityManager->find(StorefrontIntegration::class, $integration->getId());
		self::assertSame(1, $reloaded->getWebhookFailedAttempts());
		self::assertNotNull($reloaded->getWebhookNextAttemptAt());
	}

	private function service(MockHttpClient $client): StorefrontWebhookDeliveryService
	{
		$container = static::getContainer();

		return new StorefrontWebhookDeliveryService(
			$client,
			$container->get(StorefrontOutboxEventRepository::class),
			$container->get(StorefrontIntegrationRepository::class),
			$container->get(StorefrontSecretCipher::class),
			new StorefrontWebhookSigner(),
			$container->get(CursorCodec::class),
			new PublicIdGenerator(),
			$container->get(ExternalApiRequestRecorder::class),
			new NullLogger(),
			$container->get(SentryBreadcrumbRecorder::class),
		);
	}

	/**
	 * @param array<int, string>|array<string, string> $headers
	 */
	private function hasSignatureHeader(array $headers): bool
	{
		foreach ($headers as $key => $value) {
			$line = is_int($key) ? (string) $value : $key . ': ' . $value;
			if (stripos($line, 'x-storefront-signature') !== false && str_contains($line, 'sha256=')) {
				return true;
			}
		}

		return false;
	}

	private function createIntegrationWithPendingEvent(?Store &$store): StorefrontIntegration
	{
		$store = $this->persistStore();
		$cipher = static::getContainer()->get(StorefrontSecretCipher::class);
		$token = (new StorefrontTokenService())->generate();

		$integration = (new StorefrontIntegration())
			->setPublicId($token->publicId)
			->setName('webhook-' . uniqid())
			->setTokenHash($token->hash)
			->setWebhookSecret($cipher->encrypt('shhh'))
			->setWebhookUrl('https://example.test/webhook')
			->setStore($store);
		$this->entityManager->persist($integration);

		// A published product produces an outbox event so there is something to deliver.
		$category = (new Category())->setStore($store)->setName('Cat ' . uniqid())->setLevel(1);
		$this->entityManager->persist($category);
		$unit = (new Unit())->setStore($store)->setCode('pcs-' . uniqid())->setName('pcs')->setPrecision(0);
		$this->entityManager->persist($unit);
		$product = (new Product())
			->setStore($store)->setCategory($category)->setUnit($unit)
			->setName('Product ' . uniqid())->setCode('P-' . uniqid())
			->setCanBeSold(true)->setCanBePurchased(false)->setCanBeManufactured(false);
		$this->entityManager->persist($product);

		$this->entityManager->flush();

		return $integration;
	}

	private function persistStore(): Store
	{
		$slug = 'webhook-store-' . uniqid();
		$store = (new Store())
			->setName($slug)->setSlug($slug)->setPhone('+380000000000')->setEmail($slug . '@example.com')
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

		$currency = (new Currency())->setCode('UAH')->setName('Ukrainian hryvnia')->setSymbol('UAH')->setDecimalPlaces(2);
		$this->entityManager->persist($currency);

		return $currency;
	}
}
