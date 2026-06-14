<?php

namespace App\Service\Delivery\Dto;

use App\Entity\Delivery\ShippingDeclaration;

/**
 * Outcome summary of a bulk declaration generation run. Each shipment is handled
 * independently (its own transaction and carrier call), so partial success is
 * normal and represented explicitly.
 */
final readonly class BulkDeclarationResult
{
	/**
	 * @param list<ShippingDeclaration> $created  declarations the carrier accepted
	 * @param list<int>                 $skipped  shipment ids that already had an active declaration
	 * @param array<int, string>        $failed   shipment id => error message
	 */
	public function __construct(
		public array $created = [],
		public array $skipped = [],
		public array $failed = [],
	)
	{
	}

	public function createdCount(): int
	{
		return count($this->created);
	}

	public function skippedCount(): int
	{
		return count($this->skipped);
	}

	public function failedCount(): int
	{
		return count($this->failed);
	}
}
