<?php

namespace App\Service\Delivery\Provider\NovaPoshta;

use App\Service\ExternalApi\ExternalApiRequestContext;
use App\Service\ExternalApi\ExternalApiRequestRecorder;
use SensitiveParameter;
use Throwable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Thin HTTP wrapper around the Nova Poshta v2.0 JSON API.
 * Mirrors the outbound-integration style of NbuRateSyncService.
 */
class NovaPoshtaApiClient
{
	private const string API_URL = 'https://api.novaposhta.ua/v2.0/json/';

	public function __construct(
		#[Autowire(service: 'nova_poshta.client')]
		private readonly HttpClientInterface $httpClient,
		private readonly ExternalApiRequestRecorder $requestRecorder,
	)
	{
	}

	/**
	 * Performs a Nova Poshta API call and returns the decoded response.
	 *
	 * @param array<string, mixed> $properties
	 *
	 * @return array<string, mixed>
	 */
	public function call(#[SensitiveParameter] string $apiKey, string $model, string $method, array $properties, ?ExternalApiRequestContext $context = null): array
	{
		$requestBody = [
			'apiKey' => $apiKey,
			'modelName' => $model,
			'calledMethod' => $method,
			// Cast to object so an empty property bag serializes as {} not [].
			'methodProperties' => (object) $properties,
		];
		$startedAt = microtime(true);
		$statusCode = null;
		$responseHeaders = null;
		$responseBody = null;

		try {
			$response = $this->httpClient->request('POST', self::API_URL, [
				'json' => $requestBody,
			]);
			$statusCode = $response->getStatusCode();
			$responseHeaders = $response->getHeaders(false);
			$responseBody = $response->getContent(false);
			$decoded = json_decode($responseBody, true);
			$errorMessage = is_array($decoded) && ($decoded['success'] ?? true) === false
				? $this->carrierErrorMessage($decoded)
				: null;

			$this->record($model, $method, $requestBody, $statusCode, $responseHeaders, $responseBody, $startedAt, $context, $errorMessage);

			// Nova Poshta returns HTTP 200 with a success flag; do not throw on status.
			return is_array($decoded) ? $decoded : [];
		} catch (Throwable $exception) {
			$this->record($model, $method, $requestBody, $statusCode, $responseHeaders, $responseBody, $startedAt, $context, exception: $exception);

			throw $exception;
		}
	}

	/**
	 * @param array<string, mixed>      $requestBody
	 * @param array<string, mixed>|null $responseHeaders
	 */
	private function record(
		string $model,
		string $method,
		array $requestBody,
		?int $statusCode,
		?array $responseHeaders,
		?string $responseBody,
		float $startedAt,
		?ExternalApiRequestContext $context,
		?string $errorMessage = null,
		?Throwable $exception = null,
	): void
	{
		try {
			$this->requestRecorder->record(
				integration: 'nova_poshta',
				endpoint: self::API_URL,
				httpMethod: 'POST',
				apiMethod: $model . '/' . $method,
				httpStatusCode: $statusCode,
				durationMs: (int) round((microtime(true) - $startedAt) * 1000),
				requestHeaders: ['Content-Type' => 'application/json'],
				requestBody: $requestBody,
				requestContentType: 'application/json',
				responseHeaders: $responseHeaders,
				responseBody: $responseBody,
				responseContentType: $this->contentType($responseHeaders),
				errorMessage: $errorMessage,
				exception: $exception,
				context: $context,
				metadata: ['model' => $model, 'method' => $method],
			);
		} catch (Throwable) {
			// Request history is diagnostic only and must not break carrier calls.
		}
	}

	/**
	 * @param array<string, mixed> $response
	 */
	private function carrierErrorMessage(array $response): ?string
	{
		// Prefer real errors; fall back to warnings only when there are no errors, so
		// informational warnings (e.g. "DateTime is set to current") don't pollute the message.
		$errors = array_filter((array) ($response['errors'] ?? []));
		$warnings = array_filter((array) ($response['warnings'] ?? []));
		$messages = $errors !== [] ? $errors : $warnings;

		return $messages === [] ? 'Nova Poshta request failed.' : implode('; ', array_map('strval', $messages));
	}

	/**
	 * @param array<string, mixed>|null $headers
	 */
	private function contentType(?array $headers): ?string
	{
		$value = $headers['content-type'][0] ?? $headers['Content-Type'][0] ?? null;

		return is_string($value) ? $value : null;
	}
}
