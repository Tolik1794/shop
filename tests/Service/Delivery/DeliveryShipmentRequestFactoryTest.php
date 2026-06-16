<?php

namespace App\Tests\Service\Delivery;

use App\Entity\InventoryDocument;
use App\Entity\InventoryDocumentLine;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\Store;
use App\Enum\DeliveryPayerType;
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

	public function testOrderPayerAndCodOverrideCarrierDefaults(): void
	{
		$store = (new Store())->setName('Shop')->setSlug('shop')->setPhone('+380501112233')->setEmail('shop@example.com');

		$order = (new Order())
			->setCustomerNameSnapshot('John Doe')
			->setTotalAmount('250.0000')
			->setDeliveryPayerType(DeliveryPayerType::SENDER)
			->setCodEnabled(true);

		// Partial shipment: this document covers only part of the order total.
		$shipment = (new InventoryDocument())
			->setStore($store)
			->setOrder($order)
			->setNumber('SHP-2')
			->setTotalAmount('100.0000');

		// Carrier default payer is Recipient; the order should override it.
		$settings = ['payerType' => 'Recipient'];

		$factory = new DeliveryShipmentRequestFactory(new ProductMeasurementCalculator());
		$request = $factory->build($shipment, $settings);

		self::assertSame('Sender', $request->option('payerType'));
		// COD equals the shipment document value, not the full order total.
		self::assertSame('100.0000', $request->option('codAmount'));
	}

	public function testNoCodOptionWhenDisabled(): void
	{
		$store = (new Store())->setName('Shop')->setSlug('shop')->setPhone('+380501112233')->setEmail('shop@example.com');
		$order = (new Order())->setTotalAmount('99.0000');

		$shipment = (new InventoryDocument())
			->setStore($store)
			->setOrder($order)
			->setNumber('SHP-3')
			->setTotalAmount('99.0000');

		$factory = new DeliveryShipmentRequestFactory(new ProductMeasurementCalculator());
		$request = $factory->build($shipment, []);

		self::assertNull($request->option('codAmount'));
		self::assertNull($request->option('payerType'));
	}
}
