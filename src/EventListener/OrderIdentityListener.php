<?php

namespace App\EventListener;

use App\Entity\Order;
use App\Service\Catalog\PublicIdGenerator;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/**
 * Keeps the stable public order identifier populated for every persist path, including
 * fixtures and legacy tests that construct Order directly instead of using OrderManager.
 */
#[AsEntityListener(event: Events::prePersist, entity: Order::class)]
final class OrderIdentityListener
{
	public function __construct(private readonly PublicIdGenerator $publicIds)
	{
	}

	public function prePersist(Order $order): void
	{
		if (!$order->getPublicId()) {
			$order->setPublicId($this->publicIds->generate());
		}
	}
}
