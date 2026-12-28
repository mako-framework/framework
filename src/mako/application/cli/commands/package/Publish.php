<?php

/**
 * @copyright Frederic G. Østby
 * @license   http://www.makoframework.com/license
 */

namespace mako\application\cli\commands\package;

use Composer\InstalledVersions;
use mako\application\Application;
use mako\cli\input\arguments\Argument;
use mako\cli\input\arguments\NamedArgument;
use mako\cli\input\arguments\PositionalArgument;
use mako\cli\input\Input;
use mako\cli\output\Output;
use mako\file\FileSystem;
use mako\file\Finder;
use mako\file\Permission;
use mako\file\Permissions;
use mako\reactor\attributes\CommandArguments;
use mako\reactor\attributes\CommandDescription;
use mako\reactor\Command;
use mako\utility\Arr;

use function array_keys;
use function array_unique;
use function dirname;
use function is_array;
use function is_bool;
use function json_decode;
use function realpath;
use function sprintf;
use function str_contains;
use function str_replace;
use function strlen;
use function substr;

/**
 * Command that publishes package resources into the application.
 */
#[CommandDescription(
	'Publishes package resources into the application.',
	additionalInformation: <<<'INFO'
	This command copies resources from packages that are already installed via Composer.

	If no package names are provided then resources from a set of whitelisted first-party packages will be published.

	Packages declare resources in the "extra.mako.publish" section of their composer.json file. Resources set to true are published by default.

	Use --config, --views or --i18n to include resources set to false. Use --all to publish all declared resources from the selected packages.

	Identical files are skipped silently. By default, the command lists files that differ from the package versions and leaves them unchanged. Use --confirm to approve each overwrite or --force to overwrite all differing files without prompting.
	INFO
)]
#[CommandArguments(
	new PositionalArgument('package', 'Package names to publish', Argument::IS_ARRAY | Argument::IS_OPTIONAL),
	new NamedArgument('config', null, 'Include optional config files', Argument::IS_BOOL),
	new NamedArgument('views', null, 'Include optional views', Argument::IS_BOOL),
	new NamedArgument('i18n', null, 'Include optional i18n files', Argument::IS_BOOL),
	new NamedArgument('all', null, 'Publish all declared resources', Argument::IS_BOOL),
	new NamedArgument('force', 'f', 'Override existing files without confirming', Argument::IS_BOOL),
	new NamedArgument('confirm', 'c', 'Ask for confirmation before overriding existing files', Argument::IS_BOOL),
)]
class Publish extends Command
{
	/**
	 * Whitelisted packages.
	 *
	 * @var array<int, string>
	 */
	protected const array WHITELIST = [
		'mako/mcp',
		'mako/repl',
		'mako/toolbar',
	];

	/**
	 * Resource paths relative to the package and application directories.
	 *
	 * @var array<string, string>
	 */
	protected const array RESOURCE_PATHS = [
		'config' => 'config',
		'views'  => 'resources/views',
		'i18n'   => 'resources/i18n',
	];

	/**
	 * Should we force overriding of existing files?
	 */
	protected bool $force = false;

	/**
	 * Should we ask for confirmation before overriding existing files?
	 */
	protected bool $confirm = false;

	/**
	 * Were any files skipped because they differ from the package versions?
	 */
	protected bool $skippedModifiedFiles = false;

	/**
	 * {@inheritDoc}
	 */
	public function __construct(
		Input $input,
		Output $output,
		protected Application $app,
		protected FileSystem $fileSystem
	) {
		parent::__construct($input, $output);
	}

	/**
	 * Returns the file namespace of the package.
	 */
	protected function getFileNamespace(string $packageName): string
	{
		return str_replace('/', '-', $packageName);
	}

	/**
	 * Returns the installation path of the package if available.
	 */
	protected function getPackagePath(string $packageName): ?string
	{
		if (!InstalledVersions::isInstalled($packageName)) {
			return null;
		}

		$path = InstalledVersions::getInstallPath($packageName);

		if (empty($path)) {
			return null;
		}

		$path = realpath($path);

		return $path !== false && $this->fileSystem->isFile("{$path}/composer.json") ? $path : null;
	}

	/**
	 * Returns the resources declared by the package and their publication defaults.
	 *
	 * @return array<string, bool>
	 */
	protected function getPublishableResources(string $packagePath): array
	{
		$composerJson = $this->fileSystem->get("{$packagePath}/composer.json");
		$composerData = $composerJson === false ? null : json_decode($composerJson, associative: true);

		if (!is_array($composerData)) {
			return [];
		}

		$resources = [];

		foreach (array_keys(static::RESOURCE_PATHS) as $resource) {
			$byDefault = Arr::get($composerData, "extra.mako.publish.{$resource}");

			if (is_bool($byDefault)) {
				$resources[$resource] = $byDefault;
			}
		}

		return $resources;
	}

	/**
	 * Creates the directory if it doesn't already exist.
	 */
	protected function createDirectoryIfItDoesNotExist(string $path): void
	{
		if (!$this->fileSystem->has($path)) {
			$this->fileSystem->createDirectory(
				$path,
				new Permissions(
					Permission::OwnerFull,
					Permission::GroupExecuteRead,
					Permission::PublicExecuteRead
				),
				recursive: true
			);
		}
	}

	/**
	 * Returns true if an existing file should be overridden.
	 */
	protected function shouldOverride(string $source, string $destination): bool
	{
		if ($this->fileSystem->info($source)->getHash() === $this->fileSystem->info($destination)->getHash()) {
			return false;
		}

		if ($this->force) {
			return true;
		}

		if (!$this->confirm) {
			$this->skippedModifiedFiles = true;

			$this->write(sprintf('<blue>*</blue> Skipped "<yellow>%s</yellow>" because it differs from the package version.', $destination));
			$this->nl();

			return false;
		}

		$confirmed = $this->confirm("Do you want to override \"<yellow>{$destination}</yellow>\"?");

		$this->nl();

		return $confirmed;
	}

