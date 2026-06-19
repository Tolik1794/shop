<?php

namespace App\Validator\Constraints;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class StorefrontWebhookUrlValidator extends ConstraintValidator
{
	public function __construct(
		#[Autowire('%kernel.environment%')]
		private readonly string $environment,
	) {
	}

	public function validate(mixed $value, Constraint $constraint): void
	{
		if (!$constraint instanceof StorefrontWebhookUrl) {
			throw new UnexpectedTypeException($constraint, StorefrontWebhookUrl::class);
		}

		if ($value === null || $value === '') {
			return;
		}

		if (!is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
			$this->violation($constraint);

			return;
		}

		$parts = parse_url($value);
		$scheme = strtolower((string) ($parts['scheme'] ?? ''));
		$host = strtolower((string) ($parts['host'] ?? ''));
		$port = $parts['port'] ?? null;

		if ($scheme === 'https' && str_contains($host, '.')) {
			return;
		}

		if ($this->environment === 'dev'
			&& $scheme === 'http'
			&& $host === 'host.docker.internal'
			&& $port === 3000) {
			return;
		}

		$this->violation($constraint);
	}

	private function violation(StorefrontWebhookUrl $constraint): void
	{
		$this->context->buildViolation($constraint->message)->addViolation();
	}
}
