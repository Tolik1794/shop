<?php

namespace App\Tests\Command;

use App\Entity\Category;
use App\Entity\Currency;
use App\Entity\Product;
use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Entity\Unit;
use App\Service\Storefront\StorefrontSecretCipher;
use App\Service\Storefront\StorefrontTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class StorefrontHealthCommandTest extends KernelTestCase
{
	private const SECRET_PLAINTEXT = 'shhh-secret';

	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		self::bootKernel();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

		if (!$this->entityManager->getConnection()->createSchemaManager()->tablesExist(['storefront_outbox_event'])) {
			self::markTestSkipped('The test database has not applied the storefront outbox migration yet.');
		}
	}

	public function testReportsWithinThresholds(): void
	{
		$integration = $this->seedIntegrationWithBacklog();

		// Generous thresholds keep the run deterministic despite stale events left by other tests
		// in the shared test database; --json avoids table wrapping of the public id.
		$tester = $this->commandTester();
		$tester->execute([
			'--max-backlog' => '1000000',
			'--max-lag-seconds' => '999999999',
			'--max-webhook-attempts' => '1000000',
			'--json' => true,
		]);

		$tester->assertCommandIsSuccessful();
		self::assertStringContainsString($integration->getPublicId(), $tester->getDisplay());
		self::assertStringContainsString('"breached": false', $tester->getDisplay());
	}

	public function testThresholdBreachExitsNonZeroAndLogsCriticalWithoutSecrets(): void
	{
		$this->seedIntegrationWithBacklog();

		$testHandler = new TestHandler();
		/** @var Logger $logger */
		$logger = static::getContainer()->get('monolog.logger.storefront');
		$logger->pushHandler($testHandler);

		$tester = $this->commandTester();
		// The single pending event exceeds a zero backlog threshold.
		$tester->execute(['--max-backlog' => '0']);

		self::assertSame(Command::FAILURE, $tester->getStatusCode());
		self::assertStringContainsString('breached', strtolower($tester->getDisplay()));

		$records = array_filter(
			$testHandler->getRecords(),
			static fn ($record): bool => ($record->context['event'] ?? null) === 'health.threshold_breach',
		);
		self::assertNotEmpty($records, 'A critical threshold-breach event should be logged.');

		foreach ($records as $record) {
			self::assertSame(Logger::CRITICAL, $record->level->value);
			$context = $record->context;
			// No secret/token/PII keys, and the secret plaintext never appears anywhere.
			self::assertSame([], array_intersect(array_keys($context), ['token', 'secret', 'password', 'webhookSecret', 'tokenHash']));
			self::assertStringNotContainsString(self::SECRET_PLAINTEXT, json_encode($context, JSON_THROW_ON_ERROR));
		}
	}

	private function commandTester(): CommandTester
	{
		$application = new Application(self::$kernel);

		return new CommandTester($application->find('app:storefront:health'));
	}

	private function seedIntegrationWithBacklog(): StorefrontIntegration
	{
		$store = $this->persistStore();
		$cipher = static::getContainer()->get(StorefrontSecretCipher::class);
		$token = (new StorefrontTokenService())->generate();

		$integration = (new StorefrontIntegration())
			->setPublicId($token->publicId)
			->setName('health-' . uniqid())
			->setTokenHash($token->hash)
			->setWebhookSecret($cipher->encrypt(self::SECRET_PLAINTEXT))
			->setWebhookUrl('https://example.test/webhook')
			->setStore($store);
		$this->entityManager->persist($integration);

		// A published product produces an undelivered outbox event (backlog = 1, deliveredSeq = 0).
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
		$slug = 'health-store-' . uniqid();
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
