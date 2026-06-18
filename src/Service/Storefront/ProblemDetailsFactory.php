<?php

namespace App\Service\Storefront;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds RFC 9457 application/problem+json responses for the Storefront API.
 *
 * Shape matches the OpenAPI Problem / ValidationProblem schemas in
 * docs/storefront-api/openapi.yaml: required type, title, status, code, requestId,
 * with optional detail/instance and (for validation) a violations array.
 */
final class ProblemDetailsFactory
{
	public const CONTENT_TYPE = 'application/problem+json';

	/**
	 * @param array<string, mixed> $extra additional members merged into the document
	 */
	public function create(
		int $status,
		string $code,
		string $title,
		string $requestId,
		?string $detail = null,
		?string $instance = null,
		array $extra = [],
	): JsonResponse {
		$body = [
			'type' => sprintf('urn:storefront:error:%s', $code),
			'title' => $title,
			'status' => $status,
			'code' => $code,
			'requestId' => $requestId,
		];

		if ($detail !== null) {
			$body['detail'] = $detail;
		}

		if ($instance !== null) {
			$body['instance'] = $instance;
		}

		$body = array_merge($body, $extra);

		return new JsonResponse($body, $status, ['Content-Type' => self::CONTENT_TYPE]);
	}

	/**
	 * @param list<array{path: string, message: string, code: string}> $violations
	 */
	public function validation(
		string $requestId,
		array $violations,
		string $title = 'Request validation failed.',
		?string $detail = null,
	): JsonResponse {
		return $this->create(
			422,
			'validation_failed',
			$title,
			$requestId,
			$detail,
			null,
			['violations' => array_values($violations)],
		);
	}
}
