<?php

namespace App\Service\Tax;

use App\Entity\Currency;
use App\Entity\NbuExchangeRate;
use App\Repository\NbuExchangeRateRepository;
use App\Service\ExternalApi\ExternalApiRequestRecorder;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

/**
 * Pulls official NBU exchange rates (to UAH) for all non-UAH currencies
 * configured in the project and stores them in nbu_exchange_rate.
 * Upserts are idempotent: re-running the sync for the same date updates rates in place.
 */
class NbuRateSyncService
{
	private const string API_URL = 'https://bank.gov.ua/NBUStatService/v1/statdirectory/exchange';

	public function __construct(
		#[Autowire(service: 'nbu.client')]
		private readonly HttpClientInterface $httpClient,
		private readonly EntityManagerInterface $entityManager,
		private readonly NbuExchangeRateRepository $nbuExchangeRateRepository,
		private readonly ExternalApiRequestRecorder $requestRecorder,
	)
	{
	}

	/**
	 * @return array{date: string, saved: list<array{currency: string, rate: string}>, missing: list<string>}
	 */
	public function sync(DateTimeImmutable $date): array
	{
		$date = $date->setTime(0, 0);
		$apiRates = $this->fetchRates($date);

		$saved = [];
		$missing = [];

		foreach ($this->targetCurrencies() as $currency) {
			$code = $currency->getCode();
			if (!isset($apiRates[$code])) {
				$missing[] = $code;
				continue;
			}

			$rate = $this->nbuExchangeRateRepository->findOneBy([
				'currency' => $currency,
				'date' => $date,
			]) ?? (new NbuExchangeRate())
				->setCurrency($currency)
				->setDate($date);

			$rate
				->setRate($apiRates[$code])
				->setSource('nbu_api');

			$this->entityManager->persist($rate);
			$saved[] = ['currency' => $code, 'rate' => $apiRates[$code]];
		}

		$this->entityManager->flush();

		return [
			'date' => $date->format('Y-m-d'),
			'saved' => $saved,
			'missing' => $missing,
		];
	}

	/**
	 * @return array<string, string> currency code => rate to UAH (decimal string, 8 digits scale)
	 */
	private function fetchRates(DateTimeImmutable $date): array
	{
		$query = [
			'date' => $date->format('Ymd'),
			'json' => '',
		];
		$startedAt = microtime(true);
		$statusCode = null;
		$responseHeaders = [];
		$responseBody = null;
		$exception = null;

		try {
			$response = $this->httpClient->request('GET', self::API_URL, ['query' => $query]);
			$statusCode = $response->getStatusCode();
			$responseHeaders = $response->getHeaders(false);
			$responseBody = $response->getContent(false);
			$payload = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
		} catch (Throwable $throwable) {
			$exception = $throwable;
			throw $throwable;
		} finally {
			$this->recordRequest($query, $statusCode, $startedAt, $responseHeaders, $responseBody, $exception, $date);
		}

		if (!is_array($payload)) {
			throw new RuntimeException(sprintf('NBU API returned invalid rates payload for %s.', $date->format('Y-m-d')));
		}

		$rates = [];

		foreach ($payload as $row) {
			if (!is_array($row) || !isset($row['cc'], $row['rate'])) {
				continue;
			}

			$rates[(string) $row['cc']] = number_format((float) $row['rate'], 8, '.', '');
		}

		if ($rates === []) {
			throw new RuntimeException(sprintf('NBU API returned no rates for %s.', $date->format('Y-m-d')));
		}

		return $rates;
	}

	/**
	 * @param array<string, list<string>|string> $headers
	 */
	private function contentType(array $headers): ?string
	{
		$value = $headers['content-type'] ?? $headers['Content-Type'] ?? null;
		if (is_array($value)) {
			return $value[0] ?? null;
		}

		return is_string($value) ? $value : null;
	}

	/**
	 * @param array<string, mixed> $query
	 * @param array<string, list<string>|string> $responseHeaders
	 */
	private function recordRequest(array $query, ?int $statusCode, float $startedAt, array $responseHeaders, ?string $responseBody, ?Throwable $exception, DateTimeImmutable $date): void
	{
		try {
			$this->requestRecorder->record(
				integration: 'nbu',
				endpoint: self::API_URL,
				httpMethod: 'GET',
				apiMethod: 'exchange',
				httpStatusCode: $statusCode,
				durationMs: (int) round((microtime(true) - $startedAt) * 1000),
				requestQuery: $query,
				responseHeaders: $responseHeaders,
				responseBody: $responseBody,
				responseContentType: $this->contentType($responseHeaders),
				exception: $exception,
				metadata: ['date' => $date->format('Y-m-d')],
			);
		} catch (Throwable) {
			// Request history is diagnostic only and must not break exchange-rate sync.
		}
	}

	/**
	 * @return Currency[]
	 */
	private function targetCurrencies(): array
	{
		return array_values(array_filter(
			$this->entityManager->getRepository(Currency::class)->findAll(),
			static fn (Currency $currency): bool => $currency->getCode() !== 'UAH'
		));
	}
}
