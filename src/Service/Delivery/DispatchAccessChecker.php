<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\DispatchLocation;
use App\Entity\User\User;
use App\Security\PermissionChecker;
use App\Service\Delivery\Exception\ShippingDeclarationException;

final readonly class DispatchAccessChecker
{
	public function __construct(private PermissionChecker $permissionChecker)
	{
	}

	public function assertCanOperate(?User $actor, DispatchLocation $location): void
	{
		// Null is the explicit system context used by background jobs and service tests.
		if ($actor === null || $this->permissionChecker->isGranted($actor, 'delivery.dispatch.operate_all')) {
			return;
		}

		if (!$location->getResponsibles()->contains($actor)) {
			throw ShippingDeclarationException::dispatchAccessDenied();
		}
	}

	public function assertCanOperateLegacy(?User $actor): void
	{
		if ($actor === null || $this->permissionChecker->isGranted($actor, 'delivery.dispatch.operate_all')) {
			return;
		}

		throw ShippingDeclarationException::dispatchAccessDenied();
	}
}
