<?php

namespace App\Manager;

use App\Dto\SalesChannelInput;
use App\Entity\SalesChannel;
use App\Entity\Store;
use App\Exception\ConcurrencyConflictException;
use App\Service\Concurrency\ConcurrencyGuard;
use App\Service\Delivery\CredentialCipher;
use App\Service\ExternalApi\ExternalApiRequestContext;
use App\Service\SalesChannel\SalesChannelConnectionChecker;
use App\Service\SalesChannel\SalesChannelConnectionResult;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use SensitiveParameter;

final class SalesChannelManager
{
	public function __construct(
		private readonly EntityManagerInterface $entityManager,
		private readonly ConcurrencyGuard $guard,
		private readonly CredentialCipher $cipher,
		private readonly SalesChannelConnectionChecker $checker,
	) {
	}

	public function create(Store $store, #[SensitiveParameter] SalesChannelInput $input): SalesChannel
	{
		return $this->entityManager->wrapInTransaction(function () use ($store, $input): SalesChannel {
			$channel = (new SalesChannel())->setStore($store);
			$this->apply($channel, $input);
			$this->entityManager->persist($channel);
			$this->entityManager->flush();

			return $channel;
		});
	}

	public function update(SalesChannel $channel, #[SensitiveParameter] SalesChannelInput $input, mixed $version): void
	{
		try {
			$this->entityManager->wrapInTransaction(function () use ($channel, $input, $version): void {
				$this->guard->lock($channel);
				$this->guard->assertSubmittedVersion($channel, $version);
				$this->apply($channel, $input);
				$this->entityManager->flush();
			});
		} catch (OptimisticLockException|RetryableException) {
			throw new ConcurrencyConflictException();
		}
	}

	/** HTTP is performed outside a transaction. The token and response body are not logged. */
	public function testConnection(SalesChannel $channel): SalesChannelConnectionResult
	{
		$token = $this->cipher->decrypt($channel->getEncryptedToken()) ?? '';

		return $this->checker->check($channel->getProvider(), $token, new ExternalApiRequestContext(
			store: $channel->getStore(),
			relatedEntityType: 'sales_channel',
			relatedEntityId: $channel->getId(),
			relatedEntityLabel: $channel->getName(),
		));
	}

	private function apply(SalesChannel $channel, #[SensitiveParameter] SalesChannelInput $input): void
	{
		$channel->setName($input->name)->setStatus($input->status);
		if ($input->token !== null && $input->token !== '') {
			$channel->setEncryptedToken($this->cipher->encrypt($input->token));
		}
		$channel->touch();
	}
}
