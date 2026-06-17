<?php

namespace App\Enum;

/**
 * Carrier-side lifecycle of a shipping declaration (waybill / ТТН).
 *
 * The status is driven externally by the carrier API, not by user-triggered
 * transitions, so it intentionally does not use the workflow engine.
 */
enum ShippingDeclarationStatus: string
{
	/** Declaration row reserved locally, carrier request not yet confirmed. */
	case PENDING = 'pending';
	/** Carrier accepted the declaration and returned a waybill number. */
	case CREATED = 'created';
	/** Parcel is in transit according to the carrier. */
	case IN_TRANSIT = 'in_transit';
	/** Parcel delivered to the recipient. */
	case DELIVERED = 'delivered';
	/** Parcel returned to the sender. */
	case RETURNED = 'returned';
	/** Declaration was canceled (locally and/or at the carrier). */
	case CANCELED = 'canceled';
	/** Waybill was deleted or no longer exists at the carrier (e.g. removed in the carrier cabinet). */
	case DELETED = 'deleted';
	/** Carrier rejected the declaration request. */
	case FAILED = 'failed';

	/**
	 * Statuses that count as an active declaration occupying a shipment document,
	 * i.e. a new declaration must not be generated while one of these exists.
	 *
	 * @return list<self>
	 */
	public static function activeStatuses(): array
	{
		return [self::PENDING, self::CREATED, self::IN_TRANSIT, self::DELIVERED, self::RETURNED];
	}

	public function isActive(): bool
	{
		return in_array($this, self::activeStatuses(), true);
	}

	/** Whether the declaration can still be canceled. */
	public function isCancelable(): bool
	{
		return in_array($this, [self::PENDING, self::CREATED, self::IN_TRANSIT], true);
	}

	/** Whether the carrier status can still change and is worth polling. */
	public function isTrackable(): bool
	{
		return in_array($this, [self::CREATED, self::IN_TRANSIT], true);
	}
}
