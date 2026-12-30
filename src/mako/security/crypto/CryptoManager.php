<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\security\crypto;

use Deprecated;
use mako\common\AdapterManager;
use mako\security\crypto\encrypters\OpenSSL;
use mako\security\crypto\exceptions\CryptoException;
use mako\security\Key;
use mako\security\signer\Signer;
use Override;

use function sprintf;

/**
 * Crypto manager.
 *
 * @mixin \mako\security\crypto\Crypto
 * @method \mako\security\crypto\Crypto getInstance(?string $configuration = null)
 */
class CryptoManager extends AdapterManager
{
	/**
	 * OpenSSL encrypter factory.
	 */
	protected function opensslFactory(array $configuration): OpenSSL
	{
		return new OpenSSL(
			Key::decode($configuration['key']),
			$configuration['cipher'],
			$configuration['key_derivation_iterations'] ?? null,
			$configuration['tag_length'] ?? null
		);
	}

	/**
	 * Returns a crypto instance.
	 */
	#[Override]
	protected function instantiate(string $configuration): Crypto
	{
		if (!isset($this->configurations[$configuration])) {
			throw new CryptoException(sprintf('[ %s ] has not been defined in the crypto configuration.', $configuration));
		}

		$configuration = $this->configurations[$configuration];

		return new Crypto($this->factory($configuration['library'], $configuration), $this->container->get(Signer::class));
	}

	/**
	 * Returns an instance of the chosen encrypter. Alias of CryptoManager::getInstance().
	 */
	#[Deprecated('use the "getInstance" method instead', since: 'Mako 13.0.0')]
	public function getCrypto(?string $configuration = null): Crypto
	{
		return $this->getInstance($configuration);
	}
}
