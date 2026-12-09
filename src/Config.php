<?php

namespace ByJG\Config;

use ByJG\Config\Exception\ConfigException;
use ByJG\Config\Exception\ConfigNotFoundException;
use ByJG\Config\Exception\DependencyInjectionException;
use ByJG\Config\Exception\KeyNotFoundException;
use ByJG\Config\Exception\RunTimeException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\SimpleCache\InvalidArgumentException;
use ReflectionException;

/**
 * Configuration and Container Facade
 *
 * This class provides a convenient static interface to access the container functionality
 * without the need to pass around the container instance. It acts as a facade for
 * the Container class.
 *
 * Usage (Auto-Initialization):
 * 1. Create config/ConfigBootstrap.php that implements ConfigInitializeInterface
 * 2. Access container values and services directly:
 *    $value = Config::get('config.key');
 *    $rawValue = Config::raw('config.key');
 *
 * Usage (Manual Initialization):
 * 1. Initialize the container with a Definition:
 *    Config::initialize($definition, $env);
 * 2. Access container values and services:
 *    $value = Config::get('config.key');
 *
 * This facade provides static access to both configuration values and dependency injection,
 * similar to Laravel's Config facade but with extended container functionality.
 */
class Config
{
    private static ?Container $container = null;

    private static ?Definition $definition = null;

    /**
     * Gets the container instance.
     *
     * Intended for code that must hand the container to a collaborator but is built
     * outside dependency injection — a test harness constructing its own server, for
     * example. Inside a DI definition, use {@see Param::container()} instead: it is
     * resolved from the container that is already injected, so it needs no facade and
     * is safe within eager singletons.
     *
     * Do NOT call this from a configuration definition file. Config::$container is
     * assigned only after Definition::build() returns, and Container::__construct()
     * resolves eager singletons before that — so a call made during the build recurses
     * into autoInitialize() and fails.
     *
     * @return Container
     * @throws ConfigException
     * @throws ConfigNotFoundException
     * @throws InvalidArgumentException
     * @throws RunTimeException if the container is not initialized
     */
    public static function getContainer(): Container
    {
        if (is_null(self::$container)) {
            self::autoInitialize();
        }
        if (is_null(self::$container)) {
            throw new RunTimeException("Container could not be initialized.");
        }
        return self::$container;
    }

    /**
     * Attempts to auto-initialize the container by loading a bootstrap file
     *
     * Looks for a ConfigBootstrap.php file in the config directory that implements
     * ConfigInitializeInterface. If found, it will use it to initialize the container.
     *
     * @return void
     * @throws ConfigException
     * @throws ConfigNotFoundException
     * @throws InvalidArgumentException
     * @throws RunTimeException if no bootstrap file is found or initialization fails
     */
    private static function autoInitialize(): void
    {
        $bootstrapFile = Definition::findBaseDir() . '/ConfigBootstrap.php';

        if (!file_exists($bootstrapFile)) {
            throw new RunTimeException("Environment isn't build yet. Please call Config::initialize() or create a config/ConfigBootstrap.php file that implements ConfigInitializeInterface.");
        }

        $bootstrap = require $bootstrapFile;

        if (!$bootstrap instanceof ConfigInitializeInterface) {
            throw new RunTimeException("The config/ConfigBootstrap.php file must return an instance of ConfigInitializeInterface.");
        }

        $env = getenv('APP_ENV') ?: null;
        $definition = $bootstrap->loadDefinition($env);
        self::initialize($definition, $env);
    }

    /**
     * Retrieves an entry from the container
     *
     * This method not only retrieves a value from the configuration but also
     * resolves dependencies for class instantiation if the value is a class name.
     *
     * @param string $id The identifier of the entry to look for
     * @param mixed ...$parameters Additional parameters to pass to the constructor if instantiating a class
     * @return mixed The entry value or instantiated class
     * @throws ConfigException
     * @throws ContainerExceptionInterface
     * @throws DependencyInjectionException
     * @throws InvalidArgumentException
     * @throws KeyNotFoundException
     * @throws NotFoundExceptionInterface
     * @throws ReflectionException
     * @throws RunTimeException
     */
    public static function get(string $id, mixed ...$parameters): mixed
    {
        return self::getContainer()->get($id, ...$parameters);
    }

    /**
     * Retrieves a raw value from the container without processing
     *
     * Unlike get(), this method returns the raw value without attempting to
     * instantiate classes or resolve dependencies.
     *
     * @param string $id The identifier of the entry to look for
     * @return mixed The raw entry value
     * @throws ConfigException
     * @throws ConfigNotFoundException
     * @throws InvalidArgumentException
     * @throws KeyNotFoundException
     * @throws RunTimeException
     */
    public static function raw(string $id): mixed
    {
        return self::getContainer()->raw($id);
    }

    /**
     * Checks if the container can return an entry for the given identifier
     *
     * @param string $id The identifier to check for
     * @return bool True if the container contains the given identifier, false otherwise
     * @throws ConfigException
     * @throws ConfigNotFoundException
     * @throws InvalidArgumentException
     * @throws RunTimeException if the container is not initialized
     */
    public static function has(string $id): bool
    {
        return self::getContainer()->has($id);
    }

    /**
     * Gets the value as a filename
     *
     * This method is useful for file-based configuration values where the path
     * needs to be resolved relative to the project root.
     *
     * @param string $id The identifier of the entry to get as a filename
     * @return string The resolved filename
     * @throws ConfigException
     * @throws ConfigNotFoundException
     * @throws InvalidArgumentException
     * @throws RunTimeException if the container is not initialized
     */
    public static function getAsFilename(string $id): string
    {
        return self::getContainer()->getAsFilename($id);
    }

    /**
     * Initializes the container with the given definition
     *
     * This method can be called to manually initialize the container.
     * If not called, the container will auto-initialize from config/ConfigBootstrap.php
     * when first accessed.
     *
     * @param Definition $definition The configuration definition
     * @param string|null $env Optional environment name to build the configuration for
     * @return void
     * @throws ConfigException
     * @throws ConfigNotFoundException
     * @throws InvalidArgumentException
     */
    public static function initialize(Definition $definition, ?string $env = null): void
    {
        self::$container = $definition->build($env);
        self::$definition = $definition;
    }

    /**
     * Tells whether the container exists, without initializing it
     *
     * Unlike get(), has() and definition(), it never runs the auto-initialization from
     * config/ConfigBootstrap.php and never throws: it is false until Config::initialize() is called
     * or the first access auto-initializes the container, and again after reset(). Use it in code
     * that can run without a configuration (a library used outside an application, a unit test).
     *
     * @return bool
     */
    public static function isInitialized(): bool
    {
        return self::$container !== null;
    }

    /**
     * Resets the container and definition to null
     *
     * This clears the current container and definition, allowing for re-initialization.
     * Useful for testing or when you need to switch configurations at runtime.
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$container = null;
        self::$definition = null;
    }

    /**
     * Gets the Definition instance
     *
     * Returns the current Definition instance. If not initialized, will attempt
     * to auto-initialize from config/ConfigBootstrap.php.
     *
     * @return Definition|null The definition instance, or null if auto-initialization fails
     * @throws ConfigException
     * @throws ConfigNotFoundException
     * @throws InvalidArgumentException
     * @throws RunTimeException if auto-initialization fails
     */
    public static function definition(): ?Definition
    {
        if (is_null(self::$definition)) {
            self::autoInitialize();
        }
        return self::$definition;
    }
}
