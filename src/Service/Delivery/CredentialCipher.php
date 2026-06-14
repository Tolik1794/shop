<?php

namespace App\Service\Delivery;

use RuntimeException;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Symmetric encryption for carrier credentials stored at rest.
 *
 * Uses libsodium's authenticated secretbox (XSalsa20-Poly1305) with a key
 * derived from the application secret. The stored value is an opaque,
 * versioned, base64 token; credentials are decrypted only when an API call
 * is made. No new dependency is introduced — sodium ships with PHP.
 */
class CredentialCipher
{
	/** Token prefix marking the cipher format/version, so plaintext is never mistaken for ciphertext. */
	private const string PREFIX = 'sdc1:';

	private readonly string $key;

	public function __construct(
		#[Autowire(env: 'APP_SECRET')]
		#[SensitiveParameter]
		string $appSecret,
	)
	{
		if ($appSecret === '') {
			throw new RuntimeException('APP_SECRET must be configured to encrypt carrier credentials.');
		}

		// Derive a fixed-length secretbox key from the application secret.
		$this->key = sodium_crypto_generichash($appSecret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
	}

	public function encrypt(#[SensitiveParameter] string $plaintext): string
	{
		$nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		$cipher = sodium_crypto_secretbox($plaintext, $nonce, $this->key);

		$token = self::PREFIX . base64_encode($nonce . $cipher);
		sodium_memzero($plaintext);

		return $token;
	}

	/**
	 * Decrypts a token produced by {@see encrypt()}. Returns null when the token
	 * is malformed or authentication fails (e.g. wrong key / tampered data), so
	 * callers can treat it as "no usable credentials" instead of crashing.
	 */
	public function decrypt(?string $token): ?string
	{
		if ($token === null || !str_starts_with($token, self::PREFIX)) {
			return null;
		}

		$decoded = base64_decode(substr($token, strlen(self::PREFIX)), true);

		if ($decoded === false || strlen($decoded) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
			return null;
		}

		$nonce = substr($decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		$cipher = substr($decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

		$plaintext = sodium_crypto_secretbox_open($cipher, $nonce, $this->key);

		return $plaintext === false ? null : $plaintext;
	}

	/**
	 * Encrypts a key-value credential map as a single token.
	 *
	 * @param array<string, mixed> $credentials
	 */
	public function encryptArray(#[SensitiveParameter] array $credentials): string
	{
		return $this->encrypt(json_encode($credentials, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
	}

	/**
	 * Decrypts a token into a key-value credential map; empty array when unreadable.
	 *
	 * @return array<string, mixed>
	 */
	public function decryptArray(?string $token): array
	{
		$plaintext = $this->decrypt($token);

		if ($plaintext === null) {
			return [];
		}

		$decoded = json_decode($plaintext, true);

		return is_array($decoded) ? $decoded : [];
	}

	/** Whether a stored value is a token produced by this cipher. */
	public function isEncrypted(?string $value): bool
	{
		return $value !== null && str_starts_with($value, self::PREFIX);
	}
}
