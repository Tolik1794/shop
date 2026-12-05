<?php

namespace App\Tests\Service\Payment;

use App\Entity\Currency;
use App\Entity\Order;
use App\Entity\OrderEntry;
use App\Entity\OrderStatus;
use App\Entity\Store;
use App\Service\Money\MoneyCalculator;
use App\Service\Payment\OrderCustomerPaymentSummaryService;
use App\Service\Payment\OrderPaymentBalance;
use App\Service\Payment\OrderPaymentEligibilityService;
use PHPUnit\Framework\TestCase;

class OrderCustomerPaymentSummaryServiceTest extends TestCase
{
	public function testRefusalUsesProportionalDiscountedLineTotalsInBothCurrencies(): void
	{
		$order = $this->order()
			->setCurrency($this->currency('USD'))
			->setExchangeRateToBase('40.00000000')
			->setTotalAmount('210.0000')
			->setTotalAmountBase('8400.0000')
			->setDeliveryCost('10.0000')
			->addOrderEntry((new OrderEntry())
				->setQuantity('2.5000')
				->setCanceledQuantity('0.5000')
				->setUnitPrice('100.0000')
				->setDiscountAmount('40.0000')
				->setTotalPrice('210.0000')
				->setTotalPriceBase('8400.0000'));

		$summary = $this->service()->summarize($order);
		self::assertSame('168.0000', $summary->goodsTotal);
		self::assertSame('6720.0000', $summary->goodsTotalBase);
		self::assertSame('178.0000', $summary->customerTotal);
		self::assertSame('7120.0000', $summary->customerTotalBase);
		self::assertSame('210.0000', $order->getTotalAmount());
	}

	public function testReturnAndRefusalUseDiscountedSnapshotsInBothCurrencies(): void
	{
		$order = $this->order()
			->setCurrency($this->currency('USD'))
			->setExchangeRateToBase('40.00000000')
			->setTotalAmount('210.0000')
			->setTotalAmountBase('8400.0000')
			->setPaidAmountBase('5000.0000')
			->setDeliveryCost('10.0000')
			->setCodEnabled(true)
			->setCodFee('5.0000')
			->addOrderEntry((new OrderEntry())
				->setQuantity('2.5000')
				->setCanceledQuantity('0.5000')
				->setReturnedQuantity('0.7500')
				->setTotalPrice('210.0000')
				->setTotalPriceBase('8400.0000'));

		$summary = $this->service()->summarize($order);
		self::assertTrue($summary->hasPostedReturns);
		self::assertSame('105.0000', $summary->customerTotal);
		self::assertSame('4200.0000', $summary->customerTotalBase);
		self::assertSame('0.0000', $summary->customerBalance);
		self::assertSame('20.0000', $summary->refundAvailable);
		self::assertSame('400.0000', $summary->deliveryCostBase);
		self::assertSame('200.0000', $summary->codFeeBase);
	}

	public function testCanceledOrderWithPartialReturnHasRefundAndNoBalanceDue(): void
	{
		$order = $this->order()
			->setStatus(OrderStatus::CANCELED)
			->setTotalAmount('100.0000')
			->setTotalAmountBase('100.0000')
			->setPaidAmountBase('20.0000')
			->addOrderEntry((new OrderEntry())
				->setQuantity('2.0000')
				->setReturnedQuantity('1.0000')
				->setTotalPrice('100.0000')
				->setTotalPriceBase('100.0000'));

		$summary = $this->service()->summarize($order);
		self::assertSame('50.0000', $summary->goodsTotal);
		self::assertSame('0.0000', $summary->customerBalance);
		self::assertSame('20.0000', $summary->refundAvailable);
	}

	public function testIncludesDeliveryAndCodFeeInCustomerTotalOnly(): void
	{
		$order = $this->order()
			->setTotalAmount('6840.0000')
			->setTotalAmountBase('6840.0000')
			->setDeliveryCost('234.2000')
			->setCodEnabled(true)
			->setCodFee('156.8000')
			->setPaidAmountBase('0.0000');

		$summary = $this->service()->summarize($order);

		self::assertSame('6840.0000', $summary->goodsTotal);
		self::assertSame('234.2000', $summary->deliveryCost);
		self::assertSame('156.8000', $summary->codFee);
		self::assertSame('7231.0000', $summary->customerTotal);
		self::assertSame('7231.0000', $summary->customerBalance);
		self::assertTrue($summary->showCodFee);
		self::assertFalse($summary->showBaseCurrencyRows);
	}

	public function testIgnoresCodFeeWhenCodIsDisabled(): void
	{
		$order = $this->order()
			->setTotalAmount('100.0000')
			->setTotalAmountBase('100.0000')
			->setDeliveryCost('10.0000')
			->setCodEnabled(false)
			->setCodFee('99.0000')
			->setPaidAmountBase('0.0000');

		$summary = $this->service()->summarize($order);

		self::assertSame('0.0000', $summary->codFee);
		self::assertSame('110.0000', $summary->customerTotal);
		self::assertFalse($summary->showCodFee);
	}

	public function testSubtractsPaidAmountFromCustomerBalance(): void
	{
		$order = $this->order()
			->setTotalAmount('100.0000')
			->setTotalAmountBase('100.0000')
			->setDeliveryCost('10.0000')
			->setCodEnabled(true)
			->setCodFee('5.0000')
			->setPaidAmountBase('25.0000');

		$summary = $this->service()->summarize($order);

		self::assertSame('115.0000', $summary->customerTotal);
		self::assertSame('25.0000', $summary->paidAmount);
		self::assertSame('90.0000', $summary->customerBalance);
	}

	public function testShowsBaseCurrencyRowsForDifferentCurrencyAndRate(): void
	{
		$uah = $this->currency('UAH');
		$usd = $this->currency('USD');
		$store = (new Store())->setBaseCurrency($uah);
		$order = (new Order())
			->setStore($store)
			->setCurrency($usd)
			->setExchangeRateToBase('40.00000000')
			->setTotalAmount('100.0000')
			->setTotalAmountBase('4000.0000')
			->setDeliveryCost('2.5000')
			->setCodEnabled(true)
			->setCodFee('1.2500')
			->setPaidAmountBase('2000.0000');

		$summary = $this->service()->summarize($order);

		self::assertSame('103.7500', $summary->customerTotal);
		self::assertSame('4150.0000', $summary->customerTotalBase);
		self::assertSame('50.0000', $summary->paidAmount);
		self::assertSame('53.7500', $summary->customerBalance);
		self::assertTrue($summary->showBaseCurrencyRows);
	}

	private function order(): Order
	{
		$currency = $this->currency('UAH');

		return (new Order())
			->setStore((new Store())->setBaseCurrency($currency))
			->setCurrency($currency)
			->setExchangeRateToBase('1.00000000');
	}

	private function currency(string $code): Currency
	{
		return (new Currency())
			->setCode($code)
			->setName($code)
			->setSymbol($code)
			->setDecimalPlaces(2);
	}

	private function service(): OrderCustomerPaymentSummaryService
	{
		return new OrderCustomerPaymentSummaryService(new OrderPaymentBalance(new MoneyCalculator(), new OrderPaymentEligibilityService()));
	}
}
