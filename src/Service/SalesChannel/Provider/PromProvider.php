<?php

namespace App\Service\SalesChannel\Provider;

use App\Service\SalesChannel\SalesChannelConnectionResult;
use JsonException;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Read-only Prom credential check. Future order and product operations belong to later stages. */
final class PromProvider implements SalesChannelProviderInterface
{
	public const string CODE = 'prom';
	public const string ENDPOINT = 'https://my.prom.ua/api/v1/products/list';

	public function __construct(private readonly HttpClientInterface $httpClient)
	{
	}

	public function getCode(): string
	{
		return self::CODE;
	}

	public function getConnectionEndpoint(): string
	{
		return self::ENDPOINT;
	}

	public function getConnectionQuery(): array
	{
		return ['limit' => 1];
	}

	public function testConnection(#[SensitiveParameter] string $token): SalesChannelConnectionResult
	{
		$started = microtime(true);
		if (trim($token) === '') {
			return new SalesChannelConnectionResult(false, null, 0, 'missing_credentials');
		}
		if (preg_match('/^[!-~]+$/D', $token) !== 1) {
			return new SalesChannelConnectionResult(false, null, 0, 'invalid_credentials');
		}

		$status = null;
		try {
			$response = $this->httpClient->request('GET', self::ENDPOINT, [
				'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
				'query' => $this->getConnectionQuery(),
				'timeout' => 10,
				'max_redirects' => 0,
			]);
			$status = $response->getStatusCode();
			if ($status !== 200) {
				return new SalesChannelConnectionResult(false, $status, self::duration($started), 'http_error');
			}

			$data = json_decode($response->getContent(false), true, 512, JSON_THROW_ON_ERROR);
			if (!is_array($data) || !isset($data['products']) || !is_array($data['products'])) {
				return new SalesChannelConnectionResult(false, $status, self::duration($started), 'invalid_response');
			}

			return new SalesChannelConnectionResult(true, $status, self::duration($started));
		} catch (TransportExceptionInterface) {
			return new SalesChannelConnectionResult(false, $status, self::duration($started), 'transport_error');
		} catch (JsonException) {
			return new SalesChannelConnectionResult(false, $status, self::duration($started), 'invalid_response');
		}
	}

	private static function duration(float $started): int
	{
		return (int) round((microtime(true) - $started) * 1000);
	}
}
