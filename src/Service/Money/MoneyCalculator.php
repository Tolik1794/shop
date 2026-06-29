<?php

namespace App\Service\Money;

/**
 * Exact decimal money arithmetic backed by bcmath.
 *
 * Replaces float arithmetic (which drifted by up to ±0.0001 at rounding edges)
 * across the money/FX calculations. Values flow as decimal strings; rounding is
 * half-up (half away from zero) to match the previous number_format()/round()
 * behaviour without binary-float error.
 *
 * Money is decimal(14,4); FX rates are decimal(18,8). Compose the raw operations
 * (mul/div/add/sub — full {@see SCALE} precision, no rounding) the same way the
 * original float formulas did, then round() once at each boundary where the old
 * code called number_format()/round(). This keeps the exact rounding points.
 */
final class MoneyCalculator
{
	public const int MONEY_SCALE = 4;

	/** Internal compute precision: money(4) × rate(8) = 12 fractional digits, with headroom. */
	public const int SCALE = 16;

	// ─── Raw arithmetic (full precision, no rounding) ────────────────────────────

	public function mul(string $left, string $right): string
	{
		return bcmul($this->normalize($left), $this->normalize($right), self::SCALE);
	}

	/** Returns '0' when the divisor is zero (callers round/guard at the boundary). */
	public function div(string $dividend, string $divisor): string
	{
		$divisor = $this->normalize($divisor);
		if (bccomp($divisor, '0', self::SCALE) === 0) {
			return '0';
		}

		return bcdiv($this->normalize($dividend), $divisor, self::SCALE);
	}

	public function add(string ...$values): string
	{
		$total = '0';
		foreach ($values as $value) {
			$total = bcadd($total, $this->normalize($value), self::SCALE);
		}

		return $total;
	}

	public function sub(string $left, string $right): string
	{
		return bcsub($this->normalize($left), $this->normalize($right), self::SCALE);
	}

	/** base × pct / 100 (raw, full precision). */
	public function percentOf(string $base, string $pct): string
	{
		return $this->div($this->mul($base, $pct), '100');
	}

	// ─── Comparisons / clamps (raw) ──────────────────────────────────────────────

	public function compare(string $left, string $right): int
	{
		return bccomp($this->normalize($left), $this->normalize($right), self::SCALE);
	}

	public function isPositive(string $value): bool
	{
		return $this->compare($value, '0') > 0;
	}

	/** max(0, value), full precision. */
	public function atLeastZero(string $value): string
	{
		return $this->isPositive($value) ? $this->normalize($value) : '0';
	}

	/** The smaller of the two values, full precision. */
	public function min(string $left, string $right): string
	{
		return $this->compare($left, $right) <= 0 ? $this->normalize($left) : $this->normalize($right);
	}

	// ─── Boundary rounding / formatting ──────────────────────────────────────────

	/** Half-up (half away from zero) rounding to a fixed-scale decimal string. */
	public function round(string $value, int $scale = self::MONEY_SCALE): string
	{
		$value = $this->normalize($value);
		$half = '0.' . str_repeat('0', $scale) . '5';

		return bccomp($value, '0', self::SCALE) >= 0
			? bcadd($value, $half, $scale)
			: bcsub($value, $half, $scale);
	}

	/** Round to the money scale (decimal(14,4) string). */
	public function money(string $value): string
	{
		return $this->round($value, self::MONEY_SCALE);
	}

	/**
	 * Normalize an arbitrary money-ish input (entity decimal string, comma decimal,
	 * spaced thousands) into a bcmath-safe decimal string. Non-numeric → '0'.
	 */
	public function normalize(mixed $value): string
	{
		$string = str_replace([' ', ','], ['', '.'], trim((string) ($value ?? '')));
		if ($string === '' || !is_numeric($string) || str_contains($string, 'e') || str_contains($string, 'E')) {
			return '0';
		}

		return $string;
	}
}
