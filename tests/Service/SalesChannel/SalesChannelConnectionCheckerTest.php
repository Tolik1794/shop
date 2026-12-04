<?php

namespace App\Tests\Service\SalesChannel;

use App\Entity\ExternalApiRequestLog;
use App\Service\ExternalApi\ExternalApiRequestContext;
use App\Service\ExternalApi\ExternalApiRequestRecorder;
use App\Service\SalesChannel\Provider\PromProvider;
use App\Service\SalesChannel\Provider\SalesChannelProviderRegistry;
use App\Service\SalesChannel\SalesChannelConnectionChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class SalesChannelConnectionCheckerTest extends KernelTestCase
{
	public function testCheckRecordsSafeMetadataWithoutCredentialsOrResponseBody(): void
	{
		self::bootKernel();
		$entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$provider = new PromProvider(new MockHttpClient(new MockResponse('{"products":[{"name":"private"}]}')));
		$checker = new SalesChannelConnectionChecker(
			new SalesChannelProviderRegistry([$provider]),
			static::getContainer()->get(ExternalApiRequestRecorder::class),
		);
		$marker = 'sales-channel-test-' . uniqid();

		$result = $checker->check('prom', 'secret-token', new ExternalApiRequestContext(relatedEntityLabel: $marker));
		self::assertTrue($result->successful);
		$log = $entityManager->getRepository(ExternalApiRequestLog::class)->findOneBy(['relatedEntityLabel' => $marker]);
		self::assertInstanceOf(ExternalApiRequestLog::class, $log);
		self::assertTrue($log->isSuccess());
		self::assertSame(PromProvider::ENDPOINT, $log->getEndpoint());
		self::assertSame(['limit' => 1], $log->getRequestQuery());
		self::assertNull($log->getRequestHeaders());
		self::assertNull($log->getRequestBody());
		self::assertNull($log->getResponseBody());
		self::assertNull($log->getErrorMessage());
	}

	public function testFailedCheckIsLoggedWithoutSensitiveResponse(): void
	{
		self::bootKernel();
		$entityManager = static::getContainer()->get(EntityManagerInterface::class);
		$provider = new PromProvider(new MockHttpClient(new MockResponse('secret-token private-body', ['http_code' => 401])));
		$checker = new SalesChannelConnectionChecker(
			new SalesChannelProviderRegistry([$provider]),
			static::getContainer()->get(ExternalApiRequestRecorder::class),
		);
		$marker = 'sales-channel-error-' . uniqid();

		$result = $checker->check('prom', 'secret-token', new ExternalApiRequestContext(relatedEntityLabel: $marker));
		self::assertFalse($result->successful);
		$log = $entityManager->getRepository(ExternalApiRequestLog::class)->findOneBy(['relatedEntityLabel' => $marker]);
		self::assertInstanceOf(ExternalApiRequestLog::class, $log);
		self::assertFalse($log->isSuccess());
		self::assertSame(401, $log->getHttpStatusCode());
		self::assertSame('http_error', $log->getErrorMessage());
		self::assertNull($log->getRequestHeaders());
		self::assertNull($log->getResponseBody());
	}
}
