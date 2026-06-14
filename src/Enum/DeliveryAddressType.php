<?php

namespace App\Enum;

/**
 * Kind of delivery destination chosen on an order. Drives the address picker UI
 * and which carrier endpoint is queried (branch vs postomat).
 */
enum DeliveryAddressType: string
{
	/** Carrier branch / отделение. */
	case WAREHOUSE = 'warehouse';
	/** Parcel locker / поштомат. */
	case POSTOMAT = 'postomat';
	/** Courier delivery to the recipient address. */
	case COURIER = 'courier';
	/** Free-text address (carrier without address API or manual entry). */
	case MANUAL = 'manual';
}
