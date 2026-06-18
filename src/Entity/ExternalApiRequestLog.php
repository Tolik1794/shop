<?php

namespace App\Entity;

use App\Repository\ExternalApiRequestLogRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ExternalApiRequestLogRepository::class)]
#[ORM\Index(name: 'idx_external_api_request_store_occurred_at', columns: ['store_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_external_api_request_integration_occurred_at', columns: ['integration', 'occurred_at'])]
#[ORM\Index(name: 'idx_external_api_request_success_occurred_at', columns: ['success', 'occurred_at'])]
#[ORM\Index(name: 'idx_external_api_request_related', columns: ['related_entity_type', 'related_entity_id'])]
class ExternalApiRequestLog
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column]
	private ?int $id = null;

	#[ORM\ManyToOne]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?Store $store = null;

	#[ORM\Column]
	private DateTimeImmutable $occurredAt;

	#[ORM\Column(length: 64)]
	private string $integration;

	#[ORM\Column(length: 2048)]
	private string $endpoint;

	#[ORM\Column(length: 128, nullable: true)]
	private ?string $apiMethod = null;

	#[ORM\Column(length: 16)]
	private string $httpMethod;

	#[ORM\Column(nullable: true)]
	private ?int $httpStatusCode = null;

	#[ORM\Column]
	private bool $success = false;

	#[ORM\Column(nullable: true)]
	private ?int $durationMs = null;

	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $requestHeaders = null;

	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $requestQuery = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private ?string $requestBody = null;

	#[ORM\Column(length: 64, nullable: true)]
	private ?string $requestBodyFormat = null;

	#[ORM\Column(length: 255, nullable: true)]
	private ?string $requestContentType = null;

	#[ORM\Column(nullable: true)]
	private ?int $requestBodyBytes = null;

	#[ORM\Column]
	private bool $requestBodyTruncated = false;

	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $responseHeaders = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private ?string $responseBody = null;

	#[ORM\Column(length: 64, nullable: true)]
	private ?string $responseBodyFormat = null;

	#[ORM\Column(length: 255, nullable: true)]
	private ?string $responseContentType = null;

	#[ORM\Column(nullable: true)]
	private ?int $responseBodyBytes = null;

	#[ORM\Column]
	private bool $responseBodyTruncated = false;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private ?string $errorMessage = null;

	#[ORM\Column(length: 255, nullable: true)]
	private ?string $exceptionClass = null;

	#[ORM\Column(type: Types::JSON, nullable: true)]
	private ?array $metadata = null;

	#[ORM\Column(length: 64, nullable: true)]
	private ?string $relatedEntityType = null;

	#[ORM\Column(nullable: true)]
	private ?int $relatedEntityId = null;

	#[ORM\Column(length: 255, nullable: true)]
	private ?string $relatedEntityLabel = null;

	public function __construct()
	{
		$this->occurredAt = new DateTimeImmutable();
	}

	public function getId(): ?int { return $this->id; }
	public function getStore(): ?Store { return $this->store; }
	public function setStore(?Store $store): self { $this->store = $store; return $this; }
	public function getOccurredAt(): DateTimeImmutable { return $this->occurredAt; }
	public function setOccurredAt(DateTimeImmutable $occurredAt): self { $this->occurredAt = $occurredAt; return $this; }
	public function getIntegration(): string { return $this->integration; }
	public function setIntegration(string $integration): self { $this->integration = $integration; return $this; }
	public function getEndpoint(): string { return $this->endpoint; }
	public function setEndpoint(string $endpoint): self { $this->endpoint = $endpoint; return $this; }
	public function getApiMethod(): ?string { return $this->apiMethod; }
	public function setApiMethod(?string $apiMethod): self { $this->apiMethod = $apiMethod; return $this; }
	public function getHttpMethod(): string { return $this->httpMethod; }
	public function setHttpMethod(string $httpMethod): self { $this->httpMethod = $httpMethod; return $this; }
	public function getHttpStatusCode(): ?int { return $this->httpStatusCode; }
	public function setHttpStatusCode(?int $httpStatusCode): self { $this->httpStatusCode = $httpStatusCode; return $this; }
	public function isSuccess(): bool { return $this->success; }
	public function setSuccess(bool $success): self { $this->success = $success; return $this; }
	public function getDurationMs(): ?int { return $this->durationMs; }
	public function setDurationMs(?int $durationMs): self { $this->durationMs = $durationMs; return $this; }
	public function getRequestHeaders(): ?array { return $this->requestHeaders; }
	public function setRequestHeaders(?array $requestHeaders): self { $this->requestHeaders = $requestHeaders; return $this; }
	public function getRequestQuery(): ?array { return $this->requestQuery; }
	public function setRequestQuery(?array $requestQuery): self { $this->requestQuery = $requestQuery; return $this; }
	public function getRequestBody(): ?string { return $this->requestBody; }
	public function setRequestBody(?string $requestBody): self { $this->requestBody = $requestBody; return $this; }
	public function getRequestBodyFormat(): ?string { return $this->requestBodyFormat; }
	public function setRequestBodyFormat(?string $requestBodyFormat): self { $this->requestBodyFormat = $requestBodyFormat; return $this; }
	public function getRequestContentType(): ?string { return $this->requestContentType; }
	public function setRequestContentType(?string $requestContentType): self { $this->requestContentType = $requestContentType; return $this; }
	public function getRequestBodyBytes(): ?int { return $this->requestBodyBytes; }
	public function setRequestBodyBytes(?int $requestBodyBytes): self { $this->requestBodyBytes = $requestBodyBytes; return $this; }
	public function isRequestBodyTruncated(): bool { return $this->requestBodyTruncated; }
	public function setRequestBodyTruncated(bool $requestBodyTruncated): self { $this->requestBodyTruncated = $requestBodyTruncated; return $this; }
	public function getResponseHeaders(): ?array { return $this->responseHeaders; }
	public function setResponseHeaders(?array $responseHeaders): self { $this->responseHeaders = $responseHeaders; return $this; }
	public function getResponseBody(): ?string { return $this->responseBody; }
	public function setResponseBody(?string $responseBody): self { $this->responseBody = $responseBody; return $this; }
	public function getResponseBodyFormat(): ?string { return $this->responseBodyFormat; }
	public function setResponseBodyFormat(?string $responseBodyFormat): self { $this->responseBodyFormat = $responseBodyFormat; return $this; }
	public function getResponseContentType(): ?string { return $this->responseContentType; }
	public function setResponseContentType(?string $responseContentType): self { $this->responseContentType = $responseContentType; return $this; }
	public function getResponseBodyBytes(): ?int { return $this->responseBodyBytes; }
	public function setResponseBodyBytes(?int $responseBodyBytes): self { $this->responseBodyBytes = $responseBodyBytes; return $this; }
	public function isResponseBodyTruncated(): bool { return $this->responseBodyTruncated; }
	public function setResponseBodyTruncated(bool $responseBodyTruncated): self { $this->responseBodyTruncated = $responseBodyTruncated; return $this; }
	public function getErrorMessage(): ?string { return $this->errorMessage; }
	public function setErrorMessage(?string $errorMessage): self { $this->errorMessage = $errorMessage; return $this; }
	public function getExceptionClass(): ?string { return $this->exceptionClass; }
	public function setExceptionClass(?string $exceptionClass): self { $this->exceptionClass = $exceptionClass; return $this; }
	public function getMetadata(): ?array { return $this->metadata; }
	public function setMetadata(?array $metadata): self { $this->metadata = $metadata; return $this; }
	public function getRelatedEntityType(): ?string { return $this->relatedEntityType; }
	public function setRelatedEntityType(?string $relatedEntityType): self { $this->relatedEntityType = $relatedEntityType; return $this; }
	public function getRelatedEntityId(): ?int { return $this->relatedEntityId; }
	public function setRelatedEntityId(?int $relatedEntityId): self { $this->relatedEntityId = $relatedEntityId; return $this; }
	public function getRelatedEntityLabel(): ?string { return $this->relatedEntityLabel; }
	public function setRelatedEntityLabel(?string $relatedEntityLabel): self { $this->relatedEntityLabel = $relatedEntityLabel; return $this; }
}
