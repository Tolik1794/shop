<?php

namespace App\Tests\Service\Storefront\Checkout;

use App\Service\Storefront\Checkout\CheckoutFingerprint;
use PHPUnit\Framework\TestCase;

class CheckoutFingerprintTest extends TestCase
{
	private const LINE_A = ['productPublicId' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'quantity' => '2.0000', 'unitPrice' => '100.0000', 'discountAmount' => '0.0000'];
	private const LINE_B = ['productPublicId' => 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', 'quantity' => '1.0000', 'unitPrice' => '50.0000', 'discountAmount' => '5.0000'];

	public function testOrderIndependentAndDeterministic(): void
	{
		$fingerprint = new CheckoutFingerprint();

		$first = $fingerprint->compute('UAH', [self::LINE_A, self::LINE_B], '245.0000');
		$second = $fingerprint->compute('UAH', [self::LINE_B, self::LINE_A], '245.0000');

		self::assertSame($first, $second);
		self::assertSame(64, strlen($first));
		self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $first);
	}

	public function testChangedPricingProducesDifferentHash(): void
	{
		$fingerprint = new CheckoutFingerprint();
		$base = $fingerprint->compute('UAH', [self::LINE_A], '200.0000');

		$changedPrice = $fingerprint->compute('UAH', [['productPublicId' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'quantity' => '2.0000', 'unitPrice' => '101.0000', 'discountAmount' => '0.0000']], '202.0000');
		$changedCurrency = $fingerprint->compute('USD', [self::LINE_A], '200.0000');
		$changedDelivery = $fingerprint->compute('UAH', [self::LINE_A], '250.0000', '50.0000');

		self::assertNotSame($base, $changedPrice);
		self::assertNotSame($base, $changedCurrency);
		self::assertNotSame($base, $changedDelivery);
	}
}
