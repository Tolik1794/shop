<?php

namespace App\Tests\Service\Catalog;

use App\Service\Catalog\PublicIdGenerator;
use PHPUnit\Framework\TestCase;

class PublicIdGeneratorTest extends TestCase
{
	public function testGeneratesThirtyTwoHexCharacters(): void
	{
		$publicId = (new PublicIdGenerator())->generate();

		self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $publicId);
	}

	public function testGeneratesDistinctValues(): void
	{
		$generator = new PublicIdGenerator();

		self::assertNotSame($generator->generate(), $generator->generate());
	}
}
