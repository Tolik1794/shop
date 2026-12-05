<?php

namespace App\Service\Payment;

use App\Entity\Order;
use App\Entity\OrderStatus;
use App\Service\Money\MoneyCalculator;

class OrderPaymentBalance
{
	public function __construct(
		private readonly MoneyCalculator $money,
		private readonly OrderPaymentEligibilityService $eligibility,
	)
	{
	}

	/** @return array{total: string, totalBase: string} */
	public function goodsTotals(Order $order): array
	{
		$total = (string) $order->getTotalAmount();
		$totalBase = (string) $order->getTotalAmountBase();

		foreach ($order->getOrderEntries() as $entry) {
			$quantity = (string) $entry->getQuantity();
			$refused = $this->money->min($quantity, (string) $entry->getCanceledQuantity());
			if (!$this->money->isPositive($refused)) {
				continue;
			}

			$refusedShare = $this->money->div($refused, $quantity);
			$total = $this->money->sub($total, $this->money->mul((string) $entry->getTotalPrice(), $refusedShare));
			$totalBase = $this->money->sub($totalBase, $this->money->mul((string) $entry->getTotalPriceBase(), $refusedShare));
		}

		return [
			'total' => $this->money->money($this->money->atLeastZero($total)),
			'totalBase' => $this->money->money($this->money->atLeastZero($totalBase)),
		];
	}

	public function dueBase(Order $order): string
	{
		if ($this->eligibility->isFullyReturned($order)) {
			return '0';
		}

		return $this->money->atLeastZero($this->money->sub(
			$this->goodsTotals($order)['totalBase'],
			(string) $order->getPaidAmountBase(),
		));
	}

	public function refundActionBase(Order $order): string
	{
		$paid = (string) $order->getPaidAmountBase();
		if ($order->getStatus() === OrderStatus::CANCELED || $this->eligibility->isFullyReturned($order)) {
			return $paid;
		}

		return $this->refusalSurplusBase($order) ?? '0';
	}

	public function refundLimitBase(Order $order): string
	{
		if ($order->getStatus() !== OrderStatus::CANCELED && !$this->eligibility->isFullyReturned($order)) {
			return $this->refusalSurplusBase($order) ?? (string) $order->getPaidAmountBase();
		}

		return (string) $order->getPaidAmountBase();
	}

	private function refusalSurplusBase(Order $order): ?string
	{
		$totalBase = $this->goodsTotals($order)['totalBase'];
		if ($this->money->compare($totalBase, (string) $order->getTotalAmountBase()) >= 0) {
			return null;
		}

		return $this->money->atLeastZero($this->money->sub((string) $order->getPaidAmountBase(), $totalBase));
	}
}
