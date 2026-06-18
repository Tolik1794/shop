<?php

namespace App\Service\Storefront;

use InvalidArgumentException;

final class StorefrontAllowlistParser
{
	/**
	 * @return string[]
	 */
	public function parseIps(?string $value): array
	{
		$values = $this->lines($value);

		foreach ($values as $ip) {
			if (!$this->isIpOrCidr($ip)) {
				throw new InvalidArgumentException(sprintf('Invalid IP address or CIDR: %s', $ip));
			}
		}

		return $values;
	}

	/**
	 * @return string[]
	 */
	public function parseOrigins(?string $value): array
	{
		$values = $this->lines($value);

		foreach ($values as $origin) {
			$parts = parse_url($origin);
			if (
				!is_array($parts)
				|| !in_array($parts['scheme'] ?? null, ['http', 'https'], true)
				|| empty($parts['host'])
				|| isset($parts['path']) && $parts['path'] !== ''
				|| isset($parts['query'])
				|| isset($parts['fragment'])
				|| isset($parts['user'])
				|| isset($parts['pass'])
			) {
				throw new InvalidArgumentException(sprintf('Invalid origin: %s', $origin));
			}
		}

		return $values;
	}

	/** @return string[] */
	private function lines(?string $value): array
	{
		return array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', (string) $value) ?: []))));
	}

	private function isIpOrCidr(string $value): bool
	{
		[$ip, $prefix] = array_pad(explode('/', $value, 2), 2, null);
		$version = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 4
			: (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 6 : 0);

		if ($version === 0) {
			return false;
		}

		if ($prefix === null) {
			return true;
		}

		return ctype_digit($prefix) && (int) $prefix >= 0 && (int) $prefix <= ($version === 4 ? 32 : 128);
	}
}
