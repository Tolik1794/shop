<?php

namespace App\Exception;

use RuntimeException;

final class StorefrontOrderValidationException extends RuntimeException
{
	/**
	 * @param list<array{path: string, message: string, code: string}> $violations
	 */
	public function __construct(private readonly array $violations)
	{
		parent::__construct('Storefront order validation failed.');
	}

	/**
	 * @return list<array{path: string, message: string, code: string}>
	 */
	public function getViolations(): array
	{
		return $this->violations;
	}
}
