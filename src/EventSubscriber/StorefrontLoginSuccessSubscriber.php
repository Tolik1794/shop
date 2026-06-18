<?php

namespace App\EventSubscriber;

use App\Repository\StorefrontIntegrationRepository;
use App\Security\Storefront\StorefrontApiUser;
use DateTimeImmutable;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Records lastUsedAt after a successful Storefront API authentication.
 *
 * The write is throttled so a busy client does not issue one UPDATE per request, and goes
 * through a version-safe DQL update (see StorefrontIntegrationRepository::touchLastUsedAt).
 */
final class StorefrontLoginSuccessSubscriber implements EventSubscriberInterface
{
	private const FIREWALL = 'storefront_api';
	private const THROTTLE_SECONDS = 60;

	public function __construct(private readonly StorefrontIntegrationRepository $integrations)
	{
	}

	public static function getSubscribedEvents(): array
	{
		return [
			LoginSuccessEvent::class => 'onLoginSuccess',
		];
	}

	public function onLoginSuccess(LoginSuccessEvent $event): void
	{
		if ($event->getFirewallName() !== self::FIREWALL) {
			return;
		}

		$user = $event->getUser();
		if (!$user instanceof StorefrontApiUser) {
			return;
		}

		$now = new DateTimeImmutable();
		$lastUsedAt = $user->getLastUsedAt();
		if ($lastUsedAt !== null && ($now->getTimestamp() - $lastUsedAt->getTimestamp()) < self::THROTTLE_SECONDS) {
			return;
		}

		$this->integrations->touchLastUsedAt($user->getIntegrationId(), $now);
	}
}
