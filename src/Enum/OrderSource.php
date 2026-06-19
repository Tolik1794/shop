<?php

namespace App\Enum;

enum OrderSource: string
{
	case ADMIN = 'admin';
	case STOREFRONT = 'storefront';
}
