<?php

namespace App\Service\Delivery\Provider;

use App\Service\Delivery\Exception\DeliveryProviderNotFoundException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Resolves the {@see DeliveryProviderInterface} adapter for a carrier code.
 * Mirrors the tagged-iterator registry pattern used by WorkflowRegistry.
 */
class DeliveryProviderRegistry
{
	/**
	 * @param iterable<DeliveryProviderInterface> $providers
	 */
	public function __construct(
		#[AutowireIterator('app.delivery_provider')]
		private readonly iterable $providers,
	)
	{
	}

	public function has(string $code): bool
	{
		return $this->find($code) !== null;
	}

	public function getOrNull(string $code): ?DeliveryProviderInterface
	{
		return $this->find($code);
	}

	public function get(string $code): DeliveryProviderInterface
	{
		return $this->find($code) ?? throw DeliveryProviderNotFoundException::forCode($code);
	}

	/**
	 * Returns the provider for a code if it supports structured address lookup,
	 * otherwise null (carrier offers no city/warehouse picker).
	 */
	public function getAddressProvider(string $code): ?DeliveryAddressProviderInterface
	{
		$provider = $this->find($code);

		return $provider instanceof DeliveryAddressProviderInterface ? $provider : null;
	}

	/**
	 * Returns the provider for a code if it supports listing sender contact persons,
	 * otherwise null (carrier offers no contact picker).
	 */
	public function getContactProvider(string $code): ?DeliveryContactProviderInterface
	{
		$provider = $this->find($code);

		return $provider instanceof DeliveryContactProviderInterface ? $provider : null;
	}

	/**
	 * Returns the provider for a code if it supports listing sender counterparties,
	 * otherwise null (carrier offers no sender picker).
	 */
	public function getSenderProvider(string $code): ?DeliverySenderProviderInterface
	{
		$provider = $this->find($code);

		return $provider instanceof DeliverySenderProviderInterface ? $provider : null;
	}

	private function find(string $code): ?DeliveryProviderInterface
	{
		foreach ($this->providers as $provider) {
			if ($provider->getCode() === $code) {
				return $provider;
			}
		}

		return null;
	}
}
