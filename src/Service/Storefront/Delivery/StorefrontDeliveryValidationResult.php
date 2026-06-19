<?php

namespace App\Service\Storefront\Delivery;

final readonly class StorefrontDeliveryValidationResult
{
	/**
	 * @param list<array{path: string, message: string, code: string}> $violations
	 */
	public function __construct(
		public ?StorefrontDeliverySelection $selection,
		public array $violations = [],
	) {
	}

	public function isValid(): bool
	{
		return $this->violations === [];
	}
}
