<?php

namespace App\Tests\Service;

use App\Entity\Purchase;
use App\Entity\PurchaseEntry;
use App\Service\Money\MoneyCalculator;
use App\Service\PurchaseCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Characterization tests: they lock the exact landed-cost output (proportional
 * delivery allocation with last-line remainder + FX) so the float→bcmath
 * migration provably preserves behaviour on normal amounts.
 */
class PurchaseCalculatorTest extends TestCase
{
	private PurchaseCalculator $calc;

	protected function setUp(): void
	{
		$this->calc = new PurchaseCalculator(new MoneyCalculator());
	}

	public function testApplyAllocatesDeliveryProportionallyAndConverts(): void
	{
		$purchase = (new Purchase())->setExchangeRateToBase('1.10000000')->setDeliveryCost('100');
		$purchase->addPurchaseEntry((new PurchaseEntry())->setQuantity('3')->setUnitCost('33.33'));
		$purchase->addPurchaseEntry((new PurchaseEntry())->setQuantity('2')->setUnitCost('50.00'));
		$purchase->addPurchaseEntry((new PurchaseEntry())->setQuantity('1')->setUnitCost('16.67'));

		$this->calc->apply($purchase);

		self::assertSame('100.0000', $purchase->getDeliveryCost());
		self::assertSame('110.0000', $purchase->getDeliveryCostBase());
		self::assertSame('316.6600', $purchase->getTotalAmount());
		self::assertSame('348.3260', $purchase->getTotalAmountBase());

		$entries = array_values($purchase->getPurchaseEntries()->toArray());
		// Proportional allocation; the last line absorbs the rounding remainder so
		// 46.1507 + 46.1553 + 7.6940 == 100.0000 exactly.
		self::assertSame('46.1507', $entries[0]->getDeliveryCost());
		self::assertSame('46.1553', $entries[1]->getDeliveryCost());
		self::assertSame('7.6940', $entries[2]->getDeliveryCost());

		self::assertSame('146.1407', $entries[0]->getTotalCost());
		self::assertSame('160.7548', $entries[0]->getTotalCostBase());
		self::assertSame('36.6630', $entries[0]->getUnitCostBase());

		self::assertSame('146.1553', $entries[1]->getTotalCost());
		self::assertSame('55.0000', $entries[1]->getUnitCostBase());

		self::assertSame('24.3640', $entries[2]->getTotalCost());
		self::assertSame('26.8004', $entries[2]->getTotalCostBase());
		self::assertSame('18.3370', $entries[2]->getUnitCostBase());
	}

	public function testApplyWithoutDeliveryLeavesLineDeliveryNull(): void
	{
		$purchase = (new Purchase())->setExchangeRateToBase('1.00000000')->setDeliveryCost('0');
		$purchase->addPurchaseEntry((new PurchaseEntry())->setQuantity('2')->setUnitCost('10'));

		$this->calc->apply($purchase);

		$entries = array_values($purchase->getPurchaseEntries()->toArray());
		self::assertNull($entries[0]->getDeliveryCost());
		self::assertSame('20.0000', $entries[0]->getTotalCost());
		self::assertSame('20.0000', $purchase->getTotalAmount());
		self::assertNull($purchase->getDeliveryCost());
	}
}
