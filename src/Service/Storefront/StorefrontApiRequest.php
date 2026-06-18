<?php

namespace App\Service\Storefront;

use Symfony\Component\HttpFoundation\Request;

/**
 * Shared helpers for the Storefront API request edge: path matching and the
 * X-Request-Id correlation value. Centralised so the firewall guard, the request-id
 * subscriber, the exception subscriber and the entry point stay consistent.
 */
final class StorefrontApiRequest
{
	/**
	 * Matches both the canonical /api/storefront/v1 path and the localized /uk/ variant
	 * produced by the attribute route loader (mirrors the existing ^/(?:uk/)?admin idiom).
	 */
	public const PATH_PATTERN = '#^/(?:uk/)?api/storefront/v1(?:/|$)#';

	public const REQUEST_ID_HEADER = 'X-Request-Id';
	public const REQUEST_ID_ATTRIBUTE = '_storefront_request_id';

	private const REQUEST_ID_MAX_LENGTH = 255;
	private const REQUEST_ID_PATTERN = '/^[A-Za-z0-9._-]{1,255}$/';

	public static function matches(Request $request): bool
	{
		return preg_match(self::PATH_PATTERN, $request->getPathInfo()) === 1;
	}

	/**
	 * Returns the correlation id already resolved for this request, deriving and storing
	 * one as a fallback when the request subscriber has not run (e.g. early exceptions).
	 */
	public static function requestId(Request $request): string
	{
		$existing = $request->attributes->get(self::REQUEST_ID_ATTRIBUTE);
		if (is_string($existing) && $existing !== '') {
			return $existing;
		}

		$requestId = self::resolveIncoming($request->headers->get(self::REQUEST_ID_HEADER));
		$request->attributes->set(self::REQUEST_ID_ATTRIBUTE, $requestId);

		return $requestId;
	}

	/**
	 * Accepts a client-provided id only when it is a safe, bounded token; otherwise
	 * generates a new opaque id.
	 */
	public static function resolveIncoming(?string $incoming): string
	{
		if ($incoming !== null
			&& strlen($incoming) <= self::REQUEST_ID_MAX_LENGTH
			&& preg_match(self::REQUEST_ID_PATTERN, $incoming) === 1
		) {
			return $incoming;
		}

		return bin2hex(random_bytes(16));
	}
}
