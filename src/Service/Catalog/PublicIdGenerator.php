<?php

namespace App\Service\Catalog;

/**
 * Generates opaque stable public identifiers for catalog resources exposed to the
 * storefront API. Format matches the rest of the project: 32 lowercase hex characters.
 */
final class PublicIdGenerator
{
	public function generate(): string
	{
		return bin2hex(random_bytes(16));
	}
}
