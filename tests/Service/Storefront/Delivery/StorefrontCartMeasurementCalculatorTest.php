<?php

namespace App\Tests\Service\Storefront\Delivery;

use App\Entity\Product;
use App\Entity\Store;
use App\Repository\ProductRepository;
use App\Service\Delivery\Measurement\ProductMeasurementCalculator;
use App\Service\Storefront\Delivery\StorefrontCartMeasurementCalculator;
use PHPUnit\Framework\TestCase;

class StorefrontCartMeasurementCalculatorTest extends TestCase
{
	public function testCompleteCartSumsWeightAndVolume(): void
	{
		$calculator = $this->calculatorFor([
			$this->product('p1', '2.000', '10', '10', '10'), // 1.000 L
			$this->product('p2', '1.000', '20', '10', '5'),  // 1.000 L
		]);

		$result = $calculator->calculate(new Store(), [
			['publicId' => 'p1', 'quantity' => '2'],
			['publicId' => 'p2', 'quantity' => '1'],
		]);

		self::assertSame('5.000', $result['weightKg']);
		self::assertSame('3.000', $result['volumeLiters']);
		self::assertTrue($result['weightComplete']);
		self::assertTrue($result['volumeComplete']);
	}

	public function testMissingWeightFlagsWeightIncomplete(): void
	{
		$calculator = $this->calculatorFor([
			$this->product('p1', null, '10', '10', '10'),
		]);

		$result = $calculator->calculate(new Store(), [
			['publicId' => 'p1', 'quantity' => '1'],
		]);

		self::assertFalse($result['weightComplete']);
		self::assertTrue($result['volumeComplete']);
		// Unknown weight must not be summed as zero silently; only the volume is counted.
		self::assertSame('0.000', $result['weightKg']);
		self::assertSame('1.000', $result['volumeLiters']);
	}

	public function testMissingDimensionFlagsVolumeIncomplete(): void
	{
		$calculator = $this->calculatorFor([
			$this->product('p1', '2.000', '10', '10', null),
		]);

		$result = $calculator->calculate(new Store(), [
			['publicId' => 'p1', 'quantity' => '3'],
		]);

		self::assertTrue($result['weightComplete']);
		self::assertFalse($result['volumeComplete']);
		self::assertSame('6.000', $result['weightKg']);
		self::assertSame('0.000', $result['volumeLiters']);
	}

	/**
	 * @param list<Product> $products
	 */
	private function calculatorFor(array $products): StorefrontCartMeasurementCalculator
	{
		$repository = $this->getMockBuilder(ProductRepository::class)
			->disableOriginalConstructor()
			->onlyMethods(['findStorefrontByPublicIds'])
			->getMock();
		$repository->method('findStorefrontByPublicIds')->willReturn($products);

		return new StorefrontCartMeasurementCalculator($repository, new ProductMeasurementCalculator());
	}

	private function product(string $publicId, ?string $weight, ?string $length, ?string $width, ?string $height): Product
	{
		return (new Product())
			->setPublicId($publicId)
			->setWeight($weight)
			->setLengthCm($length)
			->setWidthCm($width)
			->setHeightCm($height);
	}
}
