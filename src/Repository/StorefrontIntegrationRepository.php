<?php

namespace App\Repository;

use App\Entity\Store;
use App\Entity\StorefrontIntegration;
use App\Enum\StorefrontIntegrationStatus;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StorefrontIntegration>
 */
class StorefrontIntegrationRepository extends ServiceEntityRepository
{
	public function __construct(ManagerRegistry $registry)
	{
		parent::__construct($registry, StorefrontIntegration::class);
	}

	public function findByStoreQB(Store $store): QueryBuilder
	{
		return $this->createQueryBuilder('integration')
			->where('integration.store = :store')
			->setParameter('store', $store);
	}

	public function findOneForStore(int $id, Store $store): ?StorefrontIntegration
	{
		return $this->findOneBy(['id' => $id, 'store' => $store]);
	}

	public function findOneByPublicId(string $publicId): ?StorefrontIntegration
	{
		return $this->findOneBy(['publicId' => $publicId]);
	}

	/**
	 * Records the last authentication time without bumping the optimistic-lock version.
	 *
	 * A DQL update writes only last_used_at, so it never collides with a concurrent token
	 * rotation. last_used_at is non-business-critical telemetry, so this is intentional.
	 */
	public function touchLastUsedAt(int $id, DateTimeImmutable $now): void
	{
		$this->createQueryBuilder('integration')
			->update()
			->set('integration.lastUsedAt', ':now')
			->where('integration.id = :id')
			->setParameter('now', $now)
			->setParameter('id', $id)
			->getQuery()
			->execute();
	}

	/**
	 * Active integrations with a webhook URL whose backoff gate has elapsed.
	 *
	 * @return StorefrontIntegration[]
	 */
	public function findActiveWithWebhookDue(DateTimeImmutable $now): array
	{
		return $this->createQueryBuilder('integration')
			->where('integration.status = :active')
			->andWhere('integration.webhookUrl IS NOT NULL')
			->andWhere('integration.webhookNextAttemptAt IS NULL OR integration.webhookNextAttemptAt <= :now')
			->setParameter('active', StorefrontIntegrationStatus::ACTIVE)
			->setParameter('now', $now)
			->orderBy('integration.id', 'ASC')
			->getQuery()
			->getResult();
	}

	/**
	 * All active webhook subscribers regardless of the backoff gate. Used by the health command
	 * to measure backlog, sync lag and webhook failure state across every subscriber.
	 *
	 * @return StorefrontIntegration[]
	 */
	public function findActiveWithWebhook(): array
	{
		return $this->createQueryBuilder('integration')
			->where('integration.status = :active')
			->andWhere('integration.webhookUrl IS NOT NULL')
			->setParameter('active', StorefrontIntegrationStatus::ACTIVE)
			->orderBy('integration.id', 'ASC')
			->getQuery()
			->getResult();
	}

	/**
	 * Atomically claims an integration for delivery by setting a lease on the next-attempt
	 * gate. Returns true only if this caller won the claim (guards against concurrent cron
	 * runs). Partial DQL update — does not bump the optimistic-lock version.
	 */
	public function claimWebhook(int $id, DateTimeImmutable $leaseUntil, DateTimeImmutable $now): bool
	{
		$affected = $this->createQueryBuilder('integration')
			->update()
			->set('integration.webhookNextAttemptAt', ':lease')
			->where('integration.id = :id')
			->andWhere('integration.webhookNextAttemptAt IS NULL OR integration.webhookNextAttemptAt <= :now')
			->setParameter('lease', $leaseUntil)
			->setParameter('now', $now)
			->setParameter('id', $id)
			->getQuery()
			->execute();

		return $affected > 0;
	}

	public function markWebhookDelivered(int $id, int $deliveredSeq, DateTimeImmutable $now): void
	{
		$this->createQueryBuilder('integration')
			->update()
			->set('integration.webhookDeliveredSeq', ':seq')
			->set('integration.webhookFailedAttempts', '0')
			->set('integration.webhookNextAttemptAt', 'NULL')
			->set('integration.webhookLastError', 'NULL')
			->set('integration.webhookLastDeliveredAt', ':now')
			->where('integration.id = :id')
			->setParameter('seq', $deliveredSeq)
			->setParameter('now', $now)
			->setParameter('id', $id)
			->getQuery()
			->execute();
	}

	public function markWebhookFailed(int $id, int $failedAttempts, DateTimeImmutable $nextAttemptAt, string $error): void
	{
		$this->createQueryBuilder('integration')
			->update()
			->set('integration.webhookFailedAttempts', ':attempts')
			->set('integration.webhookNextAttemptAt', ':nextAttemptAt')
			->set('integration.webhookLastError', ':error')
			->where('integration.id = :id')
			->setParameter('attempts', $failedAttempts)
			->setParameter('nextAttemptAt', $nextAttemptAt)
			->setParameter('error', mb_substr($error, 0, 1000))
			->setParameter('id', $id)
			->getQuery()
			->execute();
	}
}
