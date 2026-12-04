<?php

namespace App\Tests\Service\SalesChannel;

use App\Service\SalesChannel\Provider\PromProvider;
use App\Service\SalesChannel\Provider\SalesChannelProviderRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class PromProviderTest extends TestCase
{
	public function testChecksCredentialsUsingReadOnlyRequest(): void
	{
		$client = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
			self::assertSame('GET', $method);
			self::assertSame(PromProvider::ENDPOINT . '?limit=1', $url);
			self::assertContains('Authorization: Bearer test-token', $options['headers']);
			self::assertSame(0, $options['max_redirects']);

			return new MockResponse('{"products": []}', ['http_code' => 200]);
		});
		$provider = new PromProvider($client);

		$result = $provider->testConnection('test-token');
		self::assertTrue($result->successful);
		self::assertSame(200, $result->httpStatus);
		self::assertNull($result->errorCode);
		self::assertSame($provider, (new SalesChannelProviderRegistry([$provider]))->getOrNull('prom'));
		self::assertNull((new SalesChannelProviderRegistry([$provider]))->getOrNull('unknown'));
	}

	public function testAuthenticationFailureDoesNotExposeResponse(): void
	{
		$provider = new PromProvider(new MockHttpClient(new MockResponse('private test-token', ['http_code' => 401])));
		$result = $provider->testConnection('test-token');

		self::assertFalse($result->successful);
		self::assertSame(401, $result->httpStatus);
		self::assertSame('http_error', $result->errorCode);
		self::assertStringNotContainsString('test-token', json_encode($result, JSON_THROW_ON_ERROR));
	}

	public function testInvalidResponseDoesNotCountAsConnected(): void
	{
		foreach (['not json', '{"error":"not authorized"}'] as $body) {
			$provider = new PromProvider(new MockHttpClient(new MockResponse($body, ['http_code' => 200])));
			$result = $provider->testConnection('test-token');
			self::assertFalse($result->successful);
			self::assertSame('invalid_response', $result->errorCode);
		}
	}

	public function testTransportFailureDoesNotExposeException(): void
	{
		$client = new MockHttpClient(static function (): MockResponse {
			throw new TransportException('test-token must not appear in results');
		});
		$result = (new PromProvider($client))->testConnection('test-token');
		self::assertFalse($result->successful);
		self::assertSame('transport_error', $result->errorCode);
		self::assertStringNotContainsString('test-token', json_encode($result, JSON_THROW_ON_ERROR));
	}

	public function testEmptyCredentialsDoNotMakeARequest(): void
	{
		$client = new MockHttpClient(static function (): MockResponse {
			self::fail('An empty token must not be sent.');
		});
		$result = (new PromProvider($client))->testConnection(' ');
		self::assertFalse($result->successful);
		self::assertSame('missing_credentials', $result->errorCode);
		$result = (new PromProvider($client))->testConnection("secret\r\ninjected");
		self::assertSame('invalid_credentials', $result->errorCode);
	}
}
