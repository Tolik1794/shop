<?php

namespace App\Tests\Service\Storefront;

use App\Service\Storefront\StorefrontSecretCipher;
use PHPUnit\Framework\TestCase;

class StorefrontSecretCipherTest extends TestCase
{
	public function testRoundTripAndTamperRejection(): void
	{
		$cipher = new StorefrontSecretCipher('test-application-secret');
		$encrypted = $cipher->encrypt('webhook-secret');

		self::assertStringStartsWith('sfs1:', $encrypted);
		self::assertStringNotContainsString('webhook-secret', $encrypted);
		self::assertSame('webhook-secret', $cipher->decrypt($encrypted));
		self::assertNull($cipher->decrypt(substr($encrypted, 0, -2) . 'AA'));
	}

	public function testDeliveryCiphertextIsNotAccepted(): void
	{
		$cipher = new StorefrontSecretCipher('test-application-secret');

		self::assertNull($cipher->decrypt('sdc1:anything'));
	}
}
