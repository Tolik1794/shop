<?php

namespace App\Tests\Service\Storefront;

use App\Validator\Constraints\StorefrontWebhookUrl;
use App\Validator\Constraints\StorefrontWebhookUrlValidator;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

final class StorefrontWebhookUrlValidatorTest extends ConstraintValidatorTestCase
{
	protected function createValidator(): StorefrontWebhookUrlValidator
	{
		return new StorefrontWebhookUrlValidator('prod');
	}

	public function testProductionAcceptsHttpsWithTld(): void
	{
		$this->validator->validate('https://storefront.example/webhooks/catalog', new StorefrontWebhookUrl());

		$this->assertNoViolation();
	}

	public function testProductionRejectsHttpDevUrl(): void
	{
		$constraint = new StorefrontWebhookUrl();
		$this->validator->validate('http://host.docker.internal:3000/api/webhooks/storefront/catalog', $constraint);

		$this->buildViolation($constraint->message)->assertRaised();
	}

	public function testDevAcceptsOnlyExpectedDockerHostAndPort(): void
	{
		$this->validator = new StorefrontWebhookUrlValidator('dev');
		$this->validator->initialize($this->context);
		$constraint = new StorefrontWebhookUrl();

		$this->validator->validate('http://host.docker.internal:3000/api/webhooks/storefront/catalog', $constraint);
		$this->assertNoViolation();

		$this->validator->validate('http://localhost:3000/api/webhooks/storefront/catalog', $constraint);
		$this->buildViolation($constraint->message)->assertRaised();
	}
}
