<?php

namespace App\Security\Storefront;

use App\Repository\StorefrontIntegrationRepository;
use App\Service\Storefront\StorefrontTokenService;
use SensitiveParameter;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Resolves a Bearer access token (sfi_<publicId>_<secret>) to a StorefrontIntegration.
 *
 * Cryptographic/lifecycle failures (malformed token, unknown integration, wrong secret,
 * revoked integration, expired rotation grace) are reported as bad credentials, which the
 * firewall turns into 401. An inactive-but-valid integration is intentionally allowed to
 * authenticate here; it is rejected later as 403 by the ROLE_STOREFRONT_ACTIVE access rule.
 */
final class StorefrontAccessTokenHandler implements AccessTokenHandlerInterface
{
	public function __construct(
		private readonly StorefrontIntegrationRepository $integrations,
		private readonly StorefrontTokenService $tokens,
	) {
	}

	public function getUserBadgeFrom(#[SensitiveParameter] string $accessToken): UserBadge
	{
		$parsed = $this->tokens->parse($accessToken);
		if ($parsed === null) {
			throw new BadCredentialsException('Malformed storefront access token.');
		}

		$integration = $this->integrations->findOneByPublicId($parsed['publicId']);
		if ($integration === null) {
			throw new BadCredentialsException('Unknown storefront integration.');
		}

		if (!$this->tokens->matches($integration, $accessToken)) {
			throw new BadCredentialsException('Invalid storefront access token.');
		}

		return new UserBadge(
			(string) $integration->getPublicId(),
			static fn (): StorefrontApiUser => new StorefrontApiUser($integration),
		);
	}
}
