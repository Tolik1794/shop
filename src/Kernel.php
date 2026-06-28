<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * Placeholder APP_SECRET values that must never reach a prod boot.
     * Defense-in-depth: the dev docker-compose ships a known dev secret, so this
     * guard fails fast if that (or an empty value) is ever used in prod.
     */
    private const PLACEHOLDER_SECRETS = ['docker-dev-secret', 'ThisTokenIsNotSoSecretChangeIt', '!ChangeMe!'];

    public function boot(): void
    {
        parent::boot();

        if ('prod' === $this->getEnvironment()) {
            $secret = $_SERVER['APP_SECRET'] ?? $_ENV['APP_SECRET'] ?? getenv('APP_SECRET');
            if (!\is_string($secret) || '' === $secret || \in_array($secret, self::PLACEHOLDER_SECRETS, true)) {
                throw new \RuntimeException('A unique APP_SECRET must be configured in prod; an empty or placeholder value was rejected.');
            }
        }
    }
}
