<?php

namespace App\Service\Delivery\Exception;

use RuntimeException;

/**
 * Thrown when no delivery provider adapter is registered for a carrier code,
 * e.g. a catalog carrier exists but its API integration is not implemented yet.
 */
class DeliveryProviderNotFoundException extends RuntimeException
{
	public static function forCode(string $code): self
	{
		return new self(sprintf('No delivery provider registered for carrier "%s".', $code));
	}
}
