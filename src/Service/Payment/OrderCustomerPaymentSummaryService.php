<?php

namespace App\Service\Payment;

use App\Entity\Order;
use App\Entity\OrderStatus;

class OrderCustomerPaymentSummaryService
{
	private const int MONEY_SCALE = 4;
	private const int RATE_SCALE = 8;

	public function __construct(private readonly OrderPaymentBalance $balance)
	{
	}

	public function summarize(Order $order): OrderCustomerPaymentSummary
	{
		$currencyCode = $order->getCurrency()?->getCode() ?? '';
		$baseCurrencyCode = $order->getStore()?->getBaseCurrency()?->getCode() ?? $currencyCode;
		$exchangeRate = $order->getExchangeRateToBase() ?: '1.00000000';
		$showCodFee = $order->isCodEnabled();
		['total' => $goodsTotal, 'totalBase' => $goodsTotalBase] = $this->balance->goodsTotals($order);
		$deliveryCost = $this->money($order->getDeliveryCost());
		$codFee = $showCodFee ? $this->money($order->getCodFee()) : '0.0000';
		$paidAmountBase = $this->money($order->getPaidAmountBase());
		$deliveryCostBase = $this->multiplyMoneyByRate($deliveryCost, $exchangeRate);
		$codFeeBase = $showCodFee ? $this->multiplyMoneyByRate($codFee, $exchangeRate) : '0.0000';
		$hasPostedReturns = $this->balance->hasPostedReturns($order);
		$customerTotal = $hasPostedReturns ? $goodsTotal : $this->addMoney($goodsTotal, $deliveryCost, $codFee);
		$customerTotalBase = $hasPostedReturns ? $goodsTotalBase : $this->addMoney($goodsTotalBase, $deliveryCostBase, $codFeeBase);
		if ($hasPostedReturns && $order->getStatus() === OrderStatus::CANCELED) {
			$customerTotal = $customerTotalBase = '0.0000';
		}
		$paidAmount = $this->documentAmountFromBase($paidAmountBase, $exchangeRate);
		$customerBalanceBase = $this->subtractMoneyFloor($customerTotalBase, $paidAmountBase);

		return new OrderCustomerPaymentSummary(
			goodsTotal: $goodsTotal,
			goodsTotalBase: $goodsTotalBase,
			deliveryCost: $deliveryCost,
			deliveryCostBase: $deliveryCostBase,
			codFee: $codFee,
			codFeeBase: $codFeeBase,
			customerTotal: $customerTotal,
			customerTotalBase: $customerTotalBase,
			paidAmount: $paidAmount,
			paidAmountBase: $paidAmountBase,
			customerBalance: $hasPostedReturns
				? $this->documentAmountFromBase($customerBalanceBase, $exchangeRate)
				: $this->subtractMoneyFloor($customerTotal, $paidAmount),
			customerBalanceBase: $customerBalanceBase,
			currencyCode: $currencyCode,
			baseCurrencyCode: $baseCurrencyCode,
			exchangeRate: $exchangeRate,
			showBaseCurrencyRows: $currencyCode !== $baseCurrencyCode || !$this->isOneRate($exchangeRate),
			showCodFee: $showCodFee,
			showDiscount: $this->moneyInt($order->getDiscountAmount()) > 0,
			hasPostedReturns: $hasPostedReturns,
			refundAvailable: $hasPostedReturns ? $this->documentAmountFromBase($this->balance->refundActionBase($order), $exchangeRate) : '0.0000',
		);
	}

	private function money(mixed $value): string
	{
		return $this->intToDecimal($this->moneyInt($value), self::MONEY_SCALE);
	}

	private function addMoney(string ...$values): string
	{
		$total = 0;
		foreach ($values as $value) {
			$total += $this->moneyInt($value);
		}

		return $this->intToDecimal($total, self::MONEY_SCALE);
	}

	private function subtractMoneyFloor(string $left, string $right): string
	{
		return $this->intToDecimal(max(0, $this->moneyInt($left) - $this->moneyInt($right)), self::MONEY_SCALE);
	}

	private function documentAmountFromBase(string $amountBase, string $exchangeRate): string
	{
		$rate = $this->decimalToInt($exchangeRate, self::RATE_SCALE);
		if ($rate <= 0) {
			return '0.0000';
		}

		if ($rate === 10 ** self::RATE_SCALE) {
			return $this->money($amountBase);
		}

		$amount = $this->moneyInt($amountBase);
		$numerator = ((string) $amount) . str_repeat('0', self::RATE_SCALE);

		return $this->intToDecimal($this->dividePositiveIntegerStringByIntHalfUp($numerator, $rate), self::MONEY_SCALE);
	}

