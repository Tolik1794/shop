<?php

namespace App\Security\Storefront;

use App\Entity\StorefrontIntegration;
use App\Enum\StorefrontIntegrationStatus;
use DateTimeImmutable;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Stateless security user representing an authenticated StorefrontIntegration.
 *
 * It is intentionally not the Doctrine entity: the storefront firewall is stateless and
 * only needs scalar identity plus the role that gates access. Holding scalars keeps the
 * user safe to (de)serialize and avoids leaking entity internals into the security layer.
 */
final class StorefrontApiUser implements UserInterface
{
	public const ROLE_STOREFRONT = 'ROLE_STOREFRONT';
	public const ROLE_STOREFRONT_ACTIVE = 'ROLE_STOREFRONT_ACTIVE';

	private int $integrationId;
	private string $publicId;
	private ?int $storeId;
	private StorefrontIntegrationStatus $status;
	private ?DateTimeImmutable $lastUsedAt;

	public function __construct(StorefrontIntegration $integration)
	{
		$this->integrationId = (int) $integration->getId();
		$this->publicId = (string) $integration->getPublicId();
		$this->storeId = $integration->getStore()?->getId();
		$this->status = $integration->getStatus();
		$this->lastUsedAt = $integration->getLastUsedAt();
	}

	public function getIntegrationId(): int
	{
		return $this->integrationId;
	}

	public function getPublicId(): string
	{
		return $this->publicId;
	}

	public function getStoreId(): ?int
	{
		return $this->storeId;
	}

	public function getStatus(): StorefrontIntegrationStatus
	{
		return $this->status;
	}

	public function getLastUsedAt(): ?DateTimeImmutable
	{
		return $this->lastUsedAt;
	}

	/**
	 * @return string[]
	 */
	public function getRoles(): array
	{
		$roles = [self::ROLE_STOREFRONT];

		// Only an ACTIVE integration is permitted to reach API resources. An INACTIVE
		// integration still authenticates but lacks this role, which the firewall turns
		// into a 403, matching the contract's "integration is inactive" Forbidden case.
		if ($this->status === StorefrontIntegrationStatus::ACTIVE) {
			$roles[] = self::ROLE_STOREFRONT_ACTIVE;
		}

		return $roles;
	}

	public function getUserIdentifier(): string
	{
		return $this->publicId;
	}

	public function eraseCredentials(): void
	{
	}
}
