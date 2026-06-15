<?php

namespace App\Service\Delivery;

use App\Entity\User\User;
use App\Entity\Warehouse;
use App\Security\PermissionChecker;
use App\Service\Delivery\Exception\ShippingDeclarationException;

/**
 * Authorizes carrier operations (generate/cancel/refresh declarations) by warehouse: an
 * operator must be a responsible of the shipment warehouse, unless they hold the
 * operate-all permission. System contexts (null actor) and background jobs bypass.
 */
final readonly class DispatchAccessChecker
{
	public function __construct(private PermissionChecker $permissionChecker)
	{
	}

	public function assertCanOperate(?User $actor, Warehouse $warehouse): void
	{
		// Null is the explicit system context used by background jobs and service tests.
		if ($actor === null || $this->permissionChecker->isGranted($actor, 'delivery.dispatch.operate_all')) {
			return;
		}

		if (!$warehouse->getResponsibles()->contains($actor)) {
			throw ShippingDeclarationException::dispatchAccessDenied();
		}
	}

	/**
	 * Fallback for historical declarations that have no sending point (and therefore no
	 * resolvable warehouse): only operate-all may proceed.
	 */
	public function assertCanOperateLegacy(?User $actor): void
	{
		if ($actor === null || $this->permissionChecker->isGranted($actor, 'delivery.dispatch.operate_all')) {
			return;
		}

		throw ShippingDeclarationException::dispatchAccessDenied();
	}
}
