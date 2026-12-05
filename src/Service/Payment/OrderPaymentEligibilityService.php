<?php

namespace App\Service\Payment;

use App\Entity\Order;
use App\Entity\OrderStatus;
use App\Entity\Payment;
use App\Enum\PaymentDirectionEnum;

class OrderPaymentEligibilityService
{
	public const string INCOMING_PAYMENT_STATUS_MESSAGE = 'Order payments are allowed only after draft and before cancellation.';
	public const string RETURNED_ORDER_PAYMENT_MESSAGE = 'Incoming payments are not allowed after a full order return.';

	public function canRecordIncomingPayment(Order $order): bool
	{
		return !in_array($order->getStatus(), [OrderStatus::DRAFT, OrderStatus::CANCELED], true)
			&& !$this->isFullyReturned($order);
	}

	public function isFullyReturned(Order $order): bool
	{
		if ($order->getStatus() === OrderStatus::RETURNED) {
			return true;
		}

		if (!in_array($order->getStatus(), [OrderStatus::DELIVERED, OrderStatus::COMPLETED], true)) {
			return false;
		}

		$hasReturn = false;
		foreach ($order->getOrderEntries() as $entry) {
			$returned = (float) $entry->getReturnedQuantity();
			$hasReturn = $hasReturn || $returned > 0;
			if ((float) $entry->getQuantity() - (float) $entry->getCanceledQuantity() - $returned > 0.00005) {
				return false;
			}
		}

		return $hasReturn;
	}

	public function violation(Payment $payment): ?string
	{
		$order = $payment->getOrder();
		if (!$order instanceof Order || $payment->getDirection() !== PaymentDirectionEnum::INCOMING) {
			return null;
		}

		if ($this->isFullyReturned($order)) {
			return self::RETURNED_ORDER_PAYMENT_MESSAGE;
		}

		return $this->canRecordIncomingPayment($order) ? null : self::INCOMING_PAYMENT_STATUS_MESSAGE;
	}
}
