<?php

namespace App\Enum;

/**
 * Kind of carrier sending point: a carrier branch/warehouse the sender drops off at,
 * or a registered pickup address the carrier collects from. Drives which external
 * reference (warehouse ref vs registered address ref) is used when building a waybill.
 */
enum CarrierSendingPointType: string
{
	/** Drop-off at a carrier branch / warehouse / postomat (uses externalAddressRef = warehouse ref). */
	case CARRIER_BRANCH = 'carrier_branch';
	/** Carrier picks up from a registered sender address (uses externalAddressRef = address ref). */
	case PICKUP_ADDRESS = 'pickup_address';
}
