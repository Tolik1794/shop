<?php

namespace App\Tests\Service;

use App\Entity\Order;
use App\Entity\OrderEntry;
use App\Service\Money\MoneyCalculator;
use App\Service\OrderCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Characterization tests: they lock the exact monetary output of the calculator
 * so the float→bcmath migration provably preserves behaviour on normal amounts.
 */
class OrderCalculatorTest extends TestCase
{
	private OrderCalculator $calc;

	protected function setUp(): void
	{
		$this->calc = new OrderCalculator(new MoneyCalculator());
	}

	public function testCalculatePayloadProducesDisplayTotals(): void
	{
		$result = $this->calc->calculatePayload([
			'orderEntries' => [
				['product' => 1, 'quantity' => '2', 'unitPrice' => '10.50'],
				['product' => 2, 'quantity' => '3', 'unitPrice' => '4.99', 'discountPercent' => '10'],
				['product' => 3, 'quantity' => '1.5', 'unitPrice' => '7.30', 'discountAmount' => '2'],
			],
			'deliveryCost' => '25',
			'codEnabled' => true,
			'codFee' => '15.50',
		]);

		self::assertSame(3, $result['count']);
		self::assertSame('46.92', $result['subtotal']);
		self::assertSame('3.50', $result['discount']);
		self::assertSame('43.42', $result['total']);
		self::assertSame(['21.00', '13.47', '8.95'], array_values($result['lineTotals']));
		self::assertSame(['0.00', '1.50', '2.00'], array_values($result['lineDiscounts']));
		self::assertSame('25.00', $result['deliveryCost']);
		self::assertSame('15.50', $result['codFee']);
		self::assertSame('83.92', $result['payableTotal']);
	}

	public function testApplyWritesTotalsAndBaseConversion(): void
	{
		$order = (new Order())->setExchangeRateToBase('1.25000000');
		$order->addOrderEntry((new OrderEntry())->setQuantity('2')->setUnitPrice('10.50'));
		$order->addOrderEntry((new OrderEntry())->setQuantity('3')->setUnitPrice('4.99')->setDiscountAmount('1.5'));

		$this->calc->apply($order);

		self::assertSame('34.4700', $order->getTotalAmount());
		self::assertSame('43.0875', $order->getTotalAmountBase());
		self::assertSame('1.5000', $order->getDiscountAmount());
		self::assertSame('1.8750', $order->getDiscountAmountBase());

		$entries = array_values($order->getOrderEntries()->toArray());
		self::assertSame('13.1250', $entries[0]->getUnitPriceBase());
		self::assertSame('21.0000', $entries[0]->getTotalPrice());
		self::assertSame('26.2500', $entries[0]->getTotalPriceBase());
		self::assertNull($entries[0]->getDiscountAmountBase());
		self::assertSame('6.2375', $entries[1]->getUnitPriceBase());
		self::assertSame('13.4700', $entries[1]->getTotalPrice());
		self::assertSame('16.8375', $entries[1]->getTotalPriceBase());
		self::assertSame('1.8750', $entries[1]->getDiscountAmountBase());
	}

	public function testApplyWithoutEntriesClearsTotals(): void
	{
		$order = (new Order())->setExchangeRateToBase('1.00000000');

		$this->calc->apply($order);

		self::assertSame('0.0000', $order->getTotalAmount());
		self::assertSame('0.0000', $order->getTotalAmountBase());
		self::assertNull($order->getDiscountAmount());
		self::assertNull($order->getDiscountAmountBase());
	}
}
