<?php

namespace App\Tests\Service\Storefront\Catalog;

use App\Service\Storefront\Catalog\CursorCodec;
use PHPUnit\Framework\TestCase;

class CursorCodecTest extends TestCase
{
	public function testRoundTrip(): void
	{
		$codec = new CursorCodec();
		$cursor = $codec->encode(['type' => 'product', 'id' => 42]);

		self::assertSame(['type' => 'product', 'id' => 42], $codec->decode($cursor));
	}

	public function testEncodedCursorIsUrlSafeAndOpaque(): void
	{
		$cursor = (new CursorCodec())->encode(['id' => 1]);

		self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $cursor);
	}

	public function testDecodeRejectsMalformedToken(): void
	{
		$codec = new CursorCodec();

		self::assertNull($codec->decode('!!!not-base64!!!'));
		self::assertNull($codec->decode('Zm9vYmFy')); // base64 of "foobar" — not JSON object
	}
}
