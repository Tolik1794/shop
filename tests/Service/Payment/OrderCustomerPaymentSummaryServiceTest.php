<?php

namespace App\Tests\Service\Payment;

use App\Entity\Currency;
use App\Entity\Order;
use App\Entity\Store;
use App\Service\Payment\OrderCustomerPaymentSummaryService;
use PHPUnit\Framework\TestCase;

class OrderCustomerPaymentSummaryServiceTest extends TestCase
{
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
		return new OrderCustomerPaymentSummaryService();
	}
}
