<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\tests\unit\cache;

use mako\cache\attributes\syringe\InjectCache;
use mako\cache\CacheManager;
use mako\cache\exceptions\CacheException;
use mako\cache\stores\Memory;
use mako\common\exceptions\AdapterManagerException;
use mako\syringe\Container;
use mako\tests\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use stdClass;

final class CacheManagerTestStore extends Memory
{
	public function __construct(
		public stdClass $dependency,
		string $prefix,
		public array|bool $classWhitelist,
		public array $driverOptions = [],
		public ?string $type = null
	) {
		$this->setPrefix($prefix);
	}
}

#[Group('unit')]
class CacheManagerTest extends TestCase
{
	/**
	 *
	 */
	#[TestWith(['memory'])]
	#[TestWith([Memory::class])]
	public function testMemoryFactory(string $type): void
	{
		$container = new Container;
		$container->register(Memory::class, static fn (...$args) => self::fail('The memory factory was bypassed.'));

		$manager = new CacheManager('default', [
			'default' => ['type' => $type, 'prefix' => 'custom:'],
		], $container);

		$store = $manager->getInstance();

		$this->assertInstanceOf(Memory::class, $store);
		$this->assertSame('custom:', $store->getPrefix());
	}

	/**
	 *
	 */
	public function testCustomStore(): void
	{
		$container = new Container;
		$dependency = new stdClass;
		$container->registerInstance(stdClass::class, $dependency);

		$options = ['region_id' => 'eu_west'];
		$classWhitelist = [stdClass::class];

		$manager = new CacheManager('custom', [
			'custom' => [
				'type'            => CacheManagerTestStore::class,
				'prefix'          => 'custom:',
				'driver_options'  => $options,
				'class_whitelist' => true,
			],
		], $container, $classWhitelist);

		$store = $manager->getInstance();

		$this->assertInstanceOf(CacheManagerTestStore::class, $store);
		$this->assertSame($dependency, $store->dependency);
		$this->assertSame('custom:', $store->getPrefix());
		$this->assertSame($options, $store->driverOptions);
		$this->assertSame($classWhitelist, $store->classWhitelist);
		$this->assertNull($store->type);
	}

	/**
	 *
	 */
	public function testRegisteredFactoryIsCalledOncePerConfiguration(): void
	{
		$container = new Container;
		$prefixes = [];

		// A singleton registration must still produce a separate store for each configuration

		$factory = static function (Container $container, mixed ...$parameters) use (&$prefixes): CacheManagerTestStore {
			$prefixes[] = $parameters['prefix'];

			return new CacheManagerTestStore($container->get(stdClass::class), ...$parameters);
		};

		$container->registerSingleton(CacheManagerTestStore::class, $factory);

		$manager = new CacheManager('first', [
			'first'  => ['type' => CacheManagerTestStore::class],
			'second' => ['type' => CacheManagerTestStore::class, 'prefix' => 'second:'],
		], $container);

		$first = $manager->getInstance();
		$second = $manager->getInstance('second');

		$this->assertSame($first, $manager->getInstance('first'));
		$this->assertSame($second, $manager->getInstance('second'));
		$this->assertNotSame($first, $second);
		$this->assertSame(['mako:cache:', 'second:'], $prefixes);
		$this->assertInstanceOf(CacheManagerTestStore::class, $first);
		$this->assertFalse($first->classWhitelist);
	}

	/**
	 *
	 */
	public function testInjectCacheResolvesTheNamedStore(): void
	{
		$container = new Container;

		$manager = new CacheManager('default', [
			'default' => ['type' => 'memory'],
			'custom'  => ['type' => CacheManagerTestStore::class],
		], $container);

		$container->registerInstance(CacheManager::class, $manager);

		$store = $container->call(
			static fn (#[InjectCache('custom')] CacheManagerTestStore $cache): CacheManagerTestStore => $cache
		);

		$this->assertSame($manager->getInstance('custom'), $store);
	}

	/**
	 *
	 */
	#[TestWith(['extension'])]
	#[TestWith([Memory::class])]
	public function testRegisteredExtension(string $type): void
	{
		$manager = new CacheManager('default', [
			'default' => ['type' => $type],
		], new Container);

		$store = new Memory;

		@$manager->extend($type, static fn (): Memory => $store);

		$this->assertSame($store, $manager->getInstance());
	}

	/**
	 *
	 */
	public function testUndefinedConfiguration(): void
	{
		$manager = new CacheManager('default', [], new Container);

		$this->expectException(CacheException::class);

		$manager->getInstance('missing');
	}

	/**
	 *
	 */
	#[TestWith(['unknown'])]
	#[TestWith([stdClass::class])]
	public function testUnsupportedStore(string $type): void
	{
		$manager = new CacheManager('default', [
			'default' => ['type' => $type],
		], new Container);

		$this->expectException(AdapterManagerException::class);

		$manager->getInstance();
	}
}
