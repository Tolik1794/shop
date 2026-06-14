<?php

namespace App\Tests\Service\Delivery;

use App\Entity\Delivery\DispatchLocation;
use App\Entity\User\User;
use App\Security\PermissionCatalog;
use App\Security\PermissionChecker;
use App\Service\Delivery\DispatchAccessChecker;
use App\Service\Delivery\Exception\ShippingDeclarationException;
use PHPUnit\Framework\TestCase;

class DispatchAccessCheckerTest extends TestCase
{
	public function testResponsibleCanOperateLocation(): void
	{
		$user = (new User())->setEmail('responsible@example.com');
		$location = (new DispatchLocation())->setName('Dispatch')->addResponsible($user);

		$this->checker()->assertCanOperate($user, $location);
		self::addToAssertionCount(1);
	}

	public function testUnassignedUserCannotOperateLocation(): void
	{
		$this->expectException(ShippingDeclarationException::class);
		$this->checker()->assertCanOperate(
			(new User())->setEmail('other@example.com'),
			(new DispatchLocation())->setName('Dispatch'),
		);
	}

	private function checker(): DispatchAccessChecker
	{
		return new DispatchAccessChecker(new PermissionChecker(new PermissionCatalog()));
	}
}
