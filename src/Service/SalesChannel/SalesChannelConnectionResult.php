<?php

namespace App\Service\SalesChannel;

/** Safe connection result: no credentials, response body or exception details. */
final readonly class SalesChannelConnectionResult
{
	public function __construct(
		public bool $successful,
		public ?int $httpStatus,
		public int $durationMs,
		public ?string $errorCode = null,
	) {
	}
}
