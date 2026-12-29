<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\tests\unit\security\crypto\encrypters;

use mako\security\crypto\encrypters\OpenSSL;
use mako\security\crypto\exceptions\CryptoException;
use mako\tests\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;

#[Group('unit')]
#[RequiresPhpExtension('openssl')]
class OpenSSLTest extends TestCase
{
	private const string KEY = 'uE4cJ8YzUMev*aAuZBXezXqWr[sNwK';
	private const int ITERATIONS = 1024;
	private const string MESSAGE = 'hello, world!';

	// Fixed fixtures for MESSAGE using PBKDF2-HMAC-SHA256 with the iv as salt and a 32-byte key
	// The test iv starts at 0x00 and counts up to 0x0f for CTR or 0x0b for GCM

	private const string LEGACY_CTR_DEFAULTS = 'AAECAwQFBgcICQoLDA0ODzB6aTBpaTVEeG5LSWh2NElYdz09';
	private const string LEGACY_CTR = 'AAECAwQFBgcICQoLDA0OD1Rldk5hRm13U1Uxbi8zblplZz09';
	private const string GCM_16 = 'AAECAwQFBgcICQoLIMCfJfJ5AFWwi89KvT0SOXV4TFhGU3d3dzNLWmhjWVNMQT09';
	private const string GCM_12 = 'AAECAwQFBgcICQoLIMCfJfJ5AFWwi89KdXhMWEZTd3d3M0taaGNZU0xBPT0=';

	/**
	 *
	 */
	public function testEncrypt(): void
	{
		$openSSL = new OpenSSL(self::KEY, keyDerivationIterations: self::ITERATIONS);

		$encrypted1 = $openSSL->encrypt(self::MESSAGE);
		$encrypted2 = $openSSL->encrypt(self::MESSAGE);

		$this->assertNotSame(self::MESSAGE, $encrypted1);
		$this->assertNotSame(self::MESSAGE, $encrypted2);
		$this->assertNotSame($encrypted1, $encrypted2);
	}

	/**
	 *
	 */
	public function testDecrypt(): void
	{
		$openSSL = new OpenSSL(self::KEY, keyDerivationIterations: self::ITERATIONS);

		$this->assertSame(self::MESSAGE, $openSSL->decrypt($openSSL->encrypt(self::MESSAGE)));
	}

	/**
	 *
	 */
	#[TestWith(['AES-256-CTR', null])]
	#[TestWith(['AES-256-GCM', 16])]
	public function testDecryptWithInvalidBase64(string $cipher, ?int $tagLength): void
	{
		$openSSL = new OpenSSL(self::KEY, $cipher, self::ITERATIONS, $tagLength);

		$this->assertFalse($openSSL->decrypt('<invalid>'));
	}

	/**
	 *
	 */
	public function testDecryptLegacyCiphertextWithDefaultSettings(): void
	{
		// Only this fixture uses the original default of 600,000 derivation iterations

		$openSSL = new OpenSSL(self::KEY);

		$this->assertSame(self::MESSAGE, $openSSL->decrypt(self::LEGACY_CTR_DEFAULTS));
	}

	/**
	 *
	 */
	public function testDecryptLegacyCiphertextWithCustomIterations(): void
	{
		$openSSL = new OpenSSL(self::KEY, keyDerivationIterations: self::ITERATIONS);

		$this->assertSame(self::MESSAGE, $openSSL->decrypt(self::LEGACY_CTR));
	}

	/**
	 *
	 */
	public function testDefaultCiphertextCanBeReadByLegacyCode(): void
	{
		$openSSL = new OpenSSL(self::KEY, keyDerivationIterations: self::ITERATIONS);

		$payload = base64_decode($openSSL->encrypt(self::MESSAGE), true);

		$this->assertIsString($payload);
		$this->assertGreaterThanOrEqual(16, strlen($payload));

		// Reproduce the old reader without calling the new decrypt method

		$iv = substr($payload, 0, 16);
		$key = hash_pbkdf2('sha256', self::KEY, $iv, self::ITERATIONS, 32, true);
		$ciphertext = substr($payload, 16);

		$this->assertSame(self::MESSAGE, openssl_decrypt($ciphertext, 'AES-256-CTR', $key, iv: $iv));
	}

	/**
	 *
	 */
	#[TestWith([16, self::GCM_16])]
	#[TestWith([12, self::GCM_12])]
	public function testDecryptGcmFixture(int $tagLength, string $encrypted): void
	{
		$openSSL = new OpenSSL(self::KEY, 'AES-256-GCM', self::ITERATIONS, $tagLength);

		$this->assertSame(self::MESSAGE, $openSSL->decrypt($encrypted));
	}

