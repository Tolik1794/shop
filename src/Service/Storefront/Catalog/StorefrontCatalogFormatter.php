<?php

namespace App\Service\Storefront\Catalog;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Formatting helpers shared by the storefront catalog DTOs: ISO 8601 UTC timestamps and
 * machine-parseable decimal strings (dot separator, no thousands grouping).
 */
final class StorefrontCatalogFormatter
{
	public static function utc(DateTimeImmutable $value): string
	{
		return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
	}

	public static function decimal(string|float|int|null $value, int $decimals): string
	{
		return number_format((float) $value, max(0, $decimals), '.', '');
	}
}
