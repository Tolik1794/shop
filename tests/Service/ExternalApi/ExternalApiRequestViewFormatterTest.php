<?php

namespace App\Tests\Service\ExternalApi;

use App\Entity\ExternalApiRequestLog;
use App\Service\ExternalApi\ExternalApiRequestViewFormatter;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class ExternalApiRequestViewFormatterTest extends TestCase
{
	public function testFormatsKnownMethodAndShortensTtn(): void
	{
		$formatter = new ExternalApiRequestViewFormatter($this->translator());
		$log = (new ExternalApiRequestLog())
			->setIntegration('nova_poshta')
			->setEndpoint('https://api.novaposhta.ua/v2.0/json/')
			->setApiMethod('InternetDocument/delete')
			->setHttpMethod('POST')
			->setRelatedEntityType('shipping_declaration')
			->setRelatedEntityLabel('TTN 20451467377396');

		$result = $formatter->format($log);

		self::assertSame('InternetDocument/delete', $result['method']);
		self::assertSame('Delete TTN', $result['methodDescription']);
		self::assertSame('TTN 204514...7396', $result['relatedCompact']);
		self::assertSame('TTN 20451467377396', $result['relatedFull']);
	}

	public function testUsesOrderNumberForPendingDeclarationAndFallsBackForUnknownMethod(): void
	{
		$formatter = new ExternalApiRequestViewFormatter($this->translator());
		$log = (new ExternalApiRequestLog())
			->setIntegration('custom')
			->setEndpoint('https://example.test/api')
			->setApiMethod('Custom/doWork')
			->setHttpMethod('POST')
			->setRelatedEntityType('shipping_declaration')
			->setRelatedEntityLabel('Declaration #3')
			->setMetadata(['order_number' => 'SO-6-000003']);

		$result = $formatter->format($log);

		self::assertSame('Custom/doWork', $result['method']);
		self::assertNull($result['methodDescription']);
		self::assertSame('Order SO-6-000003', $result['relatedCompact']);
		self::assertSame('Declaration #3 · Order SO-6-000003', $result['relatedFull']);
	}

	private function translator(): TranslatorInterface
	{
		$translator = $this->createMock(TranslatorInterface::class);
		$translator
			->method('trans')
			->willReturnCallback(static function (string $id, array $parameters = []): string {
				$messages = [
					'external_api_request.method_description.delete_declaration' => 'Delete TTN',
					'external_api_request.related.ttn' => 'TTN %number%',
					'external_api_request.related.order' => 'Order %number%',
				];

				return strtr($messages[$id] ?? $id, $parameters);
			});

		return $translator;
	}
}
