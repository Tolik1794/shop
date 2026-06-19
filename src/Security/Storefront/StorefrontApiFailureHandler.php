<?php

namespace App\Security\Storefront;

use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;

/**
 * Renders a 401 problem+json when a presented Bearer token fails authentication.
 *
 * Without this handler the built-in AccessTokenAuthenticator returns a plain-text 401 for
 * invalid tokens, bypassing the problem-details renderer. The missing-token case is handled
 * separately by StorefrontApiEntryPoint; both produce the same 401 shape.
 */
final class StorefrontApiFailureHandler implements AuthenticationFailureHandlerInterface
{
	public function __construct(
		private readonly ProblemDetailsFactory $problems,
		private readonly LoggerInterface $storefrontLogger,
	) {
	}

	public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
	{
		$requestId = StorefrontApiRequest::requestId($request);

		// Security-relevant signal: a presented Bearer token failed authentication. The reason
		// is the framework message key (e.g. "Invalid credentials."), never the token itself.
		$this->storefrontLogger->warning('Storefront API authentication failed', [
			'event' => 'auth.invalid_token',
			'requestId' => $requestId,
			'reason' => $exception->getMessageKey(),
			'status' => Response::HTTP_UNAUTHORIZED,
		]);

		return $this->problems->create(
			Response::HTTP_UNAUTHORIZED,
			'invalid_token',
			'Missing or invalid access token.',
			$requestId,
		);
	}
}
