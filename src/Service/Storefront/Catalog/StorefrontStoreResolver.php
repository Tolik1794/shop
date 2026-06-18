<?php

namespace App\Service\Storefront\Catalog;

use App\Entity\Store;
use App\Repository\StoreRepository;
use App\Security\Storefront\StorefrontApiUser;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Loads the Store bound to the authenticated storefront integration. A missing store id or
 * row is treated as 404 (the integration points at no reachable store).
 */
final class StorefrontStoreResolver
{
	public function __construct(private readonly StoreRepository $stores)
	{
	}

	public function resolve(StorefrontApiUser $user): Store
	{
		$storeId = $user->getStoreId();
		$store = $storeId !== null ? $this->stores->find($storeId) : null;

		if (!$store instanceof Store) {
			throw new NotFoundHttpException('Store not found for this integration.');
		}

		return $store;
	}
}
