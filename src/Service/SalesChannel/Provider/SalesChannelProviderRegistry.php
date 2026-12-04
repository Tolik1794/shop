<?php

namespace App\Service\SalesChannel\Provider;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final class SalesChannelProviderRegistry
{
	/** @param iterable<SalesChannelProviderInterface> $providers */
	public function __construct(
		#[AutowireIterator('app.sales_channel_provider')]
		private readonly iterable $providers,
	) {
	}

	public function getOrNull(string $code): ?SalesChannelProviderInterface
	{
		foreach ($this->providers as $provider) {
			if ($provider->getCode() === $code) {
				return $provider;
			}
		}

		return null;
	}
}
