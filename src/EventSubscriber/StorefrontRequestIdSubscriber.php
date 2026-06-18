<?php

namespace App\EventSubscriber;

use App\Service\Storefront\StorefrontApiRequest;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Establishes an X-Request-Id correlation value for every Storefront API request and
 * echoes it on the response (including error responses, which also pass through RESPONSE).
 */
final class StorefrontRequestIdSubscriber implements EventSubscriberInterface
{
	public static function getSubscribedEvents(): array
	{
		return [
			// Run before routing/firewall so the id exists even when an early exception
			// (404, auth entry point) is rendered.
			KernelEvents::REQUEST => ['onKernelRequest', 512],
			KernelEvents::RESPONSE => 'onKernelResponse',
		];
	}

	public function onKernelRequest(RequestEvent $event): void
	{
		if (!$event->isMainRequest()) {
			return;
		}

		$request = $event->getRequest();
		if (!StorefrontApiRequest::matches($request)) {
			return;
		}

		$requestId = StorefrontApiRequest::resolveIncoming(
			$request->headers->get(StorefrontApiRequest::REQUEST_ID_HEADER),
		);
		$request->attributes->set(StorefrontApiRequest::REQUEST_ID_ATTRIBUTE, $requestId);
	}

	public function onKernelResponse(ResponseEvent $event): void
	{
		if (!$event->isMainRequest()) {
			return;
		}

		$request = $event->getRequest();
		if (!StorefrontApiRequest::matches($request)) {
			return;
		}

		$requestId = $request->attributes->get(StorefrontApiRequest::REQUEST_ID_ATTRIBUTE);
		if (is_string($requestId) && $requestId !== '') {
			$event->getResponse()->headers->set(StorefrontApiRequest::REQUEST_ID_HEADER, $requestId);
		}
	}
}
