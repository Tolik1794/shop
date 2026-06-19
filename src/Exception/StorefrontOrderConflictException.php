<?php

namespace App\Exception;

use RuntimeException;

final class StorefrontOrderConflictException extends RuntimeException
{
	public function __construct(
		private readonly string $conflictCode,
		string $message,
	) {
		parent::__construct($message);
	}

	public function getConflictCode(): string
	{
		return $this->conflictCode;
	}
}
