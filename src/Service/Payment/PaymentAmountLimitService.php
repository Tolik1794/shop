<?php

namespace App\Service\Payment;

use App\Entity\Currency;
use App\Entity\Order;
use App\Entity\Payment;
use App\Entity\Purchase;
use App\Entity\Store;
use App\Enum\PaymentDirectionEnum;
use App\Service\ExchangeRateResolver;
use RuntimeException;

class PaymentAmountLimitService
{
	public function __construct(
		private readonly ExchangeRateResolver $exchangeRateResolver,
		private readonly PurchasePaymentBalance $purchasePaymentBalance,
		private readonly OrderPaymentBalance $balance,
	)
	{
	}

	public function violation(Payment $payment, bool $useStoredAmountBase = false): ?string
	{
		$order = $payment->getOrder();

		if (!$order instanceof Order) {
			return $this->purchaseViolation($payment, $useStoredAmountBase);
		}

		$amountBase = $this->paymentAmountBase($payment, $useStoredAmountBase);
		$isRefund = $this->isOrderRefund($payment);
		$limitBase = $this->numberValue($isRefund
			? $this->balance->refundLimitBase($order)
			: $this->balance->dueBase($order));

		if ($amountBase > $limitBase + 0.00005) {
			return $isRefund
				? ($limitBase < $this->numberValue($order->getPaidAmountBase())
					? 'Refund amount cannot exceed order overpayment.'
					: 'Refund amount cannot exceed net paid order amount.')
				: 'Payment amount cannot exceed remaining order amount.';
		}

		return null;
	}

	private function purchaseViolation(Payment $payment, bool $useStoredAmountBase): ?string
	{
		$purchase = $payment->getPurchase();
		if (!$purchase instanceof Purchase || $payment->getDirection() !== PaymentDirectionEnum::OUTGOING) {
			return null;
		}

		$returnedAmount = $this->purchasePaymentBalance->returnedAmountBase($purchase);
		if ((float) $returnedAmount <= 0) {
			return null;
		}

		$limitBase = (float) $this->purchasePaymentBalance->amountDueAfterReturnsBase($purchase, $returnedAmount);

		return $this->paymentAmountBase($payment, $useStoredAmountBase) > $limitBase + 0.00005
			? 'Payment amount cannot exceed remaining purchase amount after returns.'
			: null;
	}

	private function isOrderRefund(Payment $payment): bool
	{
		return $payment->getDirection() === PaymentDirectionEnum::OUTGOING;
	}

	public function assertWithinLimits(Payment $payment, bool $useStoredAmountBase = false): void
	{
		$violation = $this->violation($payment, $useStoredAmountBase);

		if ($violation !== null) {
			throw new RuntimeException($violation);
		}
	}

	private function paymentAmountBase(Payment $payment, bool $useStoredAmountBase): float
	{
		if ($useStoredAmountBase) {
			return $this->numberValue($payment->getAmountBase());
		}

		$currency = $payment->getCurrency();
		$store = $payment->getStore();
		$baseCurrency = $store?->getBaseCurrency();

		if (!$currency instanceof Currency || !$store instanceof Store || !$baseCurrency instanceof Currency) {
			return $this->numberValue($payment->getAmountBase());
		}

		return $this->numberValue($payment->getAmount())
			* $this->numberValue($this->exchangeRateResolver->resolve($currency, $baseCurrency, $store, $payment->getPaidAt()));
	}

	private function numberValue(mixed $value): float
	{
		$number = (float) str_replace(',', '.', (string) $value);

		return is_finite($number) ? $number : 0.0;
	}
}
