<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\tests\unit\security\crypto;

use mako\security\crypto\CryptoManager;
use mako\security\crypto\encrypters\OpenSSL;
use mako\security\crypto\exceptions\CryptoException;
use mako\security\Key;
use mako\security\signer\Signer;
use mako\syringe\Container;
use mako\tests\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Custom encrypter.
 */
class CustomEncrypter extends OpenSSL
{

}

#[Group('unit')]
class CryptoManagerTest extends TestCase
{
	/**
	 *
	 */
	#[RequiresPhpExtension('openssl')]
	#[TestWith(['openssl', OpenSSL::class])]
	#[TestWith([OpenSSL::class, OpenSSL::class])]
	#[TestWith([CustomEncrypter::class, CustomEncrypter::class])]
	public function testResolveEncrypter(string $library, string $class): void
	{
		if (!in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
			$this->markTestSkipped('AES-256-GCM is not available.');
		}

		$key = Key::generate();

		$container = new Container;

		$container->registerInstance(Signer::class, new Signer(Key::generate()));

		$manager = new CryptoManager('test', [
			'test' => [
				'library'                   => $library,
				'cipher'                    => 'AES-256-GCM',
				'key'                       => Key::encode($key),
				'key_derivation_iterations' => 1024,
				'tag_length'                => 16,
			],
		], $container);

		$expected = new $class($key, 'AES-256-GCM', 1024, 16);

		$this->assertEquals($expected, $manager->getInstance()->encrypter);
	}

	/**
	 *
	 */
	public function testUndefinedConfiguration(): void
	{
		$manager = new CryptoManager('test', [], new Container);

		$this->expectException(CryptoException::class);

		$manager->getInstance();
	}
}
