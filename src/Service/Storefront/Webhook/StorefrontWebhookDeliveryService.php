<?php

namespace App\Service\Storefront\Webhook;

use App\Entity\StorefrontIntegration;
use App\Repository\StorefrontIntegrationRepository;
use App\Repository\StorefrontOutboxEventRepository;
use App\Service\Catalog\PublicIdGenerator;
use App\Service\ExternalApi\ExternalApiRequestContext;
use App\Service\ExternalApi\ExternalApiRequestRecorder;
use App\Service\Observability\SentryBreadcrumbRecorder;
use App\Service\Storefront\Catalog\CursorCodec;
use App\Service\Storefront\Catalog\StorefrontCatalogFormatter;
use App\Service\Storefront\StorefrontSecretCipher;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Delivers the coalesced "changes available" webhook signal for one integration: when the
 * outbox has advanced past the last delivered cursor, it POSTs a signed JSON ping carrying
 * the latest cursor. The client then pulls /catalog/changes. Each attempt is journaled and
 * the per-integration delivery state advances or backs off.
 */
final class StorefrontWebhookDeliveryService
{
	public const RESULT_DELIVERED = 'delivered';
	public const RESULT_FAILED = 'failed';
	public const RESULT_NOTHING = 'nothing';

	private const TIMEOUT_SECONDS = 15;
	private const MAX_BACKOFF_SECONDS = 3600;
	private const INTEGRATION = 'storefront_webhook';

	public function __construct(
		// Default HTTP client (no retry): this service owns HMAC + backoff + claim-lease retry,
		// and the dynamic per-integration webhook URL cannot be base_uri-scoped.
		private readonly HttpClientInterface $httpClient,
		private readonly StorefrontOutboxEventRepository $outboxEvents,
		private readonly StorefrontIntegrationRepository $integrations,
		private readonly StorefrontSecretCipher $secretCipher,
		private readonly StorefrontWebhookSigner $signer,
		private readonly CursorCodec $cursorCodec,
		private readonly PublicIdGenerator $publicIds,
		private readonly ExternalApiRequestRecorder $requestRecorder,
		private readonly LoggerInterface $storefrontLogger,
		private readonly SentryBreadcrumbRecorder $breadcrumbRecorder,
	) {
	}

	public function deliver(StorefrontIntegration $integration, ?DateTimeImmutable $now = null): string
	{
		$now ??= new DateTimeImmutable();
		$store = $integration->getStore();
		$id = (int) $integration->getId();

		if ($store === null || $integration->getWebhookUrl() === null) {
			return self::RESULT_NOTHING;
		}

		$maxSeq = $this->outboxEvents->maxSequenceForStore($store) ?? 0;
		if ($maxSeq <= $integration->getWebhookDeliveredSeq()) {
			// Nothing new — release the claim lease and reset backoff.
			$this->integrations->markWebhookDelivered($id, $integration->getWebhookDeliveredSeq(), $now);

			return self::RESULT_NOTHING;
		}

		$eventId = $this->publicIds->generate();
		$timestamp = (string) $now->getTimestamp();
		$payload = json_encode([
			'id' => $eventId,
			'type' => 'catalog.changed',
			'store' => $store->getPublicId(),
			'latestCursor' => $this->cursorCodec->encode(['seq' => $maxSeq]),
			'occurredAt' => StorefrontCatalogFormatter::utc($now),
		], JSON_THROW_ON_ERROR);

		$secret = $this->secretCipher->decrypt($integration->getWebhookSecret());
		$attempt = $integration->getWebhookFailedAttempts() + 1;

		if ($secret === null) {
			$this->fail($integration, $attempt, $now, 'Webhook secret could not be decrypted.');

			return self::RESULT_FAILED;
		}

		$headers = [
			'Content-Type' => 'application/json',
			'X-Storefront-Event-Id' => $eventId,
			'X-Storefront-Timestamp' => $timestamp,
			'X-Storefront-Delivery-Attempt' => (string) $attempt,
			'X-Storefront-Signature' => 'sha256=' . $this->signer->sign($payload, $timestamp, $secret),
		];

		$startedAt = microtime(true);
		try {
			$response = $this->httpClient->request('POST', $integration->getWebhookUrl(), [
				'headers' => $headers,
				'body' => $payload,
				'timeout' => self::TIMEOUT_SECONDS,
			]);
			$statusCode = $response->getStatusCode();
			$responseBody = $response->getContent(false);
			$responseHeaders = $response->getHeaders(false);
			$durationMs = (int) round((microtime(true) - $startedAt) * 1000);

			$this->journal($integration, $headers, $payload, $statusCode, $responseHeaders, $responseBody, $durationMs, null);

			if ($statusCode >= 200 && $statusCode < 300) {
				$this->integrations->markWebhookDelivered($id, $maxSeq, $now);

				return self::RESULT_DELIVERED;
			}

			$this->fail($integration, $attempt, $now, sprintf('Webhook returned HTTP %d.', $statusCode));

			return self::RESULT_FAILED;
		} catch (Throwable $exception) {
			$durationMs = (int) round((microtime(true) - $startedAt) * 1000);
			$this->journal($integration, $headers, $payload, null, null, null, $durationMs, $exception);
			$this->fail($integration, $attempt, $now, $exception->getMessage());

			return self::RESULT_FAILED;
		}
	}

