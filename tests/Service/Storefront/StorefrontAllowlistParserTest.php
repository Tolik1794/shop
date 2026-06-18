<?php

namespace App\Tests\Service\Storefront;

use App\Service\Storefront\StorefrontAllowlistParser;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StorefrontAllowlistParserTest extends TestCase
{
	public function testParsesAndDeduplicatesIpsAndOrigins(): void
	{
		$parser = new StorefrontAllowlistParser();

		self::assertSame(
			['127.0.0.1', '10.0.0.0/8', '2001:db8::/32'],
			$parser->parseIps("127.0.0.1\n10.0.0.0/8\n127.0.0.1\n2001:db8::/32"),
		);
		self::assertSame(
			['https://shop.example.com', 'http://localhost:3000'],
			$parser->parseOrigins("https://shop.example.com\nhttp://localhost:3000"),
		);
	}

	#[DataProvider('invalidIpProvider')]
	public function testRejectsInvalidIpOrCidr(string $value): void
	{
		$this->expectException(InvalidArgumentException::class);
		(new StorefrontAllowlistParser())->parseIps($value);
	}

	public static function invalidIpProvider(): iterable
	{
		yield ['10.0.0.0/33'];
		yield ['not-an-ip'];
		yield ['2001:db8::/129'];
	}

	#[DataProvider('invalidOriginProvider')]
	public function testRejectsInvalidOrigin(string $value): void
	{
		$this->expectException(InvalidArgumentException::class);
		(new StorefrontAllowlistParser())->parseOrigins($value);
	}

	public static function invalidOriginProvider(): iterable
	{
		yield ['ftp://shop.example.com'];
		yield ['https://shop.example.com/path'];
		yield ['https://user:pass@shop.example.com'];
	}
}
