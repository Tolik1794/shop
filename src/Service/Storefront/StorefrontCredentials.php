<?php

namespace App\Service\Storefront;

final readonly class StorefrontCredentials
{
	public function __construct(
		public string $accessToken,
		public ?string $webhookSecret = null,
	)
	{
	}
}
