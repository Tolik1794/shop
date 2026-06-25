<?php

namespace App\Service\Observability;

use Sentry\Breadcrumb;
use Sentry\SentrySdk;

use function Sentry\addBreadcrumb;

/**
 * Records Sentry breadcrumbs for key business actions so an eventual error carries the trail of
 * what led to it. A no-op when the Sentry client is inactive (dev/test or no DSN), so callers can
 * record unconditionally without guarding for the environment.
 */
final class SentryBreadcrumbRecorder
{
	/**
	 * @param array<string, mixed> $data
	 */
	public function record(string $category, string $message, array $data = [], string $level = Breadcrumb::LEVEL_INFO): void
	{
		// The bundle always instantiates a client; sending is enabled only when a DSN is configured
		// (prod/stage). Gate on the DSN so dev/test stay untouched.
		$client = SentrySdk::getCurrentHub()->getClient();
		if ($client === null || $client->getOptions()->getDsn() === null) {
			return;
		}

		addBreadcrumb(new Breadcrumb($level, Breadcrumb::TYPE_DEFAULT, $category, $message, $data));
	}
}
