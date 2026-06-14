<?php

namespace App\Service\Delivery\Provider\NovaPoshta;

use SensitiveParameter;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Thin HTTP wrapper around the Nova Poshta JSON API (v2.0 over the v3.0 endpoint).
 * Mirrors the outbound-integration style of NbuRateSyncService.
 */
class NovaPoshtaApiClient
{
	private const string API_URL = 'https://api.novaposhta.ua/v3.0/json/';

	public function __construct(private readonly HttpClientInterface $httpClient)
	{
	}

	/**
	 * Performs a Nova Poshta API call and returns the decoded response.
	 *
	 * @param array<string, mixed> $properties
	 *
	 * @return array<string, mixed>
	 */
	public function call(#[SensitiveParameter] string $apiKey, string $model, string $method, array $properties): array
	{
		$response = $this->httpClient->request('POST', self::API_URL, [
			'json' => [
				'apiKey' => $apiKey,
				'modelName' => $model,
				'calledMethod' => $method,
				// Cast to object so an empty property bag serializes as {} not [].
				'methodProperties' => (object) $properties,
			],
			'timeout' => 20,
		]);

		// Nova Poshta returns HTTP 200 with a success flag; do not throw on status.
		return $response->toArray(false);
	}
}
