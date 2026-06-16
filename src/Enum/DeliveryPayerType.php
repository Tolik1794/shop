<?php

namespace App\Enum;

/**
 * Who pays for the delivery on an order. Values match the carrier vocabulary
 * (e.g. Nova Poshta PayerType) so they pass straight to the driver, and mirror
 * the carrier shipment defaults (see CarrierShipmentDefaults::payerType).
 * A null payer on the order means "inherit the carrier default".
 */
enum DeliveryPayerType: string
{
	case SENDER = 'Sender';
	case RECIPIENT = 'Recipient';
	case THIRD_PERSON = 'ThirdPerson';

	/** Translation key reused from the carrier defaults form. */
	public function labelKey(): string
	{
		return match ($this) {
			self::SENDER => 'delivery.defaults.option.payer_type.sender',
			self::RECIPIENT => 'delivery.defaults.option.payer_type.recipient',
			self::THIRD_PERSON => 'delivery.defaults.option.payer_type.third_person',
		};
	}
}