	/**
	 *
	 */
	#[TestWith([16, self::MESSAGE])]
	#[TestWith([12, self::MESSAGE])]
	#[TestWith([16, "\x00\xffbinary\x00"])]
	#[TestWith([16, ''])]
	public function testGcmRoundTrip(int $tagLength, string $string): void
	{
		$openSSL = new OpenSSL(self::KEY, 'AES-256-GCM', self::ITERATIONS, $tagLength);

		$encrypted = $openSSL->encrypt($string);

		$this->assertSame($string, $openSSL->decrypt($encrypted));

		// The outer Base64 layer contains the iv, the tag and the Base64-encoded ciphertext

		$payload = base64_decode($encrypted, true);

		$this->assertIsString($payload);
		$this->assertSame(12 + $tagLength + strlen(base64_encode($string)), strlen($payload));
	}

	/**
	 *
	 */
	public function testGcmUsesAFreshIv(): void
	{
		$openSSL = new OpenSSL(self::KEY, 'AES-256-GCM', self::ITERATIONS, 16);

		$first = base64_decode($openSSL->encrypt(self::MESSAGE), true);
		$second = base64_decode($openSSL->encrypt(self::MESSAGE), true);

		$this->assertIsString($first);
		$this->assertIsString($second);
		$this->assertNotSame(substr($first, 0, 12), substr($second, 0, 12));
	}

	/**
	 *
	 */
	#[TestWith([0])] // First byte of the iv
	#[TestWith([12])] // First byte of the tag
	#[TestWith([28])] // First character of the Base64-encoded ciphertext
	public function testGcmRejectsModifiedPayload(int $offset): void
	{
		$openSSL = new OpenSSL(self::KEY, 'AES-256-GCM', self::ITERATIONS, 16);

		$payload = base64_decode(self::GCM_16, true);

		$this->assertIsString($payload);

		// Change one byte while keeping both Base64 layers valid

		$payload[$offset] = $payload[$offset] === 'A' ? 'B' : 'A';

		$this->assertFalse($openSSL->decrypt(base64_encode($payload)));
	}

	/**
	 *
	 */
	public function testGcmRejectsWrongKey(): void
	{
		$openSSL = new OpenSSL('a different test key', 'AES-256-GCM', self::ITERATIONS, 16);

		$this->assertFalse($openSSL->decrypt(self::GCM_16));
	}

	/**
	 *
	 */
	public function testGcmRejectsTruncatedTagForEmptyPlaintext(): void
	{
		$openSSL = new OpenSSL(self::KEY, 'AES-256-GCM', self::ITERATIONS, 16);

		$encrypted = $openSSL->encrypt('');
		$payload = base64_decode($encrypted, true);

		$this->assertIsString($payload);
		$this->assertSame(28, strlen($payload));
		$this->assertSame('', $openSSL->decrypt($encrypted));

		// With no ciphertext the last byte belongs to the authentication tag

		$this->assertFalse($openSSL->decrypt(base64_encode(substr($payload, 0, -1))));
	}

	/**
	 *
	 */
	#[TestWith(['AES-256-CTR', null, 15])]
	#[TestWith(['AES-256-GCM', 16, 11])]
	public function testDecryptWithTruncatedIv(string $cipher, ?int $tagLength, int $length): void
	{
		$openSSL = new OpenSSL(self::KEY, $cipher, self::ITERATIONS, $tagLength);

		$this->assertFalse($openSSL->decrypt(base64_encode(str_repeat("\x00", $length))));
	}

	/**
	 *
	 */
	#[TestWith([0])]
	#[TestWith([-1])]
	public function testRejectsNonPositiveTagLength(int $tagLength): void
	{
		$this->expectException(CryptoException::class);
		$this->expectExceptionMessageIs('The tag length must be positive.');

		new OpenSSL(self::KEY, 'AES-256-GCM', self::ITERATIONS, $tagLength);
	}

	/**
	 *
	 */
	#[TestWith(['AES-256-CTR', 16])]
	#[TestWith(['AES-256-GCM', null])]
	public function testEncryptRejectsUnexpectedTagLength(string $cipher, ?int $tagLength): void
	{
		$openSSL = new OpenSSL(self::KEY, $cipher, self::ITERATIONS, $tagLength);

		$this->expectException(CryptoException::class);
		$this->expectExceptionMessageIs('Unexpected authentication tag length.');

		$openSSL->encrypt(self::MESSAGE);
	}

	/**
	 *
	 */
	public function testChaCha20Poly1305RoundTrip(): void
	{
		if (!in_array('chacha20-poly1305', openssl_get_cipher_methods(), true)) {
			$this->markTestSkipped('ChaCha20-Poly1305 is unavailable.');
		}

		$openSSL = new OpenSSL(self::KEY, 'chacha20-poly1305', self::ITERATIONS, 16);

		$this->assertSame(self::MESSAGE, $openSSL->decrypt($openSSL->encrypt(self::MESSAGE)));
	}
}
