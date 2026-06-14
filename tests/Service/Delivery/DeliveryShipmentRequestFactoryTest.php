<?php

namespace App\Tests\Service\Delivery;

use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\StoreContactProfile;
use App\Entity\InventoryDocument;
use App\Entity\InventoryDocumentLine;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\Store;
use App\Service\Delivery\DeliveryShipmentRequestFactory;
use App\Service\Delivery\Dto\DispatchContext;
use App\Service\Delivery\Measurement\ProductMeasurementCalculator;
use PHPUnit\Framework\TestCase;

class DeliveryShipmentRequestFactoryTest extends TestCase
{
	public function testBuildMapsOrderRefsAndProductWeight(): void
	{
		$store = (new Store())->setName('Shop')->setSlug('shop')->setPhone('+380501112233')->setEmail('shop@example.com');

		$order = (new Order())
			->setCustomerNameSnapshot('John Doe')
			->setCustomerPhoneSnapshot('+380671112233')
			->setDeliveryCityRef('city-ref-1')
			->setDeliveryCityName('Kyiv')
			->setDeliveryWarehouseRef('warehouse-ref-5');

		$product = (new Product())->setName('Widget')->setWeight('2.000');

		$shipment = (new InventoryDocument())
			->setStore($store)
			->setOrder($order)
			->setNumber('SHP-1')
			->setTotalAmount('100.0000');
		$shipment->addLine((new InventoryDocumentLine())->setProduct($product)->setQuantity('3')->setTotalPrice('100.0000'));

		$storeCarrier = (new StoreDeliveryCarrier())->setSettings(['senderRef' => 'sender-1', 'senderCity' => 'Kyiv']);
		$contact = (new StoreContactProfile())->setName('Dispatch')->setPhone('+380501112233')->setContactName('Sender');
		$location = (new DispatchLocation())->setName('Kyiv warehouse')->setCity('Kyiv')->setContactProfile($contact);
		$locationCarrier = (new DispatchLocationCarrier())->setDispatchLocation($location)->setStoreDeliveryCarrier($storeCarrier);
		$context = new DispatchContext($storeCarrier, $location, $locationCarrier, ['senderRef' => 'sender-1', 'senderCity' => 'Kyiv']);

		$factory = new DeliveryShipmentRequestFactory(new ProductMeasurementCalculator());
		$request = $factory->build($shipment, $context);

		self::assertSame('city-ref-1', $request->recipient->attribute('cityRef'));
		self::assertSame('warehouse-ref-5', $request->recipient->attribute('warehouseRef'));
		self::assertSame('Kyiv', $request->recipient->city);
		self::assertSame('John Doe', $request->recipient->name);

		// Parcel weight is unit weight (2 kg) times line quantity (3).
		self::assertCount(1, $request->parcels);
		self::assertSame('6.000', $request->parcels[0]->weight);

		// Provider-specific sender settings pass through as options.
		self::assertSame('sender-1', $request->option('senderRef'));
	}
}
