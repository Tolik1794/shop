<?php

namespace App\Service\Payment;

readonly class OrderCustomerPaymentSummary
{
	public function __construct(
		public string $goodsTotal,
		public string $goodsTotalBase,
		public string $deliveryCost,
		public string $deliveryCostBase,
		public string $codFee,
		public string $codFeeBase,
		public string $customerTotal,
		public string $customerTotalBase,
		public string $paidAmount,
		public string $paidAmountBase,
		public string $customerBalance,
		public string $customerBalanceBase,
		public string $currencyCode,
		public string $baseCurrencyCode,
		public string $exchangeRate,
		public bool $showBaseCurrencyRows,
		public bool $showCodFee,
		public bool $showDiscount,
		public bool $hasPostedReturns,
		public string $refundAvailable,
	)
	{
	}
}
