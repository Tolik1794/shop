<?php

namespace App\Tests\Service\Storefront\Order;

use App\Service\Storefront\Order\StorefrontOrderPayloadHasher;
use PHPUnit\Framework\TestCase;

final class StorefrontOrderPayloadHasherTest extends TestCase
{
	public function testHashIsIndependentOfItemOrderAndNormalizesValues(): void
	{
		$hasher = new StorefrontOrderPayloadHasher();
		$payload = [
			'clientOrderId' => ' checkout-1 ',
			'pricingFingerprint' => str_repeat('A', 64),
			'customer' => [
				'firstName' => ' Jane ',
				'lastName' => ' Doe ',
				'phone' => '+380501234567',
				'email' => 'JANE@EXAMPLE.COM',
			],
			'items' => [
				['productPublicId' => 'bbbbbbbbbbbbbbbb', 'quantity' => '2'],
				['productPublicId' => 'aaaaaaaaaaaaaaaa', 'quantity' => '1.0000'],
			],
			'delivery' => ['type' => 'manual', 'address' => ' Main street 1 '],
			'payment' => ['method' => 'cash_on_delivery'],
			'customerComment' => ' Call first ',
		];
		$reordered = $payload;
		$reordered['items'] = array_reverse($payload['items']);
		$reordered['items'][0]['quantity'] = '1';
		$reordered['items'][1]['quantity'] = '2.0000';

		self::assertSame($hasher->hash($payload), $hasher->hash($reordered));
	}

	public function testBusinessChangeProducesAnotherHash(): void
	{
		$hasher = new StorefrontOrderPayloadHasher();
		$payload = [
			'clientOrderId' => 'checkout-1',
			'pricingFingerprint' => str_repeat('a', 64),
			'customer' => [
				'firstName' => 'Jane',
				'lastName' => 'Doe',
				'phone' => '+380501234567',
			],
			'items' => [['productPublicId' => 'aaaaaaaaaaaaaaaa', 'quantity' => '1']],
			'payment' => ['method' => 'cash_on_delivery'],
		];
		$changed = $payload;
		$changed['items'][0]['quantity'] = '2';

		self::assertNotSame($hasher->hash($payload), $hasher->hash($changed));

		$changed = $payload;
		$changed['payment']['method'] = 'other';
		self::assertNotSame($hasher->hash($payload), $hasher->hash($changed));
	}
}
