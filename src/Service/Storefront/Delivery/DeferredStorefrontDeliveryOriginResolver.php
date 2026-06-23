<?php

namespace App\Service\Storefront\Delivery;

use App\Entity\Store;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * Placeholder origin resolver: returns no packages, so storefront delivery cost is reported as
 * unavailable until the sending-warehouse policy is implemented.
 *
 * Replace (or decorate) this with a real implementation — for example a single configured store
 * sending warehouse, or per-product stock-based grouping — to enable storefront delivery
 * estimation. The rest of the pipeline (estimator, calculator, checkout preview response) is
 * already wired and needs no further changes.
 */
#[AsAlias(StorefrontDeliveryOriginResolverInterface::class)]
final readonly class DeferredStorefrontDeliveryOriginResolver implements StorefrontDeliveryOriginResolverInterface
{
	public function resolvePackages(Store $store, array $items): array
	{
		return [];
	}
}
