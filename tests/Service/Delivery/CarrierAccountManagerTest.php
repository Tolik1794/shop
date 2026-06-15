<?php

namespace App\Tests\Service\Delivery;

use App\Entity\Delivery\CarrierAccount;
use App\Service\Delivery\CarrierAccountManager;
use App\Service\Delivery\Provider\CarrierSettingField;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Verifies the credential gating that backs the delivery.carrier.credentials permission:
 * secrets are only written when the operator is allowed, and are preserved on empty submit.
 */
class CarrierAccountManagerTest extends KernelTestCase
{
	private CarrierAccountManager $manager;

	/** @var CarrierSettingField[] */
	private array $sensitiveFields;

	protected function setUp(): void
	{
		self::bootKernel();
		$this->manager = static::getContainer()->get(CarrierAccountManager::class);
		$this->sensitiveFields = [
			new CarrierSettingField('apiKey', 'delivery.field.api_key', CarrierSettingField::TYPE_PASSWORD, sensitive: true),
		];
	}

	protected function tearDown(): void
	{
		parent::tearDown();
		unset($this->manager, $this->sensitiveFields);
	}

	public function testStoresSecretWhenAllowed(): void
	{
		$account = new CarrierAccount();

		$this->manager->applyCredentials($account, ['apiKey' => 'top-secret'], $this->sensitiveFields, true);

		self::assertNotNull($account->getCredentials());
		self::assertStringNotContainsString('top-secret', $account->getCredentials());
		self::assertTrue($this->manager->hasStoredSecret($account, $this->sensitiveFields));
	}

	public function testIgnoresSecretWhenNotAllowed(): void
	{
		$account = new CarrierAccount();

		$this->manager->applyCredentials($account, ['apiKey' => 'top-secret'], $this->sensitiveFields, false);

		self::assertNull($account->getCredentials());
		self::assertFalse($this->manager->hasStoredSecret($account, $this->sensitiveFields));
	}

	public function testKeepsExistingSecretOnEmptySubmit(): void
	{
		$account = new CarrierAccount();
		$this->manager->applyCredentials($account, ['apiKey' => 'original'], $this->sensitiveFields, true);
		self::assertTrue($this->manager->hasStoredSecret($account, $this->sensitiveFields));

		// Empty submit must not wipe the stored key.
		$this->manager->applyCredentials($account, ['apiKey' => ''], $this->sensitiveFields, true);

		self::assertTrue($this->manager->hasStoredSecret($account, $this->sensitiveFields));
	}
}
