<?php

namespace App\Tests\Service\Delivery;

use App\Entity\OrderEntry;
use App\Entity\Product;
use App\Service\Delivery\Measurement\OrderMeasurementCalculator;
use App\Service\Delivery\Measurement\ProductMeasurementCalculator;
use PHPUnit\Framework\TestCase;

class OrderMeasurementCalculatorTest extends TestCase
{
	private OrderMeasurementCalculator $calculator;
	private ProductMeasurementCalculator $productMeasurement;

	protected function setUp(): void
	{
		$this->productMeasurement = new ProductMeasurementCalculator();
		$this->calculator = new OrderMeasurementCalculator($this->productMeasurement);
	}

	public function testVolumeIsDerivedFromDimensions(): void
	{
		// 10 x 20 x 30 cm = 6000 cm³ = 6 liters.
		$product = (new Product())->setWeight('1.500')->setLengthCm('10')->setWidthCm('20')->setHeightCm('30');

		self::assertSame('1.500', $this->productMeasurement->weightKg($product));
		self::assertSame('6.000', $this->productMeasurement->volumeLiters($product));
	}

	public function testVolumeIsNullWhenDimensionMissing(): void
	{
		$product = (new Product())->setWeight('1.000')->setLengthCm('10')->setWidthCm('20');

		self::assertNull($this->productMeasurement->volumeLiters($product));
	}

	public function testCalculateSumsWeightAndVolumeByQuantity(): void
	{
		$a = (new Product())->setWeight('2.000')->setLengthCm('10')->setWidthCm('10')->setHeightCm('10'); // 1 L
		$b = (new Product())->setWeight('0.500')->setLengthCm('20')->setWidthCm('10')->setHeightCm('10'); // 2 L

		$measurement = $this->calculator->calculate([
			(new OrderEntry())->setProduct($a)->setQuantity('3'),
			(new OrderEntry())->setProduct($b)->setQuantity('2'),
		]);

		// weight: 2*3 + 0.5*2 = 7 ; volume: 1*3 + 2*2 = 7
		self::assertSame('7.000', $measurement->totalWeightKg);
		self::assertSame('7.000', $measurement->totalVolumeLiters);
		self::assertFalse($measurement->hasMissing());
	}

	public function testMissingMeasurementsAreReported(): void
	{
		$complete = (new Product())->setName('Complete')->setWeight('1.000')->setLengthCm('10')->setWidthCm('10')->setHeightCm('10');
		$noWeight = (new Product())->setName('No weight')->setLengthCm('10')->setWidthCm('10')->setHeightCm('10');

		$measurement = $this->calculator->calculate([
			(new OrderEntry())->setProduct($complete)->setQuantity('1'),
			(new OrderEntry())->setProduct($noWeight)->setQuantity('1'),
		]);

		self::assertTrue($measurement->hasMissing());
		self::assertSame(['No weight'], $measurement->missingProductNames());
		// Present data still contributes to totals.
		self::assertSame('1.000', $measurement->totalWeightKg);
		self::assertSame('2.000', $measurement->totalVolumeLiters);
	}
}
