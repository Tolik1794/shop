<?php

namespace App\Tests\Service\Storefront\Webhook;

use App\Service\Storefront\Webhook\StorefrontWebhookSigner;
use PHPUnit\Framework\TestCase;

class StorefrontWebhookSignerTest extends TestCase
{
	public function testSignMatchesHmacOverTimestampDotPayload(): void
	{
		$signer = new StorefrontWebhookSigner();

		$signature = $signer->sign('{"a":1}', '1700000000', 'topsecret');

		self::assertSame(hash_hmac('sha256', '1700000000.{"a":1}', 'topsecret'), $signature);
	}

	public function testSignatureChangesWithTimestamp(): void
	{
		$signer = new StorefrontWebhookSigner();

		self::assertNotSame(
			$signer->sign('body', '1', 'secret'),
			$signer->sign('body', '2', 'secret'),
		);
	}
}
