<?php

namespace App\Service\Pricing;

/**
 * One recipe component line of a recipe-based price calculation.
 */
class RecipePriceComponent
{
	public function __construct(
		private readonly string $name,
		private readonly ?string $code,
		private readonly string $quantity,
		private readonly ?string $unitCost,
		private readonly ?string $lineTotal,
		private readonly bool $costKnown,
	)
	{
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getCode(): ?string
	{
		return $this->code;
	}

	/**
	 * Quantity per one produced unit, waste included.
	 */
	public function getQuantity(): string
	{
		return $this->quantity;
	}

	public function getUnitCost(): ?string
	{
		return $this->unitCost;
	}

	public function getLineTotal(): ?string
	{
		return $this->lineTotal;
	}

	public function isCostKnown(): bool
	{
		return $this->costKnown;
	}
}
