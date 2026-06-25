<?php

namespace App\EventSubscriber;

use App\Entity\User\User;
use Sentry\SentrySdk;
use Sentry\State\Scope;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Attaches the authenticated admin/manager as Sentry user context so issues are attributable.
 * Runs on the controller event (after the firewall has resolved the token) and is a no-op when
 * the Sentry client is inactive (dev/test or no DSN), so it never touches non-prod requests.
 */
class SentryUserContextSubscriber implements EventSubscriberInterface
{
	public function __construct(
		private readonly Security $security,
	)
	{
	}

	public static function getSubscribedEvents(): array
	{
		return [
			KernelEvents::CONTROLLER => 'enrichScope',
		];
	}

	public function enrichScope(ControllerEvent $event): void
	{
		// Sending is enabled only when a DSN is configured (prod/stage); skip otherwise.
		$client = SentrySdk::getCurrentHub()->getClient();
		if ($client === null || $client->getOptions()->getDsn() === null) {
			return;
		}

		$user = $this->security->getUser();
		if (!$user instanceof User) {
			return;
		}

		SentrySdk::getCurrentHub()->configureScope(function (Scope $scope) use ($user): void {
			$scope->setUser([
				'id' => (string) $user->getId(),
				'email' => $user->getEmail(),
				'username' => $user->getNickname() ?? $user->getUserIdentifier(),
			]);
			$scope->setTag('user.roles', implode(',', $user->getLegacyRoles()));
		});
	}
}
