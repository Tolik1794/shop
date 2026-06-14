<?php

namespace App\Tests\Service\Delivery;

use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Repository\Delivery\StoreDeliveryCarrierRepository;
use App\Service\Delivery\CredentialCipher;
use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Provider\CarrierSettingField;
use App\Service\Delivery\StoreDeliveryCarrierManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class StoreDeliveryCarrierManagerTest extends TestCase
{
	private CredentialCipher $cipher;
	private StoreDeliveryCarrierManager $manager;

	/** @var CarrierSettingField[] */
	private array $fields;

	protected function setUp(): void
	{
		$this->cipher = new CredentialCipher('test-application-secret-value');
		$this->manager = new StoreDeliveryCarrierManager(
			$this->createMock(EntityManagerInterface::class),
			$this->createMock(StoreDeliveryCarrierRepository::class),
			$this->cipher,
		);
		$this->fields = [
			new CarrierSettingField('apiKey', 'API key', CarrierSettingField::TYPE_PASSWORD, sensitive: true, required: true),
			new CarrierSettingField('senderCity', 'Sender city'),
		];
	}

	public function testApplyConfigurationEncryptsSecretsAndStoresSettingsPlain(): void
	{
		$storeCarrier = new StoreDeliveryCarrier();

		$this->manager->applyConfiguration($storeCarrier, ['apiKey' => 'secret-key', 'senderCity' => 'Kyiv'], $this->fields);

		// Non-sensitive value stored in plain settings.
		self::assertSame(['senderCity' => 'Kyiv'], $storeCarrier->getSettings());

		// Sensitive value never appears in the stored ciphertext and round-trips via the cipher.
		self::assertNotNull($storeCarrier->getCredentials());
		self::assertStringNotContainsString('secret-key', (string) $storeCarrier->getCredentials());
		self::assertSame('secret-key', $this->cipher->decryptArray($storeCarrier->getCredentials())['apiKey']);
	}

	public function testEmptySecretSubmitPreservesExistingCredential(): void
	{
		$storeCarrier = new StoreDeliveryCarrier();
		$this->manager->applyConfiguration($storeCarrier, ['apiKey' => 'secret-key', 'senderCity' => 'Kyiv'], $this->fields);

		// Re-save with an empty secret but a changed setting.
		$this->manager->applyConfiguration($storeCarrier, ['apiKey' => '', 'senderCity' => 'Lviv'], $this->fields);

		self::assertSame('secret-key', $this->cipher->decryptArray($storeCarrier->getCredentials())['apiKey']);
		self::assertSame('Lviv', $storeCarrier->getSettings()['senderCity']);
	}

	public function testDecryptCredentialsReturnsBag(): void
	{
		$storeCarrier = new StoreDeliveryCarrier();
		$this->manager->applyConfiguration($storeCarrier, ['apiKey' => 'k', 'senderCity' => 'Kyiv'], $this->fields);

		$credentials = $this->manager->decryptCredentials($storeCarrier);

		self::assertInstanceOf(CarrierCredentials::class, $credentials);
		self::assertSame('k', $credentials->require('apiKey'));
	}

	public function testFormValuesNeverExposeSecretsButFlagStoredOnes(): void
	{
		$storeCarrier = new StoreDeliveryCarrier();
		$this->manager->applyConfiguration($storeCarrier, ['apiKey' => 'secret-key', 'senderCity' => 'Kyiv'], $this->fields);

		$values = $this->manager->formValues($storeCarrier, $this->fields);

		self::assertSame('', $values['apiKey'], 'secrets must not be echoed into the form');
		self::assertSame('Kyiv', $values['senderCity']);
		self::assertTrue($values['__hasSecret']);
	}
}
