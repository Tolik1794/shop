<?php

namespace App\Service\Storefront;

use RuntimeException;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class StorefrontSecretCipher
{
	private const string PREFIX = 'sfs1:';
	private readonly string $key;

	public function __construct(
		#[Autowire(env: 'APP_SECRET')]
		#[SensitiveParameter]
		string $appSecret,
	)
	{
		if ($appSecret === '') {
			throw new RuntimeException('APP_SECRET must be configured to encrypt storefront secrets.');
		}

		$this->key = sodium_crypto_generichash('storefront-webhook:' . $appSecret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
	}

	public function encrypt(#[SensitiveParameter] string $plaintext): string
	{
		$nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

		return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plaintext, $nonce, $this->key));
	}

	public function decrypt(?string $token): ?string
	{
		if ($token === null || !str_starts_with($token, self::PREFIX)) {
			return null;
		}

		$decoded = base64_decode(substr($token, strlen(self::PREFIX)), true);
		if ($decoded === false || strlen($decoded) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
			return null;
		}

		$plaintext = sodium_crypto_secretbox_open(
			substr($decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
			substr($decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
			$this->key,
		);

		return $plaintext === false ? null : $plaintext;
	}
}