	private function multiplyMoneyByRate(string $amount, string $exchangeRate): string
	{
		$amountInt = $this->moneyInt($amount);
		$rateInt = $this->decimalToInt($exchangeRate, self::RATE_SCALE);
		if ($amountInt <= 0 || $rateInt <= 0) {
			return '0.0000';
		}

		$product = $this->multiplyPositiveIntegerStrings((string) $amountInt, (string) $rateInt);

		return $this->intToDecimal($this->dividePositiveIntegerStringByIntHalfUp($product, 10 ** self::RATE_SCALE), self::MONEY_SCALE);
	}

	private function moneyInt(mixed $value): int
	{
		return $this->decimalToInt($value, self::MONEY_SCALE);
	}

	private function isOneRate(string $exchangeRate): bool
	{
		return $this->decimalToInt($exchangeRate, self::RATE_SCALE) === 10 ** self::RATE_SCALE;
	}

	private function decimalToInt(mixed $value, int $scale): int
	{
		$normalized = str_replace([' ', ','], ['', '.'], trim((string) ($value ?? '')));
		if ($normalized === '') {
			return 0;
		}

		$negative = str_starts_with($normalized, '-');
		$normalized = ltrim($normalized, '+-');
		[$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');
		$whole = preg_replace('/\D/', '', $whole) ?: '0';
		$fraction = preg_replace('/\D/', '', $fraction) ?: '';
		$roundDigit = strlen($fraction) > $scale ? (int) $fraction[$scale] : 0;
		$fraction = str_pad(substr($fraction, 0, $scale), $scale, '0');
		$result = (int) $whole * (10 ** $scale) + (int) $fraction;

		if ($roundDigit >= 5) {
			$result++;
		}

		return $negative ? -$result : $result;
	}

	private function intToDecimal(int $value, int $scale): string
	{
		$negative = $value < 0;
		$value = abs($value);
		$factor = 10 ** $scale;
		$whole = intdiv($value, $factor);
		$fraction = str_pad((string) ($value % $factor), $scale, '0', STR_PAD_LEFT);

		return ($negative ? '-' : '') . $whole . '.' . $fraction;
	}

	private function multiplyPositiveIntegerStrings(string $left, string $right): string
	{
		$left = ltrim($left, '0');
		$right = ltrim($right, '0');
		if ($left === '' || $right === '') {
			return '0';
		}

		$result = array_fill(0, strlen($left) + strlen($right), 0);
		for ($i = strlen($left) - 1; $i >= 0; $i--) {
			for ($j = strlen($right) - 1; $j >= 0; $j--) {
				$position = $i + $j + 1;
				$sum = $result[$position] + ((int) $left[$i] * (int) $right[$j]);
				$result[$position] = $sum % 10;
				$result[$position - 1] += intdiv($sum, 10);
			}
		}

		return ltrim(implode('', $result), '0') ?: '0';
	}

	private function dividePositiveIntegerStringByIntHalfUp(string $numerator, int $denominator): int
	{
		if ($denominator <= 0) {
			return 0;
		}

		$numerator = ltrim($numerator, '0') ?: '0';
		$quotient = '';
		$remainder = 0;

		for ($i = 0, $length = strlen($numerator); $i < $length; $i++) {
			$value = $remainder * 10 + (int) $numerator[$i];
			$digit = intdiv($value, $denominator);
			$remainder = $value % $denominator;
			if ($quotient !== '' || $digit !== 0) {
				$quotient .= (string) $digit;
			}
		}

		$quotient = $quotient === '' ? '0' : $quotient;
		if ($remainder * 2 >= $denominator) {
			$quotient = $this->incrementPositiveIntegerString($quotient);
		}

		return (int) $quotient;
	}

	private function incrementPositiveIntegerString(string $value): string
	{
		$digits = str_split($value);
		for ($i = count($digits) - 1; $i >= 0; $i--) {
			if ($digits[$i] !== '9') {
				$digits[$i] = (string) ((int) $digits[$i] + 1);

				return implode('', $digits);
			}

			$digits[$i] = '0';
		}

		return '1' . implode('', $digits);
	}
}
