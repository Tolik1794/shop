<?php

namespace App\Service\SalesChannel;

use App\Service\ExternalApi\ExternalApiRequestContext;
use App\Service\ExternalApi\ExternalApiRequestRecorder;
use App\Service\SalesChannel\Provider\SalesChannelProviderRegistry;
use InvalidArgumentException;
use SensitiveParameter;

/** Orchestrates the read-only check and records only safe metadata. */
final class SalesChannelConnectionChecker
{
	public function __construct(
		private readonly SalesChannelProviderRegistry $providers,
		private readonly ExternalApiRequestRecorder $recorder,
	) {
	}

	public function check(string $code, #[SensitiveParameter] string $token, ?ExternalApiRequestContext $context = null): SalesChannelConnectionResult
	{
		$provider = $this->providers->getOrNull($code);
		if ($provider === null) {
			throw new InvalidArgumentException('Unsupported sales channel provider.');
		}

		$result = $provider->testConnection($token);
		if (!in_array($result->errorCode, ['missing_credentials', 'invalid_credentials'], true)) {
			$this->recorder->record(
				integration: $provider->getCode(),
				endpoint: $provider->getConnectionEndpoint(),
				httpMethod: 'GET',
				apiMethod: 'connection_check',
				httpStatusCode: $result->httpStatus,
				durationMs: $result->durationMs,
				requestQuery: $provider->getConnectionQuery(),
				errorMessage: $result->errorCode,
				context: $context,
			);
		}

		return $result;
	}
}
