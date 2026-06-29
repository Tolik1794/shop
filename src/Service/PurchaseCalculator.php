<?php

namespace App\Service;

use App\Entity\Purchase;
use App\Entity\PurchaseEntry;
use App\Service\Money\MoneyCalculator;
use DateTimeImmutable;

/**
 * Calculates purchase landed costs.
 *
 * Delivery is distributed proportionally by line merchandise value. The final
 * line receives any rounding remainder so entry allocations add up exactly to
 * the header delivery cost.
 */
class PurchaseCalculator
{
	public function __construct(
		private readonly MoneyCalculator $money,
	)
	{
	}

	public function apply(Purchase $purchase): void
	{
		$entries = array_values(array_filter(
			$purchase->getPurchaseEntries()->toArray(),
			static fn (mixed $entry): bool => $entry instanceof PurchaseEntry,
		));
		$exchangeRateToBase = $this->money->normalize($purchase->getExchangeRateToBase());
		$deliveryCost = $this->money->atLeastZero($this->money->normalize($purchase->getDeliveryCost()));
		$merchandiseTotals = [];
		$merchandiseTotal = '0';

		foreach ($entries as $entry) {
			$lineTotal = $this->money->atLeastZero($this->money->mul(
				$this->money->normalize($entry->getQuantity()),
				$this->money->normalize($entry->getUnitCost()),
			));
			$merchandiseTotals[] = $lineTotal;
			$merchandiseTotal = $this->money->add($merchandiseTotal, $lineTotal);
		}

		$allocatedDelivery = '0';
		$totalAmount = '0';
		$totalAmountBase = '0';

		foreach ($entries as $index => $entry) {
			$lineMerchandiseTotal = $merchandiseTotals[$index] ?? '0';
			$lineDeliveryCost = $this->allocateDeliveryCost(
				index: $index,
				entryCount: count($entries),
				lineMerchandiseTotal: $lineMerchandiseTotal,
				merchandiseTotal: $merchandiseTotal,
				deliveryCost: $deliveryCost,
				alreadyAllocated: $allocatedDelivery,
			);
			$allocatedDelivery = $this->money->add($allocatedDelivery, $lineDeliveryCost);
			$lineTotal = $this->money->add($lineMerchandiseTotal, $lineDeliveryCost);
			$lineTotalBase = $this->money->mul($lineTotal, $exchangeRateToBase);
			$hasDelivery = $this->money->isPositive($lineDeliveryCost);

			$entry
				->setUnitCostBase($this->formatMoney($this->money->mul($this->money->normalize($entry->getUnitCost()), $exchangeRateToBase)))
				->setDeliveryCost($hasDelivery ? $this->formatMoney($lineDeliveryCost) : null)
				->setDeliveryCostBase($hasDelivery ? $this->formatMoney($this->money->mul($lineDeliveryCost, $exchangeRateToBase)) : null)
				->setTotalCost($this->formatMoney($lineTotal))
				->setTotalCostBase($this->formatMoney($lineTotalBase))
				->setSalePriceBase($entry->getSalePrice() !== null
					? $this->formatMoney($this->money->mul($this->money->normalize($entry->getSalePrice()), $exchangeRateToBase))
					: null);

			$totalAmount = $this->money->add($totalAmount, $lineTotal);
			$totalAmountBase = $this->money->add($totalAmountBase, $lineTotalBase);
		}

		$hasDelivery = $this->money->isPositive($deliveryCost);
		$purchase
			->setDeliveryCost($hasDelivery ? $this->formatMoney($deliveryCost) : null)
			->setDeliveryCostBase($hasDelivery ? $this->formatMoney($this->money->mul($deliveryCost, $exchangeRateToBase)) : null)
			->setTotalAmount($this->formatMoney($totalAmount))
			->setTotalAmountBase($this->formatMoney($totalAmountBase))
			->setUpdatedAt(new DateTimeImmutable());
	}

	private function allocateDeliveryCost(
		int $index,
		int $entryCount,
		string $lineMerchandiseTotal,
		string $merchandiseTotal,
		string $deliveryCost,
		string $alreadyAllocated,
	): string {
		if (!$this->money->isPositive($deliveryCost) || $entryCount === 0 || !$this->money->isPositive($merchandiseTotal)) {
			return '0';
		}

		if ($index === $entryCount - 1) {
			return $this->money->atLeastZero($this->money->round($this->money->sub($deliveryCost, $alreadyAllocated), 4));
		}

		return $this->money->round(
			$this->money->mul($deliveryCost, $this->money->div($lineMerchandiseTotal, $merchandiseTotal)),
			4,
		);
	}

	private function formatMoney(string $value): string
	{
		return $this->money->money($value);
	}
}