	/**
	 * Copies a file to its destination and sets its permissions.
	 */
	protected function copyFile(string $source, string $destination): bool
	{
		if ($this->fileSystem->has($destination) && !$this->shouldOverride($source, $destination)) {
			return false;
		}

		$this->createDirectoryIfItDoesNotExist(dirname($destination));

		if (!$this->fileSystem->copy($source, $destination)) {
			return false;
		}

		$this->fileSystem->setPermissions(
			$destination,
			new Permissions(
				Permission::OwnerWriteRead,
				Permission::GroupRead,
				Permission::PublicRead
			)
		);

		return true;
	}

	/**
	 * Copies the files of a resource while preserving their directory structure.
	 */
	protected function copyResource(string $packageName, string $packagePath, string $resource): bool
	{
		$path = static::RESOURCE_PATHS[$resource];
		$source = "{$packagePath}/{$path}";

		if (!$this->fileSystem->isDirectory($source) || $this->fileSystem->isLink($source)) {
			return false;
		}

		$destination = "{$this->app->getPath()}/{$path}/packages/{$this->getFileNamespace($packageName)}";

		// Views may use custom renderers. Only publish top-level config files.

		$finder = new Finder(
			[$source],
			pattern: $resource === 'views' ? null : '/\.php$/',
			maxDepth: $resource === 'config' ? 0 : null
		);

		$copied = false;
		$offset = strlen($source);

		/** @var string $file */
		foreach ($finder->find() as $file) {
			$relativePath = substr($file, $offset);

			if (
				str_contains($relativePath, DIRECTORY_SEPARATOR . '.')
				|| $this->fileSystem->isLink($file)
				|| !$this->fileSystem->isFile($file)
			) {
				continue;
			}

			if ($this->copyFile($file, $destination . $relativePath)) {
				$copied = true;
			}
		}

		return $copied;
	}

	/**
	 * Publishes the default and explicitly requested resources of a package.
	 *
	 * @param array<string, bool> $resources
	 * @param array<string, bool> $requested
	 */
	protected function publishResources(string $packageName, string $packagePath, array $resources, array $requested): bool
	{
		$published = false;

		foreach ($resources as $resource => $byDefault) {
			$label = $resource === 'views' ? 'views' : "{$resource} files";

			if (!$byDefault && !$requested[$resource]) {
				$this->write(sprintf(
					'<blue>*</blue> Skipped %s from "<yellow>%s</yellow>". Use <yellow>--%s</yellow> to publish them.',
					$label,
					$packageName,
					$resource
				));
				$this->nl();

				continue;
			}

			if ($this->copyResource($packageName, $packagePath, $resource)) {
				$this->write(sprintf('<green>*</green> Published %s from "<yellow>%s</yellow>".', $label, $packageName));
				$this->nl();

				$published = true;
			}
		}

		return $published;
	}

	/**
	 * Publishes package resources.
	 *
	 * @param array<int, string> $package
	 */
	public function execute(
		array $package = [],
		bool $force = false,
		bool $confirm = false,
		bool $config = false,
		bool $views = false,
		bool $i18n = false,
		bool $all = false
	): int {
		$this->nl();

		if ($force && $confirm) {
			$this->error('The --force and --confirm flags cannot be combined.');
			$this->nl();

			return Command::STATUS_INCORRECT_USAGE;
		}

		if ($this->input->getArgument('--non-interactive') === true && $confirm) {
			$this->error('The --non-interactive and --confirm flags cannot be combined.');
			$this->nl();

			return Command::STATUS_INCORRECT_USAGE;
		}

		$this->force = $force;
		$this->confirm = $confirm;
		$this->skippedModifiedFiles = false;

		$requested = [
			'config' => $all || $config,
			'views'  => $all || $views,
			'i18n'   => $all || $i18n,
		];

		$notFound = [];
		$published = 0;
		$packagesToPublish = $package === [] ? static::WHITELIST : array_unique($package);

		// Loop over packages and publish resources

		foreach ($packagesToPublish as $packageName) {
			$packagePath = $this->getPackagePath($packageName);

			if ($packagePath === null) {
				$notFound[] = $packageName;

				continue;
			}

			$resources = $this->getPublishableResources($packagePath);

			if ($resources === []) {
				if ($package !== []) {
					$this->write(sprintf('<blue>*</blue> The "<yellow>%s</yellow>" package has no publishable resources.', $packageName));
					$this->nl();
				}

				continue;
			}

			if ($this->publishResources($packageName, $packagePath, $resources, $requested)) {
				$published++;
			}
		}

		// Print report

		if ($this->skippedModifiedFiles) {
			$this->write('Run interactively with <yellow>--confirm</yellow> to approve each overwrite or use <yellow>--force</yellow> to overwrite all differing files without prompting.');
			$this->nl();
		}

		$success = $package === [] || $notFound === [];

		if (!$success) {
			$this->error('The following packages were not found among the installed Composer packages:');

			foreach ($notFound as $notFoundPackage) {
				$this->error(" - {$notFoundPackage}");
			}

			$this->nl();
		}

		$this->write(sprintf('Published resources from <yellow>%s</yellow> %s.', $published, $published === 1 ? 'package' : 'packages'));
		$this->nl();

		return $success ? Command::STATUS_SUCCESS : Command::STATUS_ERROR;
	}
}
