<?php

namespace App\Tests\Service\Delivery;

use App\Entity\User\User;
use App\Entity\Warehouse;
use App\Security\PermissionCatalog;
use App\Security\PermissionChecker;
use App\Service\Delivery\DispatchAccessChecker;
use App\Service\Delivery\Exception\ShippingDeclarationException;
use PHPUnit\Framework\TestCase;

class DispatchAccessCheckerTest extends TestCase
{
	public function testResponsibleCanOperateWarehouse(): void
	{
		$user = (new User())->setEmail('responsible@example.com');
		$warehouse = (new Warehouse())->setName('WH')->addResponsible($user);

		$this->checker()->assertCanOperate($user, $warehouse);
		self::addToAssertionCount(1);
	}

	public function testUnassignedUserCannotOperateWarehouse(): void
	{
		$this->expectException(ShippingDeclarationException::class);
		$this->checker()->assertCanOperate(
			(new User())->setEmail('other@example.com'),
			(new Warehouse())->setName('WH'),
		);
	}

	private function checker(): DispatchAccessChecker
	{
		return new DispatchAccessChecker(new PermissionChecker(new PermissionCatalog()));
	}
}
