<?php

namespace App\Service\ExternalApi;

use App\Entity\ExternalApiRequestLog;
use App\Service\Observability\SentryBreadcrumbRecorder;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;

final class ExternalApiRequestRecorder
{
	private const int MAX_BODY_BYTES = 262144;

	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly ExternalApiPayloadRedactor $redactor,
		private readonly ExternalApiPayloadFormatter $formatter,
		private readonly SentryBreadcrumbRecorder $breadcrumbRecorder,
	)
	{
	}

	/**
	 * @param array<string, mixed>|null $requestHeaders
	 * @param array<string, mixed>|null $requestQuery
	 * @param array<string, mixed>|null $responseHeaders
	 * @param array<string, mixed>|null $metadata
	 */
	public function record(
		string $integration,
		string $endpoint,
		string $httpMethod,
		?string $apiMethod = null,
		?int $httpStatusCode = null,
		?int $durationMs = null,
		?array $requestHeaders = null,
		?array $requestQuery = null,
		mixed $requestBody = null,
		?string $requestContentType = null,
		?array $responseHeaders = null,
		mixed $responseBody = null,
		?string $responseContentType = null,
		?string $errorMessage = null,
		?Throwable $exception = null,
		?ExternalApiRequestContext $context = null,
		?array $metadata = null,
	): ExternalApiRequestLog
	{
		$requestBodyText = $this->bodyToString($this->redactor->redact($requestBody));
		$responseBodyText = $this->bodyToString($this->redactor->redact($responseBody));
		[$requestBodyText, $requestBytes, $requestTruncated] = $this->truncate($requestBodyText);
		[$responseBodyText, $responseBytes, $responseTruncated] = $this->truncate($responseBodyText);
		$metadata = array_replace($context?->metadata ?? [], $metadata ?? []);

		$log = (new ExternalApiRequestLog())
			->setStore($context?->store)
			->setOccurredAt(new DateTimeImmutable())
			->setIntegration($integration)
			->setEndpoint($endpoint)
			->setApiMethod($apiMethod)
			->setHttpMethod(strtoupper($httpMethod))
			->setHttpStatusCode($httpStatusCode)
			->setSuccess($exception === null && $httpStatusCode !== null && $httpStatusCode >= 200 && $httpStatusCode < 400 && $errorMessage === null)
			->setDurationMs($durationMs)
			->setRequestHeaders($this->nullableArray($this->redactor->redact($requestHeaders)))
			->setRequestQuery($this->nullableArray($this->redactor->redact($requestQuery)))
			->setRequestBody($requestBodyText !== '' ? $requestBodyText : null)
			->setRequestContentType($requestContentType)
			->setRequestBodyFormat($this->formatter->detectFormat($requestContentType, $requestBodyText))
			->setRequestBodyBytes($requestBytes)
			->setRequestBodyTruncated($requestTruncated)
			->setResponseHeaders($this->nullableArray($this->redactor->redact($responseHeaders)))
			->setResponseBody($responseBodyText !== '' ? $responseBodyText : null)
			->setResponseContentType($responseContentType)
			->setResponseBodyFormat($this->formatter->detectFormat($responseContentType, $responseBodyText))
			->setResponseBodyBytes($responseBytes)
			->setResponseBodyTruncated($responseTruncated)
			->setErrorMessage($errorMessage ?? $exception?->getMessage())
			->setExceptionClass($exception ? $exception::class : null)
			->setMetadata($this->nullableArray($this->redactor->redact($metadata)))
			->setRelatedEntityType($context?->relatedEntityType)
			->setRelatedEntityId($context?->relatedEntityId)
			->setRelatedEntityLabel($context?->relatedEntityLabel);

		$this->entityManager->persist($log);
		$this->entityManager->flush();

		$this->breadcrumbRecorder->record(
			'external_api',
			sprintf('%s %s', $integration, $apiMethod ?? $endpoint),
			[
				'integration' => $integration,
				'apiMethod' => $apiMethod,
				'httpStatusCode' => $httpStatusCode,
				'success' => $log->isSuccess(),
			],
			$log->isSuccess() ? 'info' : 'error',
		);

		return $log;
	}

	private function bodyToString(mixed $body): string
	{
		if ($body === null || $body === '') {
			return '';
		}
		if (is_string($body)) {
			return $body;
		}

		return json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
	}

	/**
	 * @return array{0: string, 1: int, 2: bool}
	 */
	private function truncate(string $body): array
	{
		$bytes = strlen($body);
		if ($bytes <= self::MAX_BODY_BYTES) {
			return [$body, $bytes, false];
		}

		return [mb_strcut($body, 0, self::MAX_BODY_BYTES), $bytes, true];
	}

	private function nullableArray(mixed $value): ?array
	{
		return is_array($value) && $value !== [] ? $value : null;
	}
}
