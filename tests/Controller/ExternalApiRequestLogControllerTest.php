<?php

namespace App\Tests\Controller;

use App\Entity\Currency;
use App\Entity\ExternalApiRequestLog;
use App\Entity\Store;
use App\Entity\User\RoleEnum;
use App\Entity\User\User;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ExternalApiRequestLogControllerTest extends WebTestCase
{
	private KernelBrowser $client;
	private EntityManagerInterface $entityManager;

	protected function setUp(): void
	{
		$this->client = static::createClient();
		$this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

		if (!$this->entityManager->getConnection()->createSchemaManager()->tablesExist(['external_api_request_log'])) {
			self::markTestSkipped('The test database has not applied the external API request log migration yet.');
		}
	}

	public function testIndexRendersCompactListAndTabbedRedactedDetails(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$endpoint = 'https://example.test/private-endpoint-' . uniqid();
		$requestMarker = 'request-marker-' . uniqid();
		$responseMarker = 'response-marker-' . uniqid();
		$secret = 'secret-token-' . uniqid();

		$this->persistLog(
			$store,
			'InternetDocument/delete',
			success: true,
			durationMs: 107,
			endpoint: $endpoint,
			requestBody: json_encode(['token' => $secret, 'marker' => $requestMarker], JSON_THROW_ON_ERROR),
			responseBody: json_encode(['marker' => $responseMarker], JSON_THROW_ON_ERROR),
			relatedLabel: 'TTN 20451467377396',
		);

		$this->client->request('GET', sprintf('/admin/store/%d/external-api-request/', $store->getId()));

		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('.external-api-request-table', 'InternetDocument/delete');
		self::assertSelectorTextContains('.external-api-request-table', 'TTN 204514...7396');
		self::assertSelectorTextNotContains('.external-api-request-table', $endpoint);
		self::assertSelectorTextNotContains('.external-api-request-table', $requestMarker);
		self::assertSelectorTextNotContains('.external-api-request-table', $responseMarker);
		self::assertSelectorTextContains('.external-api-request-detail', $endpoint);
		self::assertSelectorTextContains('.external-api-request-detail', '[masked]');
		self::assertSelectorTextNotContains('.external-api-request-detail', $secret);
		self::assertSelectorExists('.external-api-request-detail > .tab.tab-card');
		self::assertSelectorCount(4, '.external-api-request-detail .nav-tabs .nav-link');
		self::assertSelectorExists('.external-api-request-detail .nav-tabs .fa-file-contract');
		self::assertSelectorExists('.external-api-request-detail .nav-tabs .fa-arrow-up-from-bracket');
		self::assertSelectorExists('.external-api-request-detail .nav-tabs .fa-arrow-down-to-bracket');
		self::assertSelectorExists('.external-api-request-detail .nav-tabs .fa-code');
		self::assertSelectorExists('.external-api-request-detail details.external-api-request-collapsible');
		self::assertSelectorExists('.external-api-request-list__related[title="TTN 20451467377396"]');
	}

	public function testQuickFiltersApplyAlongsideApiMethodFilter(): void
	{
		$this->client->loginUser($this->createSuperAdmin());
		$store = $this->persistStore();
		$methodPrefix = 'QuickFilter/' . uniqid();

		$this->persistLog($store, $methodPrefix . '/error', success: false, durationMs: 100);
		$this->persistLog($store, $methodPrefix . '/slow-today', success: true, durationMs: 2501);
		$this->persistLog(
			$store,
			$methodPrefix . '/slow-old',
			success: true,
			durationMs: 3000,
			occurredAt: new DateTimeImmutable('yesterday 12:00'),
		);

		$this->requestFiltered($store, $methodPrefix, 'error');
		self::assertSelectorCount(1, '.external-api-request-table tbody tr');
		self::assertSelectorTextContains('.external-api-request-table', $methodPrefix . '/error');

		$this->requestFiltered($store, $methodPrefix, 'slow');
		self::assertSelectorCount(2, '.external-api-request-table tbody tr');

		$this->requestFiltered($store, $methodPrefix, 'today');
		self::assertSelectorCount(2, '.external-api-request-table tbody tr');
	}

	private function requestFiltered(Store $store, string $apiMethod, string $quick): void
	{
		$this->client->request('GET', sprintf('/admin/store/%d/external-api-request/', $store->getId()), [
			'external_api_request_log_filter' => [
				'apiMethod' => $apiMethod,
				'quick' => $quick,
			],
		]);

		self::assertResponseIsSuccessful();
	}

	private function persistLog(
		Store $store,
		string $apiMethod,
		bool $success,
		int $durationMs,
		string $endpoint = 'https://example.test/api',
		?string $requestBody = null,
		?string $responseBody = null,
		?string $relatedLabel = null,
		?DateTimeImmutable $occurredAt = null,
	): ExternalApiRequestLog
	{
		$log = (new ExternalApiRequestLog())
			->setStore($store)
			->setOccurredAt($occurredAt ?? new DateTimeImmutable())
			->setIntegration('nova_poshta')
			->setEndpoint($endpoint)
			->setApiMethod($apiMethod)
			->setHttpMethod('POST')
			->setHttpStatusCode($success ? 200 : 500)
			->setSuccess($success)
			->setDurationMs($durationMs)
			->setRequestBody($requestBody)
			->setRequestBodyFormat($requestBody !== null ? 'json' : 'empty')
			->setResponseHeaders(['content-type' => ['application/json']])
			->setResponseBody($responseBody)
			->setResponseBodyFormat($responseBody !== null ? 'json' : 'empty')
			->setRelatedEntityType($relatedLabel !== null ? 'shipping_declaration' : null)
			->setRelatedEntityLabel($relatedLabel);

		$this->entityManager->persist($log);
		$this->entityManager->flush();

		return $log;
	}

	private function createSuperAdmin(): User
	{
		$email = 'external-api-request-admin-' . uniqid() . '@example.com';
		$user = (new User())
			->setEmail($email)
			->setNickname(str_replace(['@', '.'], '-', $email))
			->setFirstName('Admin')
			->setLastName('User')
			->setDateOfBirth(new DateTime('1990-01-01'))
			->setPassword('password')
			->setRoles([RoleEnum::ROLE_SUPER_ADMIN->name]);

		$this->entityManager->persist($user);
		$this->entityManager->flush();

		return $user;
	}

	private function persistStore(): Store
	{
		$slug = 'external-api-request-store-' . uniqid();
		$store = (new Store())
			->setName($slug)
			->setSlug($slug)
			->setPhone('+380000000000')
			->setEmail($slug . '@example.com')
			->setBaseCurrency($this->persistCurrency());

		$this->entityManager->persist($store);
		$this->entityManager->flush();

		return $store;
	}

	private function persistCurrency(): Currency
	{
		$currency = $this->entityManager->getRepository(Currency::class)->find('UAH');
		if ($currency instanceof Currency) {
			return $currency;
		}

		$currency = (new Currency())
			->setCode('UAH')
			->setName('Ukrainian hryvnia')
			->setSymbol('UAH')
			->setDecimalPlaces(2);
		$this->entityManager->persist($currency);
		$this->entityManager->flush();

		return $currency;
	}
}
