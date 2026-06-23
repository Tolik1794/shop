<?php

namespace App\Service\Storefront\Delivery;

use App\Entity\Store;
use App\Service\Delivery\Cost\DeliveryCostPackage;

/**
 * Resolves the sending warehouse(s) a storefront cart ships from, grouped into delivery cost
 * packages (one per warehouse) for {@see \App\Service\Delivery\Cost\DeliveryCostCalculator}.
 *
 * Unlike the admin order form — where each line carries the warehouse the operator picked —
 * a storefront cart has no warehouse per item, so the origin must be derived (a single store
 * sending warehouse, per-product stock availability, etc.). That policy is intentionally
 * deferred: implement this interface to enable storefront delivery cost estimation. Returning
 * an empty array means "origin not configured" and the estimator reports it as unavailable.
 */
interface StorefrontDeliveryOriginResolverInterface
{
	/**
	 * @param list<array{publicId: string, quantity: string}> $items
	 *
	 * @return DeliveryCostPackage[] one package per sending warehouse, or [] when undetermined
	 */
	public function resolvePackages(Store $store, array $items): array;
}
