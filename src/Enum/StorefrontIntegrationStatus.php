<?php

namespace App\Enum;

enum StorefrontIntegrationStatus: string
{
	case ACTIVE = 'active';
	case INACTIVE = 'inactive';
	case REVOKED = 'revoked';

	/**
	 * @return self[]
	 */
	public static function editableCases(): array
	{
		return [self::ACTIVE, self::INACTIVE];
	}
}
