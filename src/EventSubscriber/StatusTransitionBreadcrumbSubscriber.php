<?php

namespace App\EventSubscriber;

use App\Service\Observability\SentryBreadcrumbRecorder;
use App\Workflow\Event\StatusTransitionAppliedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Records a Sentry breadcrumb for every applied status transition (order/payment/document
 * confirm, cancel, return, complete, …). Hooks the existing domain event so no manager needs
 * editing; a no-op when Sentry is inactive via {@see SentryBreadcrumbRecorder}.
 */
class StatusTransitionBreadcrumbSubscriber implements EventSubscriberInterface
{
	public function __construct(
		private readonly SentryBreadcrumbRecorder $breadcrumbRecorder,
	)
	{
	}

	public static function getSubscribedEvents(): array
	{
		return [
			StatusTransitionAppliedEvent::class => 'onTransitionApplied',
		];
	}

	public function onTransitionApplied(StatusTransitionAppliedEvent $event): void
	{
		$result = $event->result;

		$this->breadcrumbRecorder->record('status', sprintf('Status transition: %s', $result->transitionKey), [
			'subject' => $result->entity::class,
			'from' => $result->fromStatus,
			'to' => $result->toStatus,
			'source' => $event->context->source,
		]);
	}
}
