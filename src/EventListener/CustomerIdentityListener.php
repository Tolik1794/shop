<?php

namespace App\EventListener;

use App\Entity\Customer;
use App\Service\Catalog\PublicIdGenerator;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/**
 * Keeps the stable public customer identifier populated for every persist path, including
 * the storefront order handler, fixtures and tests that construct Customer directly instead
 * of going through a manager.
 */
#[AsEntityListener(event: Events::prePersist, entity: Customer::class)]
final class CustomerIdentityListener
{
	public function __construct(private readonly PublicIdGenerator $publicIds)
	{
	}

	public function prePersist(Customer $customer): void
	{
		if (!$customer->getPublicId()) {
			$customer->setPublicId($this->publicIds->generate());
		}
	}
}
