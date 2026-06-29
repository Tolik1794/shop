<?php

namespace App\Tests\Service\Money;

use App\Service\Money\MoneyCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyCalculatorTest extends TestCase
{
	private MoneyCalculator $calc;

	protected function setUp(): void
	{
		$this->calc = new MoneyCalculator();
	}

	// ─── round (half-up / half away from zero) ───────────────────────────────────

	#[DataProvider('roundProvider')]
	public function testRound(string $value, int $scale, string $expected): void
	{
		self::assertSame($expected, $this->calc->round($value, $scale));
	}

	public static function roundProvider(): array
	{
		return [
			'half rounds up'          => ['1.23455', 4, '1.2346'],
			'below half rounds down'  => ['1.23454', 4, '1.2345'],
			'exact stays'             => ['1.2345', 4, '1.2345'],
			'half up at scale 2'      => ['1.005', 2, '1.01'],
			'below half at scale 2'   => ['1.004', 2, '1.00'],
			'negative half away'      => ['-1.23455', 4, '-1.2346'],
			'negative below half'     => ['-1.23454', 4, '-1.2345'],
			'zero'                    => ['0', 4, '0.0000'],
			'integer to scale'        => ['42', 4, '42.0000'],
			'long fraction truncates' => ['66.66666666', 4, '66.6667'],
		];
	}

	public function testMoneyRoundsToFourDecimals(): void
	{
		self::assertSame('18.7500', $this->calc->money($this->calc->mul('12.5', '1.5')));
		self::assertSame('0.3000', $this->calc->money($this->calc->add('0.1', '0.2')));
	}

	// ─── mul / div / add / sub (raw, full precision) ─────────────────────────────

	public function testMultiplyIsExact(): void
	{
		// money(4) × rate(8): float would drift; bcmath stays exact before the single round.
		self::assertSame('124.5060', $this->calc->money($this->calc->mul('118.5771428571', '1.05')));
		self::assertSame('1979.6070', $this->calc->money($this->calc->mul('1850.10', '1.07')));
	}

	public function testDivideRoundsHalfUp(): void
	{
		self::assertSame('33.3333', $this->calc->money($this->calc->div('100', '3')));
		self::assertSame('66.6667', $this->calc->money($this->calc->div('100', '1.5')));
	}

	public function testDivideByZeroReturnsZero(): void
	{
		self::assertSame('0', $this->calc->div('100', '0'));
		self::assertSame('0.0000', $this->calc->money($this->calc->div('100', '0')));
	}

	public function testAddAndSub(): void
	{
		self::assertSame('6.0000', $this->calc->money($this->calc->add('1.0001', '2.0002', '2.9997')));
		self::assertSame('0.5000', $this->calc->money($this->calc->sub('1.7500', '1.2500')));
		self::assertSame('-0.5000', $this->calc->money($this->calc->sub('1.0000', '1.5000')));
	}

	public function testPercentOf(): void
	{
		self::assertSame('50.0000', $this->calc->money($this->calc->percentOf('1000', '5')));
		self::assertSame('50.00', $this->calc->round($this->calc->percentOf('1000', '5'), 2));
		self::assertSame('1234.5600', $this->calc->money($this->calc->percentOf('100000', '1.23456')));
	}

	// ─── comparisons / clamps ────────────────────────────────────────────────────

	public function testCompareAndIsPositive(): void
	{
		self::assertSame(1, $this->calc->compare('1.0001', '1.0000'));
		self::assertSame(-1, $this->calc->compare('1.0000', '1.0001'));
		self::assertSame(0, $this->calc->compare('1.00', '1.0000'));
		self::assertTrue($this->calc->isPositive('0.0001'));
		self::assertFalse($this->calc->isPositive('0'));
		self::assertFalse($this->calc->isPositive('-0.0001'));
	}

	public function testAtLeastZeroAndMin(): void
	{
		self::assertSame('5.5', $this->calc->atLeastZero('5.5'));
		self::assertSame('0', $this->calc->atLeastZero('-5.5'));
		self::assertSame('1.25', $this->calc->min('1.25', '9.99'));
		self::assertSame('1.25', $this->calc->min('9.99', '1.25'));
	}

	// ─── normalize ───────────────────────────────────────────────────────────────

	#[DataProvider('normalizeProvider')]
	public function testNormalize(mixed $input, string $expected): void
	{
		self::assertSame($expected, $this->calc->normalize($input));
	}

	public static function normalizeProvider(): array
	{
		return [
			'comma decimal'   => ['1234,56', '1234.56'],
			'spaced thousands'=> [' 1 234.56 ', '1234.56'],
			'plain string'    => ['10.5000', '10.5000'],
			'negative'        => ['-5', '-5'],
			'empty'           => ['', '0'],
			'null'            => [null, '0'],
			'non-numeric'     => ['abc', '0'],
			'scientific'      => ['1e5', '0'],
		];
	}
}
