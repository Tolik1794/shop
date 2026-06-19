<?php

namespace App\EventSubscriber;

use App\Exception\ConcurrencyConflictException;
use App\Exception\StorefrontOrderConflictException;
use App\Exception\StorefrontOrderValidationException;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Throwable;

/**
 * Renders every Storefront API error as RFC 9457 application/problem+json.
 *
 * Runs after the security firewall's exception listener (priority 1): a 401 entry-point
 * response stops propagation before us, while an access-denied case reaches us already
 * converted to AccessDeniedHttpException, which we map to 403. Admin/HTML error handling
 * is untouched because the subscriber only acts on the storefront path.
 */
final class StorefrontApiExceptionSubscriber implements EventSubscriberInterface
{
	public function __construct(
		private readonly ProblemDetailsFactory $problems,
		private readonly LoggerInterface $storefrontLogger,
		private readonly Security $security,
		#[Autowire('%kernel.debug%')]
		private readonly bool $debug,
	) {
	}

	public static function getSubscribedEvents(): array
	{
		// Priority 0: after the security ExceptionListener (1), before the framework
		// ErrorListener (-128).
		return [
			KernelEvents::EXCEPTION => ['onKernelException', 0],
		];
	}

	public function onKernelException(ExceptionEvent $event): void
	{
		$request = $event->getRequest();
		if (!StorefrontApiRequest::matches($request)) {
			return;
		}

		$throwable = $event->getThrowable();
		$requestId = StorefrontApiRequest::requestId($request);

		$response = $this->renderProblem($throwable, $requestId);

		if ($throwable instanceof HttpExceptionInterface) {
			$response->headers->add($throwable->getHeaders());
		}

		$this->logEvent($throwable, $requestId, $response->getStatusCode());

		$event->setResponse($response);
	}

	/**
	 * Emits an operational log for business-relevant failures (duplicate/conflicting orders,
	 * checkout validation, server errors). Routine 404/403/4xx client errors are not logged to
	 * keep the stream signal-rich. The context is a whitelist — never the token, secret or PII.
	 */
	private function logEvent(Throwable $throwable, string $requestId, int $status): void
	{
		$context = ['requestId' => $requestId, 'status' => $status] + $this->principalContext();

		if ($throwable instanceof StorefrontOrderConflictException) {
			$this->storefrontLogger->warning('Storefront order request conflicts with checkout state', [
				'event' => 'order.duplicate_or_conflict',
				'code' => $throwable->getConflictCode(),
			] + $context);

			return;
		}

		if ($throwable instanceof StorefrontOrderValidationException) {
			$this->storefrontLogger->warning('Storefront checkout/order validation failed', [
				'event' => 'checkout.validation_failed',
				'violations' => count($throwable->getViolations()),
			] + $context);

			return;
		}

		if ($throwable instanceof ConcurrencyConflictException) {
			$this->storefrontLogger->warning('Storefront request hit a concurrency conflict', [
				'event' => 'order.concurrency_conflict',
			] + $context);

			return;
		}

		if ($status >= Response::HTTP_INTERNAL_SERVER_ERROR) {
			$this->storefrontLogger->error('Storefront API server error', [
				'event' => 'api.server_error',
				'exception' => $throwable::class,
			] + $context);
		}
	}

	/**
	 * @return array{integration?: string}
	 */
	private function principalContext(): array
	{
		$user = $this->security->getUser();

		return $user instanceof StorefrontApiUser ? ['integration' => $user->getPublicId()] : [];
	}

	private function renderProblem(Throwable $throwable, string $requestId): JsonResponse
	{
		if ($throwable instanceof AccessDeniedHttpException) {
			return $this->problems->create(
				Response::HTTP_FORBIDDEN,
				'integration_inactive',
				'Integration is inactive or not permitted.',
				$requestId,
			);
		}

		if ($throwable instanceof NotFoundHttpException) {
			return $this->problems->create(
				Response::HTTP_NOT_FOUND,
				'resource_not_found',
				'Resource not found.',
				$requestId,
			);
		}

		if ($throwable instanceof ConcurrencyConflictException) {
			return $this->problems->create(
				Response::HTTP_CONFLICT,
				'conflict',
				'The request conflicts with the current resource state.',
				$requestId,
			);
		}

		if ($throwable instanceof StorefrontOrderConflictException) {
			return $this->problems->create(
				Response::HTTP_CONFLICT,
				$throwable->getConflictCode(),
				'The order request conflicts with the current checkout state.',
				$requestId,
			);
		}

		if ($throwable instanceof StorefrontOrderValidationException) {
			return $this->problems->validation($requestId, $throwable->getViolations());
		}

		if ($throwable instanceof HttpExceptionInterface) {
			$status = $throwable->getStatusCode();

			return $this->problems->create(
				$status,
				self::HTTP_CODES[$status] ?? 'http_error',
				Response::$statusTexts[$status] ?? 'HTTP error.',
				$requestId,
			);
		}

		return $this->problems->create(
			Response::HTTP_INTERNAL_SERVER_ERROR,
			'internal_error',
			'Internal server error.',
			$requestId,
			// Never leak internal messages or stack traces outside debug.
			$this->debug ? $throwable->getMessage() : null,
		);
	}

	private const HTTP_CODES = [
		Response::HTTP_BAD_REQUEST => 'bad_request',
		Response::HTTP_METHOD_NOT_ALLOWED => 'method_not_allowed',
		Response::HTTP_NOT_ACCEPTABLE => 'not_acceptable',
		Response::HTTP_UNSUPPORTED_MEDIA_TYPE => 'unsupported_media_type',
		Response::HTTP_TOO_MANY_REQUESTS => 'rate_limited',
		Response::HTTP_SERVICE_UNAVAILABLE => 'service_unavailable',
	];
}
