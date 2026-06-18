<?php

namespace App\Security\Storefront;

use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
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
	public function __construct(private readonly ProblemDetailsFactory $problems)
	{
	}

	public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
	{
		return $this->problems->create(
			Response::HTTP_UNAUTHORIZED,
			'invalid_token',
			'Missing or invalid access token.',
			StorefrontApiRequest::requestId($request),
		);
	}
}
