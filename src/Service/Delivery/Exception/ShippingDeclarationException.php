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

	public static function dispatchLocationMissing(): self
	{
		return new self('Configure a dispatch location for every warehouse in this shipment.');
	}

	public static function multipleDispatchLocations(): self
	{
		return new self('The shipment contains warehouses with different dispatch locations. Split it into separate shipments.');
	}

	public static function dispatchCarrierMissing(): self
	{
		return new self('Configure this dispatch location for the selected carrier.');
	}

	public static function dispatchLocationUnavailable(): self
	{
		return new self('The dispatch location or its operational contact is inactive or belongs to another store.');
	}

	public static function dispatchAccessDenied(): self
	{
		return new self('You are not responsible for this dispatch location.');
	}

	public static function sendingPointMissing(): self
	{
		return new self('Configure a carrier sending point for every warehouse in this shipment.');
	}

	public static function multipleSendingPoints(): self
	{
		return new self('The shipment maps to different carrier sending points. Split it into separate shipments.');
	}

	public static function sendingPointUnavailable(): self
	{
		return new self('The carrier sending point is inactive or belongs to another store.');
	}
}
