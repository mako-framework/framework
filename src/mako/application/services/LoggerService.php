<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\application\services;

use mako\gatekeeper\Gatekeeper;
use mako\http\Request;
use mako\logger\Logger;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\AbstractHandler;
use Monolog\Handler\ErrorLogHandler;
use Monolog\Handler\HandlerInterface;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\SyslogHandler;
use Monolog\Level;
use Monolog\Logger as MonoLogger;
use Monolog\Processor\PsrLogMessageProcessor;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

use function date;
use function is_int;
use function sprintf;

/**
 * Logger service.
 */
class LoggerService extends Service
{
	/**
	 * Get information about the current user.
	 */
	protected function getUserContext(): ?array
	{
		if ($this->app->isCommandLine() === false) {
			try {
				$user = ['ip_address' => $this->container->get(Request::class)->getIp()];

				if (
					$this->container->hasInstanceOf(Gatekeeper::class)
					&& ($gatekeeperUser = $this->container->get(Gatekeeper::class)->getUser()) !== null
				) {
					$user += ['id' => $gatekeeperUser->getId(), 'username' => $gatekeeperUser->getUsername()];
				}

				return $user;
			}
			catch (Throwable $e) {
				return null;
			}
		}

		return null;
	}
	/**
	 * Get global logger context.
	 */
	protected function getContext(): array
	{
		$context = [];

		if (($user = $this->getUserContext()) !== null) {
			$context['user'] = $user;
		}

		return $context;
	}

	/**
	 * Returns the storage path.
	 */
	protected function getStoragePath(): string
	{
		return "{$this->app->getStoragePath()}/logs/" . date('Y-m-d') . '.mako';
	}

	/**
	 * Returns a stream handler.
	 */
	protected function getStreamHandler(): StreamHandler
	{
		$handler = new StreamHandler($this->getStoragePath());

		$formatter = new LineFormatter(null, null, true, true);

		$formatter->includeStacktraces();

		$handler->setFormatter($formatter);

		return $handler;
	}

	/**
	 * Returns a syslog handler.
	 */
	protected function getSyslogHandler(): SyslogHandler
	{
		return new SyslogHandler(
			$this->config->get('application.logger.syslog.identifier', 'Mako'),
			$this->config->get('application.logger.syslog.facility', LOG_USER)
		);
	}

	/**
	 * Returns a error log handler.
	 */
	protected function getErrorLogHandler(): ErrorLogHandler
	{
		return new ErrorLogHandler;
	}

	/**
	 * Returns a log handler.
	 */
	protected function getHandler(string $name, null|int|Level|string $level = null): HandlerInterface
	{
		$handler = $this->{"get{$name}Handler"}();

		if ($level === null) {
			return $handler;
		}

		if (!$handler instanceof AbstractHandler) {
			throw new RuntimeException(sprintf('The [ %s ] log handler does not support configurable log levels.', $name));
		}

		return $handler->setLevel($level);
	}

	/**
	 * {@inheritDoc}
	 */
	#[Override]
	public function register(): void
	{
		$config = $this->config->get('application.logger');

		$this->container->registerSingleton(
			[LoggerInterface::class, 'logger'],
			function () use ($config) {
				$monolog = new MonoLogger(
					$config['channel'] ?? 'mako',
					processors: ($config['replace_placeholders'] ?? true) === false ? [] : [new PsrLogMessageProcessor]
				);

				foreach ($config['handler'] as $key => $value) {
					$handler = is_int($key) ? $this->getHandler($value) : $this->getHandler($key, $value);

					$monolog->pushHandler($handler);
				}

				return (new Logger($monolog))->setContext($this->getContext());
			}
		);
	}
}
