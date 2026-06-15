<?php

namespace App\Tests\Service\Delivery;

use App\Entity\InventoryDocument;
use App\Entity\InventoryDocumentLine;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\Store;
use App\Service\Delivery\DeliveryShipmentRequestFactory;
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

		// Merged carrier-neutral sender settings, as produced by the sending point resolver.
		$settings = ['senderRef' => 'sender-1', 'senderCity' => 'Kyiv', 'senderName' => 'Sender', 'senderPhone' => '+380501112233'];

		$factory = new DeliveryShipmentRequestFactory(new ProductMeasurementCalculator());
		$request = $factory->build($shipment, $settings);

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
