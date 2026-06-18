<?php

namespace App\Security\Storefront;

use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Renders a 401 problem+json for unauthenticated Storefront API requests (missing or
 * invalid Bearer token), instead of the default redirect to the admin login form.
 */
final class StorefrontApiEntryPoint implements AuthenticationEntryPointInterface
{
	public function __construct(private readonly ProblemDetailsFactory $problems)
	{
	}

	public function start(Request $request, ?AuthenticationException $authException = null): Response
	{
		return $this->problems->create(
			Response::HTTP_UNAUTHORIZED,
			'invalid_token',
			'Missing or invalid access token.',
			StorefrontApiRequest::requestId($request),
		);
	}
}
