<?php

namespace App\Tests\Service\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\StoreContactProfile;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\InventoryDocument;
use App\Entity\InventoryDocumentLine;
use App\Entity\Warehouse;
use App\Repository\Delivery\DispatchLocationCarrierRepository;
use App\Service\Delivery\DispatchContextResolver;
use App\Service\Delivery\Exception\ShippingDeclarationException;
use PHPUnit\Framework\TestCase;

class DispatchContextResolverTest extends TestCase
{
	public function testResolveMergesAccountLocationAndReusableContact(): void
	{
		$storeCarrier = (new StoreDeliveryCarrier())->setSettings(['senderRef' => 'sender', 'payerType' => 'Recipient']);
		$contact = (new StoreContactProfile())->setName('Operations')->setContactName('Warehouse team')->setPhone('+380501112233')->setEmail('dispatch@example.com');
		$location = (new DispatchLocation())->setName('Kyiv')->setCity('Kyiv')->setAddress('Branch 12')->setContactProfile($contact);
		$mapping = (new DispatchLocationCarrier())->setDispatchLocation($location)->setStoreDeliveryCarrier($storeCarrier)->setSettings(['senderCityRef' => 'city-ref']);
		$shipment = $this->shipmentWithLocations($location, $location);

		$repository = $this->createMock(DispatchLocationCarrierRepository::class);
		$repository->expects(self::once())->method('findEnabled')->with($location, $storeCarrier)->willReturn($mapping);

		$context = (new DispatchContextResolver($repository))->resolve($shipment, $storeCarrier);

		self::assertSame('sender', $context->settings['senderRef']);
		self::assertSame('city-ref', $context->settings['senderCityRef']);
		self::assertSame('+380501112233', $context->settings['sendersPhone']);
		self::assertSame('Warehouse team', $context->settings['senderName']);
	}

	public function testResolveRejectsDifferentDispatchLocations(): void
	{
		$this->expectException(ShippingDeclarationException::class);
		$repository = $this->createMock(DispatchLocationCarrierRepository::class);
		(new DispatchContextResolver($repository))->resolve(
			$this->shipmentWithLocations((new DispatchLocation())->setName('A'), (new DispatchLocation())->setName('B')),
			new StoreDeliveryCarrier(),
		);
	}

	private function shipmentWithLocations(DispatchLocation ...$locations): InventoryDocument
	{
		$shipment = new InventoryDocument();
		foreach ($locations as $location) {
			$shipment->addLine((new InventoryDocumentLine())->setWarehouse((new Warehouse())->setName('Warehouse')->setDispatchLocation($location)));
		}

		return $shipment;
	}
}
