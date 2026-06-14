<?php

namespace App\Service\Delivery\Exception;

/**
 * Thrown when a shipment document already has an active declaration. Used as the
 * idempotency guard so repeated single/bulk requests skip rather than duplicate.
 */
class DeclarationAlreadyExistsException extends ShippingDeclarationException
{
	public function __construct(string $message = 'This shipment already has an active declaration.')
	{
		parent::__construct($message);
	}
}
