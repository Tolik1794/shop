<?php

namespace App\Enum;

enum ProductSearchContext
{
	case ORDER;
	case PURCHASE;
	case PRODUCTION_OUTPUT;
	case PRODUCTION_MATERIAL;
}
