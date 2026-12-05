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
		if ($this->eligibility->isFullyReturned($order)) {
			return ['total' => '0.0000', 'totalBase' => '0.0000'];
		}

		$total = (string) $order->getTotalAmount();
		$totalBase = (string) $order->getTotalAmountBase();

		foreach ($order->getOrderEntries() as $entry) {
			$quantity = (string) $entry->getQuantity();
			$excluded = $this->money->min($quantity, $this->money->add(
				$this->money->normalize($entry->getCanceledQuantity()),
				$this->money->normalize($entry->getReturnedQuantity()),
			));
			if (!$this->money->isPositive($excluded)) {
				continue;
			}

			$total = $this->money->sub($total, $this->money->div($this->money->mul((string) $entry->getTotalPrice(), $excluded), $quantity));
			$totalBase = $this->money->sub($totalBase, $this->money->div($this->money->mul((string) $entry->getTotalPriceBase(), $excluded), $quantity));
		}

		return [
			'total' => $this->money->money($this->money->atLeastZero($total)),
			'totalBase' => $this->money->money($this->money->atLeastZero($totalBase)),
		];
	}

	public function hasPostedReturns(Order $order): bool
	{
		if ($this->eligibility->isFullyReturned($order)) {
			return true;
		}

		foreach ($order->getOrderEntries() as $entry) {
			if ($this->money->isPositive($this->money->normalize($entry->getReturnedQuantity()))) {
				return true;
			}
		}

		return false;
	}

	public function dueBase(Order $order): string
	{
		if ($order->getStatus() === OrderStatus::CANCELED && $this->hasPostedReturns($order)) {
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

		return $this->adjustmentSurplusBase($order) ?? '0';
	}

	public function refundLimitBase(Order $order): string
	{
		if ($order->getStatus() !== OrderStatus::CANCELED && !$this->eligibility->isFullyReturned($order)) {
			return $this->adjustmentSurplusBase($order) ?? (string) $order->getPaidAmountBase();
		}

		return (string) $order->getPaidAmountBase();
	}

	private function adjustmentSurplusBase(Order $order): ?string
	{
		$totalBase = $this->goodsTotals($order)['totalBase'];
		if ($this->money->compare($totalBase, (string) $order->getTotalAmountBase()) >= 0 && !$this->hasPostedReturns($order)) {
			return null;
		}

		return $this->money->atLeastZero($this->money->sub((string) $order->getPaidAmountBase(), $totalBase));
	}
}
