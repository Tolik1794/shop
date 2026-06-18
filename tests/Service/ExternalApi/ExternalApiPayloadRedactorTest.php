<?php

namespace App\Tests\Service\ExternalApi;

use App\Service\ExternalApi\ExternalApiPayloadRedactor;
use PHPUnit\Framework\TestCase;

class ExternalApiPayloadRedactorTest extends TestCase
{
	public function testMasksSensitiveKeysRecursively(): void
	{
		$redactor = new ExternalApiPayloadRedactor();

		self::assertSame([
			'apiKey' => '[masked]',
			'Authorization' => '[masked]',
			'payload' => [
				'token' => '[masked]',
				'name' => 'Customer',
			],
		], $redactor->redact([
			'apiKey' => 'secret-key',
			'Authorization' => 'Bearer secret',
			'payload' => [
				'token' => 'secret-token',
				'name' => 'Customer',
			],
		]));
	}

	public function testMasksSensitiveKeysInsideJsonStrings(): void
	{
		$redactor = new ExternalApiPayloadRedactor();

		self::assertSame(
			'{"token":"[masked]","nested":{"apiKey":"[masked]"},"name":"Customer"}',
			$redactor->redact('{"token":"secret","nested":{"apiKey":"secret-key"},"name":"Customer"}'),
		);
	}
}
