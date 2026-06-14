<?php

namespace App\Tests\Service\Delivery;

use App\Service\Delivery\Exception\DeliveryProviderNotFoundException;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Tests\Tools\Delivery\FakeDeliveryProvider;
use PHPUnit\Framework\TestCase;

class DeliveryProviderRegistryTest extends TestCase
{
	public function testResolvesProviderByCode(): void
	{
		$nova = new FakeDeliveryProvider('nova_poshta');
		$other = new FakeDeliveryProvider('other');
		$registry = new DeliveryProviderRegistry([$nova, $other]);

		self::assertSame($nova, $registry->get('nova_poshta'));
		self::assertSame($other, $registry->getOrNull('other'));
		self::assertTrue($registry->has('nova_poshta'));
	}

	public function testMissingProvider(): void
	{
		$registry = new DeliveryProviderRegistry([]);

		self::assertFalse($registry->has('nova_poshta'));
		self::assertNull($registry->getOrNull('nova_poshta'));

		$this->expectException(DeliveryProviderNotFoundException::class);
		$registry->get('nova_poshta');
	}
}
