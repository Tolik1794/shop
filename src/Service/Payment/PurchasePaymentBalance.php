<?php

namespace App\Service\Payment;

use App\Entity\Purchase;
use App\Repository\PurchaseEntryRepository;
use App\Service\Money\MoneyCalculator;

class PurchasePaymentBalance
{
	public function __construct(
		private readonly MoneyCalculator $money,
		private readonly PurchaseEntryRepository $purchaseEntries,
	)
	{
	}

	public function amountDueBase(Purchase $purchase): string
	{
		return $this->amountDueAfterReturnsBase($purchase, $this->returnedAmountBase($purchase));
	}

	public function amountDueAfterReturnsBase(Purchase $purchase, string $returnedAmount): string
	{
		return $this->money->money($this->money->atLeastZero($this->money->sub(
			$this->money->sub((string) $purchase->getTotalAmountBase(), $returnedAmount),
			(string) $purchase->getPaidAmountBase(),
		)));
	}

	public function returnedAmountBase(Purchase $purchase): string
	{
		$purchaseId = $purchase->getId();
		$entries = $purchaseId === null ? [] : $this->purchaseEntries->findCostSnapshots([$purchaseId]);

		return $this->calculateReturnedAmountBase($purchase, $entries);
	}

	/**
	 * @param list<Purchase> $purchases
	 * @return array<int, string>
	 */
	public function amountsDueBase(array $purchases): array
	{
		$entriesByPurchase = [];
		$purchaseIds = array_map(static fn (Purchase $purchase): int => (int) $purchase->getId(), $purchases);
		foreach ($this->purchaseEntries->findCostSnapshots($purchaseIds) as $entry) {
			$entriesByPurchase[$entry['purchaseId']][] = $entry;
		}

		$amountsDue = [];
		foreach ($purchases as $purchase) {
			$purchaseId = $purchase->getId();
			$credit = $this->calculateReturnedAmountBase($purchase, $entriesByPurchase[$purchaseId] ?? []);
			$amountsDue[$purchaseId] = $this->amountDueAfterReturnsBase($purchase, $credit);
		}

		return $amountsDue;
	}

	/** @param list<array{quantity: string, returnedQuantity: ?string, totalCostBase: string}> $entries */
	private function calculateReturnedAmountBase(Purchase $purchase, array $entries): string
	{
		$returnedAmount = '0';
		$hasReturns = false;
		$allReturned = true;

		foreach ($entries as $entry) {
			$quantity = $entry['quantity'];
			$returnedQuantity = $this->money->normalize($entry['returnedQuantity']);
			if (!$this->money->isPositive($quantity)) {
				continue;
			}

			$allReturned = $allReturned && $this->money->compare($returnedQuantity, $quantity) >= 0;
			if (!$this->money->isPositive($returnedQuantity)) {
				continue;
			}

			$hasReturns = true;
			$returnedAmount = $this->money->add($returnedAmount, $this->money->div(
				$this->money->mul($entry['totalCostBase'], $this->money->min($quantity, $returnedQuantity)),
				$quantity,
			));
		}

		if ($hasReturns && $allReturned) {
			return $this->money->normalize($purchase->getTotalAmountBase());
		}

		return $this->money->money($returnedAmount);
	}
}
