<?php

namespace App\Service\Storefront;

final readonly class StorefrontToken
{
	public function __construct(
		public string $publicId,
		public string $plaintext,
		public string $hash,
	)
	{
	}
}
