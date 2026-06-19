<?php

namespace App\Service\Storefront\Catalog;

use App\Dto\Storefront\AvailabilityDto;

/**
 * Single source of truth for storefront availability: maps aggregate available quantity plus
 * the store backorder policy and product manufacturability to a status, shared by the catalog
 * assembler and the checkout preview so they never diverge.
 */
final class CatalogAvailability
{
	public const STATUS_IN_STOCK = 'in_stock';
	public const STATUS_BACKORDER = 'backorder';
	public const STATUS_PRODUCTION = 'production';
	public const STATUS_UNAVAILABLE = 'unavailable';

	private const QUANTITY_DECIMALS = 4;

	public static function status(float $available, bool $allowBackorders, bool $canManufacture): string
	{
		if ($available > 0) {
			return self::STATUS_IN_STOCK;
		}

		if ($allowBackorders) {
			return self::STATUS_BACKORDER;
		}

		if ($canManufacture) {
			return self::STATUS_PRODUCTION;
		}

		return self::STATUS_UNAVAILABLE;
	}

	public static function dto(string|float $available, bool $allowBackorders, bool $canManufacture): AvailabilityDto
	{
		return new AvailabilityDto(
			self::status((float) $available, $allowBackorders, $canManufacture),
			StorefrontCatalogFormatter::decimal($available, self::QUANTITY_DECIMALS),
			$allowBackorders,
			$canManufacture,
		);
	}
}
