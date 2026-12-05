<?php

namespace App\Manager;

use App\Entity\Customer;
use App\Entity\Store;
use App\Repository\CustomerRepository;
use App\Service\Lifecycle\ReferenceArchivePolicy;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

class CustomerManager extends AbstractManager
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly ReferenceArchivePolicy $referenceArchivePolicy,
	)
	{
	}

	public function getRepository(): CustomerRepository
	{
		return $this->entityManager->getRepository(Customer::class);
	}

	public function softDelete(Customer $customer): void
	{
		$this->referenceArchivePolicy->archive($customer);
		$this->save($customer);
	}

	public function saveWithUniquePhone(Customer $customer, Store $store): bool
	{
		$phone = $customer->getPhone();
		$existingCustomer = $phone === null ? null : $this->getRepository()->findOneAvailableByStoreAndPhone($store, $phone);

		if ($existingCustomer !== null && $existingCustomer->getId() !== $customer->getId()) {
			return false;
		}

		try {
			$this->save($customer);
		} catch (UniqueConstraintViolationException $exception) {
			if (!str_contains($exception->getMessage(), '"uniq_customer_store_phone"')) {
				throw $exception;
			}

			return false;
		}

		return true;
	}

	public function getEntityManager(): EntityManagerInterface
	{
		return $this->entityManager;
	}
}
