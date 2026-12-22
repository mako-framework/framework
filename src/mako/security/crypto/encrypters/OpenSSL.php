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
		?int $keyDerivationIterations = null
	) {
		$this->ivSize = openssl_cipher_iv_length($this->cipher);

		if ($this->ivSize === false) {
			throw new CryptoException('Failed to retrieve cipher iv length.');
		}

		$this->keyDerivationIterations = $keyDerivationIterations;
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function encrypt(#[SensitiveParameter] string $string): string
	{
		$iv = openssl_random_pseudo_bytes($this->ivSize);

		$key = $this->deriveKey($this->key, $iv, 32);

		$encrypted = openssl_encrypt($string, $this->cipher, $key, iv: $iv);

		if ($encrypted === false) {
			throw new CryptoException('Encryption failed.');
		}

		return base64_encode($iv . $encrypted);
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function decrypt(#[SensitiveParameter] string $string): false|string
	{
		$string = base64_decode($string, true);

		if ($string === false) {
			return false;
		}

		$iv = substr($string, 0, $this->ivSize);

		$string = substr($string, $this->ivSize);

		$key = $this->deriveKey($this->key, $iv, 32);

		return openssl_decrypt($string, $this->cipher, $key, iv: $iv);
	}
}
