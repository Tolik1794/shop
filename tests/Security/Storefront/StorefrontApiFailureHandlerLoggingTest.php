<?php

namespace App\Tests\Security\Storefront;

use App\Security\Storefront\StorefrontApiFailureHandler;
use App\Service\Storefront\ProblemDetailsFactory;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

class StorefrontApiFailureHandlerLoggingTest extends TestCase
{
	public function testLogsWarningWithoutLeakingTheToken(): void
	{
		$testHandler = new TestHandler();
		$logger = new Logger('storefront', [$testHandler]);
		$handler = new StorefrontApiFailureHandler(new ProblemDetailsFactory(), $logger);

		$token = 'sfi_public_supersecretvalue';
		$request = Request::create('/api/storefront/v1/products', 'GET');
		$request->headers->set('Authorization', 'Bearer ' . $token);

		$response = $handler->onAuthenticationFailure($request, new BadCredentialsException());

		self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());

		$records = $testHandler->getRecords();
		self::assertCount(1, $records);
		$record = $records[0];
		self::assertSame(Logger::WARNING, $record->level->value);
		self::assertSame('auth.invalid_token', $record->context['event']);
		// The presented token must never reach the logs, neither in message nor context.
		self::assertStringNotContainsString($token, $record->message);
		self::assertStringNotContainsString($token, json_encode($record->context, JSON_THROW_ON_ERROR));
	}
}
