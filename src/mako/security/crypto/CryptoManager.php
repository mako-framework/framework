<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\security\crypto;

use Deprecated;
use mako\common\AdapterManager;
use mako\security\crypto\encrypters\EncrypterInterface;
use mako\security\crypto\encrypters\OpenSSL;
use mako\security\crypto\exceptions\CryptoException;
use mako\security\Key;
use mako\security\signer\Signer;
use Override;
use SensitiveParameter;

use function sprintf;

/**
 * Crypto manager.
 *
 * @extends AdapterManager<Crypto, EncrypterInterface>
 * @mixin Crypto
 */
class CryptoManager extends AdapterManager
{
	/**
	 * Built-in encrypters.
	 */
	protected const array ADAPTERS = [
		OpenSSL::class => 'openssl',
	];

	/**
	 * Interface required for custom encrypters.
	 */
	protected const string ADAPTER_INTERFACE = EncrypterInterface::class;

	/**
	 * Returns the constructor parameters for a custom encrypter.
	 */
	#[Override]
	protected function getAdapterParameters(#[SensitiveParameter] array $configuration): array
	{
		unset($configuration['library']);

		if (isset($configuration['key'])) {
			$configuration['key'] = Key::decode($configuration['key']);
		}

		return parent::getAdapterParameters($configuration);
	}

	/**
	 * OpenSSL encrypter factory.
	 */
	protected function opensslFactory(#[SensitiveParameter] array $configuration): OpenSSL
	{
		return new OpenSSL(
			Key::decode($configuration['key']),
			$configuration['cipher'],
			$configuration['key_derivation_iterations'] ?? null,
			$configuration['tag_length'] ?? null
		);
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	protected function instantiate(string $configuration): Crypto
	{
		if (!isset($this->configurations[$configuration])) {
			throw new CryptoException(sprintf('[ %s ] has not been defined in the crypto configuration.', $configuration));
		}

		$configuration = $this->configurations[$configuration];

		return new Crypto(
			$this->factory($configuration['library'], $configuration),
			$this->container->get(Signer::class)
		);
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
