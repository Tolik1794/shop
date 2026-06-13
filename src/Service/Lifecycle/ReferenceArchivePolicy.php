<?php

namespace App\Service\Lifecycle;

use App\Entity\Category;
use App\Entity\Customer;
use App\Entity\CustomerLabel;
use App\Entity\InventoryReason;
use App\Entity\LegalEntity;
use App\Entity\Product;
use App\Entity\ProductionRecipe;
use App\Entity\ProductPrice;
use App\Entity\Supplier;
use App\Entity\Unit;
use App\Entity\Warehouse;
use App\Enum\ActiveStatusEnum;
use DateTimeImmutable;
use RuntimeException;

class ReferenceArchivePolicy
{
	public function archive(object $reference, ?DateTimeImmutable $archivedAt = null): void
	{
		$archivedAt ??= new DateTimeImmutable();

		if ($reference instanceof ProductPrice) {
			$reference->setValidTo($archivedAt);

			return;
		}

		if (!$this->supports($reference)) {
			throw new RuntimeException(sprintf('No archive policy is defined for %s.', $reference::class));
		}

		$reference
			->setStatus(ActiveStatusEnum::INACTIVE)
			->setDeletedAt($archivedAt)
			->setUpdatedAt($archivedAt);
	}

	/**
	 * Toggles the active/inactive status of a production recipe. Lives here so that
	 * status writes stay inside approved lifecycle boundaries (see WorkflowStatusDriftTest).
	 */
	public function changeRecipeStatus(ProductionRecipe $recipe, ActiveStatusEnum $status): void
	{
		if (!in_array($status, ActiveStatusEnum::userSelectableCases(), true)) {
			throw new RuntimeException('Production recipe status is not allowed.');
		}

		$recipe
			->setStatus($status)
			->setUpdatedAt(new DateTimeImmutable());
	}

	public function supports(object $reference): bool
	{
		return $reference instanceof Product
			|| $reference instanceof Category
			|| $reference instanceof Unit
			|| $reference instanceof Warehouse
			|| $reference instanceof Customer
			|| $reference instanceof CustomerLabel
			|| $reference instanceof Supplier
			|| $reference instanceof InventoryReason
			|| $reference instanceof LegalEntity
			|| $reference instanceof ProductPrice;
	}
}
