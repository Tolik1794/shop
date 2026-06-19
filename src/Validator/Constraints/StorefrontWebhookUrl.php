<?php

namespace App\Validator\Constraints;

use Attribute;
use Symfony\Component\Validator\Constraint;

#[Attribute(Attribute::TARGET_PROPERTY)]
final class StorefrontWebhookUrl extends Constraint
{
	public string $message = 'The webhook URL must use HTTPS. In dev, only http://host.docker.internal:3000 is allowed.';
}
