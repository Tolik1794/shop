<?php

namespace App\Tests\Service\Delivery;

use App\Service\Delivery\Provider\DeliveryAddressProviderInterface;
use App\Service\Delivery\Provider\DeliveryPricingProviderInterface;
use App\Service\Delivery\Provider\DeliveryProviderInterface;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Service\Delivery\Provider\DeliveryScanSheetProviderInterface;
use App\Service\Delivery\Provider\Ukrposhta\UkrposhtaProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Universality check: a new carrier reduces to a driver implementing the core interface.
 * The Ukrposhta skeleton implements ONLY {@see DeliveryProviderInterface} (no address /
 * pricing / scan-sheet capabilities), proving the core and settings UI need nothing
 * carrier-specific and that its bespoke credential fields never reach the core.
 */
class UkrposhtaProviderTest extends KernelTestCase
{
	public function testSkeletonImplementsOnlyTheCoreInterface(): void
	{
		self::bootKernel();
		$registry = static::getContainer()->get(DeliveryProviderRegistry::class);

		$provider = $registry->getOrNull('ukrposhta');

		self::assertInstanceOf(UkrposhtaProvider::class, $provider);
		self::assertInstanceOf(DeliveryProviderInterface::class, $provider);

		// Optional capabilities are intentionally not implemented.
		self::assertNotInstanceOf(DeliveryAddressProviderInterface::class, $provider);
		self::assertNotInstanceOf(DeliveryPricingProviderInterface::class, $provider);
		self::assertNotInstanceOf(DeliveryScanSheetProviderInterface::class, $provider);
		self::assertNull($registry->getAddressProvider('ukrposhta'));
	}

	public function testCredentialSchemaIsCarrierSpecificAndStaysInTheDriver(): void
	{
		self::bootKernel();
		$registry = static::getContainer()->get(DeliveryProviderRegistry::class);
		$provider = $registry->get('ukrposhta');

		$keys = array_map(static fn ($field): string => $field->key, $provider->getSettingFields());

		// Ukrposhta-specific fields, distinct from Nova Poshta's apiKey.
		self::assertContains('bearerToken', $keys);
		self::assertContains('counterpartyToken', $keys);
		self::assertNotContains('apiKey', $keys);
	}
}