	private function fail(StorefrontIntegration $integration, int $attempt, DateTimeImmutable $now, string $error): void
	{
		$delay = min(60 * (2 ** ($attempt - 1)), self::MAX_BACKOFF_SECONDS);
		$nextAttemptAt = $now->modify("+{$delay} seconds");
		$this->integrations->markWebhookFailed((int) $integration->getId(), $attempt, $nextAttemptAt, $error);

		// Operational signal for the storefront log stream; the full attempt is also journaled
		// to ExternalApiRequestLog. No secret/PII: only the integration public id and outcome.
		$this->storefrontLogger->warning('Storefront webhook delivery failed', [
			'event' => 'webhook.delivery_failed',
			'integration' => $integration->getPublicId(),
			'store' => $integration->getStore()?->getPublicId(),
			'attempt' => $attempt,
			'nextAttemptAt' => StorefrontCatalogFormatter::utc($nextAttemptAt),
			'error' => $error,
		]);

		$this->breadcrumbRecorder->record('job', 'Webhook delivery failed', [
			'integration' => $integration->getPublicId(),
			'attempt' => $attempt,
			'nextAttemptAt' => StorefrontCatalogFormatter::utc($nextAttemptAt),
		], 'warning');
	}

	/**
	 * @param array<string, string> $requestHeaders
	 * @param array<string, mixed>|null $responseHeaders
	 */
	private function journal(
		StorefrontIntegration $integration,
		array $requestHeaders,
		string $requestBody,
		?int $statusCode,
		?array $responseHeaders,
		?string $responseBody,
		int $durationMs,
		?Throwable $exception,
	): void {
		try {
			$this->requestRecorder->record(
				integration: self::INTEGRATION,
				endpoint: (string) $integration->getWebhookUrl(),
				httpMethod: 'POST',
				apiMethod: 'catalog.changed',
				httpStatusCode: $statusCode,
				durationMs: $durationMs,
				requestHeaders: $requestHeaders,
				requestBody: $requestBody,
				requestContentType: 'application/json',
				responseHeaders: $responseHeaders,
				responseBody: $responseBody,
				exception: $exception,
				context: new ExternalApiRequestContext(
					store: $integration->getStore(),
					relatedEntityType: 'storefront_integration',
					relatedEntityId: $integration->getId(),
					relatedEntityLabel: $integration->getName(),
				),
			);
		} catch (Throwable) {
			// Journaling must never break delivery.
		}
	}
}
