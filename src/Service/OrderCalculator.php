<?php

namespace App\Service;

use App\Entity\Order;
use App\Entity\OrderEntry;
use App\Service\Money\MoneyCalculator;
use DateTimeImmutable;

class OrderCalculator
{
	public function __construct(
		private readonly MoneyCalculator $money,
	)
	{
	}

	public function calculateOrder(Order $order): array
	{
		$entries = [];

		foreach ($order->getOrderEntries() as $index => $orderEntry) {
			$entries[$index] = [
				'product' => $orderEntry->getProduct()?->getId(),
				'quantity' => $orderEntry->getQuantity(),
				'unitPrice' => $orderEntry->getUnitPrice(),
				'discount' => $orderEntry->getDiscountAmount(),
			];
		}

		return $this->calculateEntries($entries, (string) $order->getExchangeRateToBase());
	}

	public function calculatePayload(array $payload): array
	{
		$summary = $this->calculateEntries($payload['orderEntries'] ?? [], displayMoney: true);
		$deliveryCost = $this->money->atLeastZero($this->money->normalize($payload['deliveryCost'] ?? 0));
		$codEnabled = filter_var($payload['codEnabled'] ?? false, FILTER_VALIDATE_BOOL);
		$codFee = $codEnabled ? $this->money->atLeastZero($this->money->normalize($payload['codFee'] ?? 0)) : '0';
		$payableTotal = $this->money->add($summary['total'], $deliveryCost, $codFee);

		$summary['deliveryCost'] = $this->formatDisplayMoney($deliveryCost);
		$summary['codFee'] = $this->formatDisplayMoney($codFee);
		$summary['payableTotal'] = $this->formatDisplayMoney($payableTotal);

		return $summary;
	}

	public function apply(Order $order): void
	{
		$total = '0';
		$totalBase = '0';
		$discount = '0';
		$discountBase = '0';
		$exchangeRateToBase = (string) $order->getExchangeRateToBase();

		foreach ($order->getOrderEntries() as $orderEntry) {
			$entrySummary = $this->calculateEntry([
				'product' => $orderEntry->getProduct()?->getId(),
				'quantity' => $orderEntry->getQuantity(),
				'unitPrice' => $orderEntry->getUnitPrice(),
				'discount' => $orderEntry->getDiscountAmount(),
			], $exchangeRateToBase);

			$orderEntry
				->setUnitPriceBase($entrySummary['unitPriceBase'])
				->setDiscountAmountBase($this->money->isPositive($entrySummary['discountBase']) ? $entrySummary['discountBase'] : null)
				->setTotalPrice($entrySummary['total'])
				->setTotalPriceBase($entrySummary['totalBase']);

			$total = $this->money->add($total, $entrySummary['total']);
			$totalBase = $this->money->add($totalBase, $entrySummary['totalBase']);
			$discount = $this->money->add($discount, $entrySummary['discount']);
			$discountBase = $this->money->add($discountBase, $entrySummary['discountBase']);
		}

		$order
			->setTotalAmount($this->formatMoney($total))
			->setTotalAmountBase($this->formatMoney($totalBase))
			->setDiscountAmount($this->money->isPositive($discount) ? $this->formatMoney($discount) : null)
			->setDiscountAmountBase($this->money->isPositive($discountBase) ? $this->formatMoney($discountBase) : null)
			->setUpdatedAt(new DateTimeImmutable());
	}

	private function calculateEntries(iterable $entries, string $exchangeRateToBase = '1', bool $displayMoney = false): array
	{
		$count = 0;
		$subtotal = '0';
		$discount = '0';
		$total = '0';
		$lineTotals = [];
		$lineDiscounts = [];
		$formatter = $displayMoney ? $this->formatDisplayMoney(...) : $this->formatMoney(...);

		foreach ($entries as $key => $entry) {
			if (!is_array($entry) || (empty($entry['product']) && !$this->hasCalculationValues($entry))) {
				continue;
			}

			$entrySummary = $this->calculateEntry($entry, $exchangeRateToBase);

			$count++;
			$subtotal = $this->money->add($subtotal, $entrySummary['subtotal']);
			$discount = $this->money->add($discount, $entrySummary['discount']);
			$total = $this->money->add($total, $entrySummary['total']);
			$lineTotals[$key] = $formatter($entrySummary['total']);
			$lineDiscounts[$key] = $formatter($entrySummary['discount']);
		}

		return [
			'count' => $count,
			'subtotal' => $formatter($subtotal),
			'discount' => $formatter($discount),
			'total' => $formatter($total),
			'lineTotals' => $lineTotals,
			'lineDiscounts' => $lineDiscounts,
		];
	}

	private function calculateEntry(array $entry, string $exchangeRateToBase): array
	{
		$quantity = $this->money->normalize($entry['quantity'] ?? 0);
		$unitPrice = $this->money->normalize($entry['unitPrice'] ?? 0);
		$subtotal = $this->money->atLeastZero($this->money->mul($quantity, $unitPrice));
		$discount = $this->discountValue($entry, $subtotal);
		$total = $this->money->atLeastZero($this->money->sub($subtotal, $discount));

		return [
			'subtotal' => $this->formatMoney($subtotal),
			'discount' => $this->formatMoney($discount),
			'total' => $this->formatMoney($total),
			'unitPriceBase' => $this->formatMoney($this->money->mul($unitPrice, $exchangeRateToBase)),
			'discountBase' => $this->formatMoney($this->money->mul($discount, $exchangeRateToBase)),
			'totalBase' => $this->formatMoney($this->money->mul($total, $exchangeRateToBase)),
		];
	}

	private function hasCalculationValues(array $entry): bool
	{
		return $this->money->isPositive($this->money->normalize($entry['quantity'] ?? 0))
			|| $this->money->isPositive($this->money->normalize($entry['unitPrice'] ?? 0))
			|| $this->money->isPositive($this->money->normalize($entry['discountAmount'] ?? $entry['discount'] ?? 0))
			|| $this->money->isPositive($this->money->normalize($entry['discountPercent'] ?? 0));
	}

	private function discountValue(array $entry, string $subtotal): string
	{
		$explicitDiscount = $entry['discountAmount'] ?? $entry['discount'] ?? null;
		if ($explicitDiscount !== null && $explicitDiscount !== '') {
			return $this->money->min($subtotal, $this->money->atLeastZero($this->money->normalize($explicitDiscount)));
		}

		$percent = $this->money->min('100', $this->money->atLeastZero($this->money->normalize($entry['discountPercent'] ?? 0)));

		return $this->money->percentOf($subtotal, $percent);
	}

	private function formatMoney(string $value): string
	{
		return $this->money->money($value);
	}

	private function formatDisplayMoney(string $value): string
	{
		return $this->money->round($value, 2);
	}
}
