<?php

namespace App\Tests\Service\Payment;

use App\Entity\Order;
use App\Entity\OrderEntry;
use App\Entity\OrderStatus;
use App\Service\Money\MoneyCalculator;
use App\Service\Payment\OrderPaymentBalance;
use App\Entity\Payment;
use App\Service\Payment\OrderPaymentEligibilityService;
use App\Service\Payment\OrderPaymentReviewService;
use PHPUnit\Framework\TestCase;

class OrderPaymentReviewServiceTest extends TestCase
{
	public function testReturnsReviewForCanceledOrderWithNetPaidAmount(): void
	{
		$review = $this->service()->canceledPaidReview((new Order())
			->setStatus(OrderStatus::CANCELED)
			->setPaidAmountBase('25.5000'));

		self::assertNotNull($review);
		self::assertSame('25.5000', $review->paidAmountBase);
	}

	public function testIgnoresCanceledOrderWithoutNetPaidAmount(): void
	{
		$review = $this->service()->canceledPaidReview((new Order())
			->setStatus(OrderStatus::CANCELED)
			->setPaidAmountBase('0.0000'));

		self::assertNull($review);
	}

	public function testIgnoresActivePaidOrder(): void
	{
		$review = $this->service()->canceledPaidReview((new Order())
			->setStatus(OrderStatus::DELIVERED)
			->setPaidAmountBase('25.5000'));

		self::assertNull($review);
	}

	public function testReturnsIncomingActionForUnpaidOrderRemainder(): void
	{
		$actions = $this->service()->paymentActions((new Order())
			->setStatus(OrderStatus::CONFIRMED)
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase('25.0000')
			->setExchangeRateToBase('2.00000000'));

		self::assertNotNull($actions->incoming);
		self::assertSame('37.5000', $actions->incoming->amount);
		self::assertSame('75.0000', $actions->incoming->amountBase);
		self::assertNull($actions->refund);
	}

	public function testDoesNotReturnIncomingActionForDraftOrder(): void
	{
		$actions = $this->service()->paymentActions((new Order())
			->setStatus(OrderStatus::DRAFT)
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase('0.0000')
			->setExchangeRateToBase('1.00000000'));

		self::assertNull($actions->incoming);
		self::assertNull($actions->refund);
	}

	public function testReturnsRefundActionForCanceledPaidOrder(): void
	{
		$actions = $this->service()->paymentActions((new Order())
			->setStatus(OrderStatus::CANCELED)
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase('80.0000')
			->setExchangeRateToBase('2.00000000'));

		self::assertNull($actions->incoming);
		self::assertNotNull($actions->refund);
		self::assertSame('40.0000', $actions->refund->amount);
		self::assertSame('80.0000', $actions->refund->amountBase);
	}

	public function testDoesNotReturnActionsForFullyPaidActiveOrder(): void
	{
		$actions = $this->service()->paymentActions((new Order())
			->setStatus(OrderStatus::DELIVERED)
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase('100.0000')
			->setExchangeRateToBase('1.00000000'));

		self::assertFalse($actions->hasAny());
	}

	public function testFullPostedReturnOnCompletedOrderAllowsRefundOnly(): void
	{
		$order = (new Order())
			->setStatus(OrderStatus::COMPLETED)
			->setTotalAmountBase('8000.0000')
			->setPaidAmountBase('500.0000')
			->setExchangeRateToBase('1.00000000');
		$entry = (new OrderEntry())->setQuantity('2.0000')->setReturnedQuantity('1.0000');
		$order->addOrderEntry($entry);
		$service = $this->service();
		$payment = (new Payment())->setOrder($order);
		$eligibility = new OrderPaymentEligibilityService();

		self::assertNotNull($service->paymentActions($order)->incoming);
		self::assertNull($service->paymentActions($order)->refund);
		self::assertSame('7500.0000', $service->paymentSummary($order)->amountDueBase);
		self::assertNull($eligibility->violation($payment));

		$entry->setReturnedQuantity('2.0000');
		self::assertNull($service->paymentActions($order)->incoming);
		self::assertSame('500.0000', $service->paymentActions($order)->refund?->amountBase);
		self::assertSame('0.0000', $service->paymentSummary($order)->amountDueBase);
		self::assertSame(OrderPaymentEligibilityService::RETURNED_ORDER_PAYMENT_MESSAGE, $eligibility->violation($payment));
	}

	private function service(): OrderPaymentReviewService
	{
		return new OrderPaymentReviewService(new OrderPaymentEligibilityService(), new OrderPaymentBalance(new MoneyCalculator(), new OrderPaymentEligibilityService()));
	}
}
