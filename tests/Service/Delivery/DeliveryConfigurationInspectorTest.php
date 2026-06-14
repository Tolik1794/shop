<?php

namespace App\Tests\Service\Delivery;

use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\StoreContactProfile;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Repository\Delivery\StoreDeliveryCarrierRepository;
use App\Service\Delivery\CredentialCipher;
use App\Service\Delivery\DeliveryConfigurationInspector;
use App\Service\Delivery\Provider\CarrierSettingField;
use App\Service\Delivery\Provider\DeliveryProviderInterface;
use App\Service\Delivery\StoreDeliveryCarrierManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class DeliveryConfigurationInspectorTest extends TestCase
{
	public function testInspectReportsReadyAccountAndConfiguredLocation(): void
	{
		$manager = new StoreDeliveryCarrierManager(
			$this->createMock(EntityManagerInterface::class),
			$this->createMock(StoreDeliveryCarrierRepository::class),
			new CredentialCipher('test-application-secret-value'),
		);
		$provider = $this->createMock(DeliveryProviderInterface::class);
		$provider->method('getSettingFields')->willReturn([
			new CarrierSettingField('apiKey', 'API key', sensitive: true, required: true),
			new CarrierSettingField('senderRef', 'Sender', required: true),
			new CarrierSettingField('cityRef', 'City', required: true, scope: CarrierSettingField::SCOPE_DISPATCH),
		]);
		$storeCarrier = new StoreDeliveryCarrier();
		$manager->applyConfiguration($storeCarrier, ['apiKey' => 'secret', 'senderRef' => 'sender'], $provider->getSettingFields());
		$contact = (new StoreContactProfile())->setName('Sender')->setPhone('+380501112233');
		$location = (new DispatchLocation())->setName('Kyiv')->setContactProfile($contact);
		$mapping = (new DispatchLocationCarrier())
			->setDispatchLocation($location)
			->setStoreDeliveryCarrier($storeCarrier)
			->setSettings(['cityRef' => 'city-ref']);

		$summary = (new DeliveryConfigurationInspector($manager))->inspect($storeCarrier, $provider, [$mapping]);

		self::assertSame('ready', $summary['api_status']);
		self::assertSame(1, $summary['configured_locations']);
		self::assertSame([], $summary['problems']);
	}
}
