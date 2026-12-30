<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\cache;

use Deprecated;
use mako\cache\exceptions\CacheException;
use mako\cache\stores\APCu;
use mako\cache\stores\Database;
use mako\cache\stores\File;
use mako\cache\stores\Memcache;
use mako\cache\stores\Memcached;
use mako\cache\stores\Memory;
use mako\cache\stores\NullStore;
use mako\cache\stores\Redis;
use mako\cache\stores\StoreInterface;
use mako\common\AdapterManager;
use mako\database\ConnectionManager as DatabaseConnectionManager;
use mako\file\FileSystem;
use mako\redis\ConnectionManager as RedisConnectionManager;
use mako\syringe\Container;
use Override;
use SensitiveParameter;

use function sprintf;

/**
 * Cache manager.
 *
 * @extends AdapterManager<StoreInterface>
 * @mixin StoreInterface
 */
class CacheManager extends AdapterManager
{
	/**
	 * Default prefix.
	 */
	protected const string DEFAULT_PREFIX = 'mako:cache:';

	/**
	 * Built-in cache stores.
	 */
	protected const array ADAPTERS = [
		APCu::class      => 'apcu',
		Database::class  => 'database',
		File::class      => 'file',
		Memcache::class  => 'memcache',
		Memcached::class => 'memcached',
		Memory::class    => 'memory',
		NullStore::class => 'null',
		Redis::class     => 'redis',
	];

	/**
	 * Interface required for custom cache stores.
	 */
	protected const string ADAPTER_INTERFACE = StoreInterface::class;

	/**
	 * Constructor.
	 */
	public function __construct(
		string $default,
		#[SensitiveParameter] array $configurations,
		Container $container,
		protected array|bool $classWhitelist = false
	) {
		parent::__construct($default, $configurations, $container);
	}

	/**
	 * Returns the constructor parameters for a custom cache store.
	 */
	#[Override]
	protected function getAdapterParameters(#[SensitiveParameter] array $configuration): array
	{
		unset($configuration['type']);

		$parameters = parent::getAdapterParameters($configuration);

		$parameters['prefix'] ??= static::DEFAULT_PREFIX;
		$parameters['classWhitelist'] = $this->classWhitelist;

		return $parameters;
	}

	/**
	 * APCu store factory.
	 */
	protected function apcuFactory(array $configuration): APCu
	{
		return (new APCu)
		->setPrefix($configuration['prefix'] ?? static::DEFAULT_PREFIX);
	}

	/**
	 * File store factory.
	 */
	protected function fileFactory(array $configuration): File
	{
		return (new File(
			$this->container->get(FileSystem::class),
			$configuration['path'],
			$this->classWhitelist
		))
		->setPrefix($configuration['prefix'] ?? static::DEFAULT_PREFIX);
	}

	/**
	 * Database store factory.
	 */
	protected function databaseFactory(array $configuration): Database
	{
		return (new Database(
			$this->container->get(DatabaseConnectionManager::class)->getConnection($configuration['configuration']),
			$configuration['table'],
			$this->classWhitelist
		))
		->setPrefix($configuration['prefix'] ?? static::DEFAULT_PREFIX);
	}

	/**
	 * Memcache store factory.
	 */
	protected function memcacheFactory(array $configuration): Memcache
	{
		return (new Memcache(
			$configuration['servers'],
			$configuration['timeout'],
			$configuration['compress_data']
		))
		->setPrefix($configuration['prefix'] ?? static::DEFAULT_PREFIX);
	}

	/**
	 * Memcached store factory.
	 */
	protected function memcachedFactory(array $configuration): Memcached
	{
		return (new Memcached(
			$configuration['servers'],
			$configuration['timeout'],
			$configuration['compress_data']
		))
		->setPrefix($configuration['prefix'] ?? static::DEFAULT_PREFIX);
	}

	/**
	 * Memory store factory.
	 */
	protected function memoryFactory(array $configuration): Memory
	{
		return (new Memory)
		->setPrefix($configuration['prefix'] ?? static::DEFAULT_PREFIX);
	}

	/**
	 * Redis store factory.
	 */
	protected function redisFactory(array $configuration): Redis
	{
		return (new Redis(
			$this->container->get(RedisConnectionManager::class)->getConnection($configuration['configuration']),
			$this->classWhitelist
		))
		->setPrefix($configuration['prefix'] ?? static::DEFAULT_PREFIX);
	}

	/**
	 * Null store factory.
	 */
	protected function nullFactory(array $configuration): NullStore
	{
		return (new NullStore)
		->setPrefix($configuration['prefix'] ?? static::DEFAULT_PREFIX);
	}

	/**
	 * Returns a cache instance.
	 */
	#[Override]
	protected function instantiate(string $configuration): StoreInterface
	{
		if (!isset($this->configurations[$configuration])) {
			throw new CacheException(sprintf('[ %s ] has not been defined in the cache configuration.', $configuration));
		}

		$configuration = $this->configurations[$configuration];

		return $this->factory($configuration['type'], $configuration);
	}

	/**
	 * Returns an instance of the chosen cache store. Alias of CacheManager::getInstance().
	 */
	#[Deprecated('use the "getInstance" method instead', since: 'Mako 13.0.0')]
	public function getStore(?string $configuration = null): StoreInterface
	{
		return $this->getInstance($configuration);
	}
}
