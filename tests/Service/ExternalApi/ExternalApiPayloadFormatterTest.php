<?php

namespace App\Tests\Service\ExternalApi;

use App\Service\ExternalApi\ExternalApiPayloadFormatter;
use PHPUnit\Framework\TestCase;

class ExternalApiPayloadFormatterTest extends TestCase
{
	public function testFormatsJsonAndXmlButLeavesHtmlAsText(): void
	{
		$formatter = new ExternalApiPayloadFormatter();

		self::assertSame("json", $formatter->detectFormat('application/json', '{"ok":true}'));
		self::assertStringContainsString("\n", $formatter->format('{"ok":true}', 'json'));

		self::assertSame('xml', $formatter->detectFormat('application/xml', '<root><ok>1</ok></root>'));
		self::assertStringContainsString("\n", $formatter->format('<root><ok>1</ok></root>', 'xml'));

		$html = '<script>alert(1)</script>';
		self::assertSame('html', $formatter->detectFormat('text/html', $html));
		self::assertSame($html, $formatter->format($html, 'html'));
	}

	public function testPreviewCollapsesLongBody(): void
	{
		$formatter = new ExternalApiPayloadFormatter();

		self::assertSame('hello world', $formatter->preview("hello\n  world"));
		self::assertStringStartsWith('abcdefghi', $formatter->preview('abcdefghijklmnop', 10));
		self::assertSame(10, mb_strlen($formatter->preview('abcdefghijklmnop', 10)));
	}
}
