<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\common;

use Closure;
use Deprecated;
use mako\common\exceptions\AdapterManagerException;
use mako\common\traits\ConfigurableTrait;
use mako\syringe\Container;
use mako\utility\Str;
use SensitiveParameter;

use function is_subclass_of;
use function method_exists;
use function sprintf;

/**
 * Adapter manager.
 *
 * @template TInstance of object = object
 * @template TAdapter of object = TInstance
 *
 * @mixin TInstance
 */
abstract class AdapterManager
{
	use ConfigurableTrait;

	/**
	 * Maps built-in adapter classes to their factory names.
	 */
	protected const array ADAPTERS = [];

	/**
	 * Interface required for custom adapters.
	 */
	protected const ?string ADAPTER_INTERFACE = null;

	/**
	 * Registered extensions.
	 *
	 * @var array<string, Closure|string>
	 */
	protected array $extensions = [];

	/**
	 * Instances indexed by configuration name.
	 *
	 * @var array<string, TInstance>
	 */
	protected array $instances = [];

	/**
	 * Constructor.
	 */
	public function __construct(
		protected string $default,
		#[SensitiveParameter] protected array $configurations,
		protected Container $container
	) {
	}

	/**
	 * Registers an extension.
	 */
	#[Deprecated('register custom adapters using fully qualified class names instead', since: 'Mako 13.1.0')]
	public function extend(string $name, Closure|string $adapter): void
	{
		$this->extensions[$name] = $adapter;
	}

	/**
	 * Converts configuration options to constructor parameter names.
	 */
	protected function getAdapterParameters(#[SensitiveParameter] array $configuration): array
	{
		$parameters = [];

		foreach ($configuration as $name => $value) {
			$parameters[Str::snakeToCamel($name)] = $value;
		}

		return $parameters;
	}

	/**
	 * Creates an adapter.
	 *
	 * @return TAdapter
	 */
	protected function factory(string $adapterName, #[SensitiveParameter] array $configuration = []): object
	{
		// Resolve the alias unless an extension is registered under that name

		$extension = $this->extensions[$adapterName] ?? null;

		$factoryName = $extension === null
			? (static::ADAPTERS[$adapterName] ?? $adapterName)
			: $adapterName;

		// Give dedicated factory methods precedence over registered extensions

		if ($factoryName !== '' && method_exists($this, $method = "{$factoryName}Factory")) {
			return $this->{$method}($configuration);
		}

		// Check if an extension has been registered

		if ($extension !== null) {
			if ($extension instanceof Closure) {
				return $this->container->call($extension, $configuration);
			}

			return $this->container->get($extension, $configuration);
		}

		// Create a custom adapter if it implements the required interface

		if (static::ADAPTER_INTERFACE !== null && is_subclass_of($adapterName, static::ADAPTER_INTERFACE)) {
			return $this->container->getFresh($adapterName, $this->getAdapterParameters($configuration));
		}

		throw new AdapterManagerException(sprintf('A factory method for the [ %s ] adapter has not been defined.', $adapterName));
	}

	/**
	 * Returns a new instance for the chosen configuration.
	 *
	 * @return TInstance
	 */
	abstract protected function instantiate(string $configuration): object;

	/**
	 * Returns an instance of the chosen adapter configuration.
	 *
	 * @return TInstance
	 */
	public function getInstance(?string $configuration = null): object
	{
		$configuration ??= $this->default;

		return $this->instances[$configuration] ??= $this->instantiate($configuration);
	}

	/**
	 * Magic shortcut to the default configuration.
	 */
	public function __call(string $name, array $arguments): mixed
	{
		return $this->getInstance()->{$name}(...$arguments);
	}
}
