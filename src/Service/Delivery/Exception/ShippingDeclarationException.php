<?php

namespace App\Service\Delivery\Exception;

use RuntimeException;

/**
 * Business-rule failure while generating or managing a shipping declaration
 * (carrier not enabled for the store, unsupported document, etc.).
 */
class ShippingDeclarationException extends RuntimeException
{
	public static function carrierNotEnabled(): self
	{
		return new self('The selected carrier is not enabled for this store.');
	}

	public static function unsupportedDocument(): self
	{
		return new self('Declarations can be generated only for sale shipment documents in draft or posted state.');
	}

	public static function emptyDocument(): self
	{
		return new self('The shipment document has no lines to declare.');
	}
}
