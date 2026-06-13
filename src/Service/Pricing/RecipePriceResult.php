<?php

namespace App\Service\Pricing;

/**
 * Immutable result of a recipe-based price calculation.
 *
 * costBase sums only components with a known cost; price is set only when every
 * component cost is known, a markup is configured and the cost is positive.
 * All money amounts are in the store base currency.
 */
class RecipePriceResult
{
	/**
	 * @param RecipePriceComponent[] $components
	 */
	public function __construct(
		private readonly bool $hasRecipe,
		private readonly ?string $recipeName = null,
		private readonly array $components = [],
		private readonly ?string $costBase = null,
		private readonly ?string $markupPercent = null,
		private readonly ?string $price = null,
	)
	{
	}

	public static function noRecipe(): self
	{
		return new self(hasRecipe: false);
	}

	public function hasRecipe(): bool
	{
		return $this->hasRecipe;
	}

	public function getRecipeName(): ?string
	{
		return $this->recipeName;
	}

	/**
	 * @return RecipePriceComponent[]
	 */
	public function getComponents(): array
	{
		return $this->components;
	}

	public function getCostBase(): ?string
	{
		return $this->costBase;
	}

	public function getMarkupPercent(): ?string
	{
		return $this->markupPercent;
	}

	public function getPrice(): ?string
	{
		return $this->price;
	}

	/**
	 * @return list<string>
	 */
	public function getMissingCostComponentNames(): array
	{
		$names = [];

		foreach ($this->components as $component) {
			if (!$component->isCostKnown()) {
				$names[] = $component->getName();
			}
		}

		return $names;
	}
}
