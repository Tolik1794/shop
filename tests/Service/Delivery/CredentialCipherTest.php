<?php

namespace App\Tests\Service\Delivery;

use App\Service\Delivery\CredentialCipher;
use PHPUnit\Framework\TestCase;

class CredentialCipherTest extends TestCase
{
	private CredentialCipher $cipher;

	protected function setUp(): void
	{
		$this->cipher = new CredentialCipher('test-application-secret-value');
	}

	public function testEncryptDecryptRoundTrip(): void
	{
		$token = $this->cipher->encrypt('super-secret-api-key');

		self::assertStringStartsWith('sdc1:', $token);
		self::assertNotSame('super-secret-api-key', $token);
		self::assertSame('super-secret-api-key', $this->cipher->decrypt($token));
	}

	public function testEncryptionIsNonDeterministic(): void
	{
		self::assertNotSame(
			$this->cipher->encrypt('same-value'),
			$this->cipher->encrypt('same-value'),
			'A random nonce must make each ciphertext unique.',
		);
	}

	public function testArrayRoundTrip(): void
	{
		$credentials = ['apiKey' => 'abc123', 'senderRef' => 'ref-9', 'unicode' => 'Нова Пошта'];

		$token = $this->cipher->encryptArray($credentials);

		self::assertSame($credentials, $this->cipher->decryptArray($token));
	}

	public function testDecryptRejectsTamperedToken(): void
	{
		$token = $this->cipher->encrypt('value');
		$tampered = substr($token, 0, -2) . (str_ends_with($token, 'AA') ? 'BB' : 'AA');

		self::assertNull($this->cipher->decrypt($tampered));
	}

	public function testDecryptWithDifferentKeyFails(): void
	{
		$token = $this->cipher->encrypt('value');
		$other = new CredentialCipher('completely-different-secret');

		self::assertNull($other->decrypt($token));
	}

	public function testDecryptHandlesNullAndPlaintext(): void
	{
		self::assertNull($this->cipher->decrypt(null));
		self::assertNull($this->cipher->decrypt('not-a-token'));
		self::assertSame([], $this->cipher->decryptArray(null));
	}

	public function testIsEncrypted(): void
	{
		self::assertTrue($this->cipher->isEncrypted($this->cipher->encrypt('x')));
		self::assertFalse($this->cipher->isEncrypted('plaintext'));
		self::assertFalse($this->cipher->isEncrypted(null));
	}
}
