<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\security\crypto\encrypters;

use mako\security\crypto\exceptions\CryptoException;
use Override;
use SensitiveParameter;

use function base64_decode;
use function base64_encode;
use function openssl_cipher_iv_length;
use function openssl_decrypt;
use function openssl_encrypt;
use function openssl_random_pseudo_bytes;
use function strlen;
use function substr;

/**
 * OpenSSL encrypter.
 */
class OpenSSL extends Encrypter implements EncrypterInterface
{
	/**
	 * Initialization vector size.
	 */
	protected int $ivSize;

	/**
	 * Constructor.
	 */
	public function __construct(
		#[SensitiveParameter] protected string $key,
		protected string $cipher = 'AES-256-CTR',
		protected int $keyDerivationIterations = Encrypter::DEFAULT_DERIVATION_ITERATIONS,
		protected ?int $tagLength = null
	) {
		// Get and validate iv size for the chosen cipher

		$ivSize = openssl_cipher_iv_length($this->cipher);

		if ($ivSize === false) {
			throw new CryptoException('Failed to retrieve cipher iv length.');
		}

		$this->ivSize = $ivSize;

		// Set the number of key derivation iterations

		$this->keyDerivationIterations = $keyDerivationIterations;

		// Ensure that tag length is positive if provided

		if ($tagLength !== null && $tagLength < 1) {
			throw new CryptoException('The tag length must be positive.');
		}
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function encrypt(#[SensitiveParameter] string $string): string
	{
		$iv = openssl_random_pseudo_bytes($this->ivSize);

		$key = $this->deriveKey($this->keyDerivationIterations, $this->key, $iv, 32);

		// Encrypt the string and retrieve the authentication tag if applicable

		$tag = null;

		$encrypted = openssl_encrypt(
			$string,
			$this->cipher,
			$key,
			iv: $iv,
			tag: $tag,
			tag_length: $this->tagLength ?? 16
		);

		if ($encrypted === false) {
			throw new CryptoException('Encryption failed.');
		}

		// Ensure that the authentication tag matches the configured length

		if (($tag === null ? null : strlen($tag)) !== $this->tagLength) {
			throw new CryptoException('Unexpected authentication tag length.');
		}

		// Prepend the iv and optional authentication tag to the ciphertext

		return base64_encode($iv . $tag . $encrypted);
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function decrypt(#[SensitiveParameter] string $string): false|string
	{
		// Decode the payload and calculate the offset of the ciphertext

		$string = base64_decode($string, true);

		$offset = $this->ivSize + ($this->tagLength ?? 0);

		// Ensure that the payload is long enough to contain the iv and optional authentication tag

		if ($string === false || strlen($string) < $offset) {
			return false;
		}

		// Extract the iv and optional authentication tag from the payload

		$iv = substr($string, 0, $this->ivSize);

		$tag = $this->tagLength === null
			? null
			: substr($string, $this->ivSize, $this->tagLength);

		// Extract the ciphertext and derive the decryption key

		$string = substr($string, $offset);

		$key = $this->deriveKey($this->keyDerivationIterations, $this->key, $iv, 32);

		// Decrypt the string and verify the authentication tag if applicable

		return openssl_decrypt(
			$string,
			$this->cipher,
			$key,
			iv: $iv,
			tag: $tag
		);
	}
}
