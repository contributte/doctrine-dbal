<?php declare(strict_types = 1);

namespace Nettrine\DBAL;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ConnectionException;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\Types\Type;
use Nettrine\DBAL\DI\DbalExtension;
use Nettrine\DBAL\Exceptions\LogicalException;

/**
 * @see https://github.com/doctrine/DoctrineBundle
 * @phpstan-import-type Params from DriverManager
 */
class ConnectionFactory
{

	/** @var array<string, class-string<Type>> */
	private array $typesConfig = [];

	/** @var array<string, string> */
	private array $typesMapping = [];

	private bool $initialized = false;

	/**
	 * @param array<string, class-string<Type>> $typesConfig
	 * @param array<string, string> $typesMapping
	 */
	public function __construct(array $typesConfig = [], array $typesMapping = [])
	{
		$this->typesConfig = $typesConfig;
		$this->typesMapping = $typesMapping;
	}

	/**
	 * @phpstan-param Params $params
	 * @param array<string, string> $typesMapping
	 */
	public function createConnection(
		array $params,
		?Configuration $config = null,
		array $typesMapping = []
	): Connection
	{
		if (!$this->initialized) {
			$this->initializeTypes();
		}

		$config ??= new Configuration();
		/** @phpstan-var Params $params */
		$params = $this->resolveParams($params);
		$connection = DriverManager::getConnection($params, $config);
		$platform = $this->getDatabasePlatform($connection);

		// Register types mapping (global)
		foreach ($this->typesMapping as $dbType => $doctrineType) {
			$platform->registerDoctrineTypeMapping($dbType, $doctrineType);
		}

		// Register types mapping (local)
		foreach ($typesMapping as $dbType => $doctrineType) {
			$platform->registerDoctrineTypeMapping($dbType, $doctrineType);
		}

		return $connection;
	}

	/**
	 * Resolves values known only at runtime (e.g. from environment)
	 *
	 * @param mixed[] $params
	 * @return mixed[]
	 */
	private function resolveParams(array $params): array
	{
		if (isset($params['url']) && is_string($params['url'])) {
			$params = array_merge($params, (new DsnParser(DbalExtension::DSN_MAPPING))->parse($params['url']));
		}

		unset($params['url']);

		if (isset($params['port']) && is_string($params['port'])) {
			if ($params['port'] === '') {
				unset($params['port']);
			} elseif (ctype_digit($params['port'])) {
				$params['port'] = (int) $params['port'];
			} else {
				throw new LogicalException(sprintf('Port of connection must be a number, "%s" given.', $params['port']));
			}
		}

		if (isset($params['primary']) && is_array($params['primary'])) {
			$params['primary'] = $this->resolveParams($params['primary']);
		}

		if (isset($params['replica']) && is_array($params['replica'])) {
			foreach ($params['replica'] as $name => $replica) {
				$params['replica'][$name] = is_array($replica) ? $this->resolveParams($replica) : $replica;
			}
		}

		return $params;
	}

	private function getDatabasePlatform(Connection $connection): AbstractPlatform
	{
		try {
			return $connection->getDatabasePlatform();
		} catch (DriverException $driverException) {
			throw new ConnectionException(
				'An exception occurred while establishing a connection to figure out your platform version.' . PHP_EOL .
				"You can circumvent this by setting a 'serverVersion' configuration value" . PHP_EOL . PHP_EOL .
				'For further information have a look at:' . PHP_EOL .
				'https://github.com/doctrine/DoctrineBundle/issues/673',
				0,
				$driverException,
			);
		}
	}

	private function initializeTypes(): void
	{
		foreach ($this->typesConfig as $type => $class) {
			// @phpstan-ignore staticMethod.deprecated
			if (Type::hasType($type)) {
				// @phpstan-ignore staticMethod.deprecated
				Type::overrideType($type, $class);
			} else {
				// @phpstan-ignore staticMethod.deprecated
				Type::addType($type, $class);
			}
		}

		$this->initialized = true;
	}

}
