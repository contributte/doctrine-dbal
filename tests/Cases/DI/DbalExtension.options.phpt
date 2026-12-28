<?php declare(strict_types = 1);

namespace Tests\Cases\DI;

use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\ContainerBuilder;
use Contributte\Tester\Utils\Neonkit;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Connections\PrimaryReadReplicaConnection;
use Doctrine\DBAL\Driver\PDO\SQLite\Driver;
use Nette\DI\Compiler;
use Nette\Schema\ValidationException;
use Nettrine\DBAL\DI\DbalExtension;
use Tester\Assert;

require_once __DIR__ . '/../../bootstrap.php';

// Options of drivers
$network = ['dbname' => 'app', 'host' => 'db', 'password' => 'secret', 'port' => 1234, 'user' => 'app'];
$mysql = $network + ['charset' => 'utf8mb4', 'unix_socket' => '/run/mysqld/mysqld.sock', 'serverVersion' => '8.0.0'];
$postgres = $network + [
	'application_name' => 'app',
	'charset' => 'utf8',
	'gssencmode' => 'disable',
	'sslcert' => '/etc/ssl/client.crt',
	'sslcrl' => '/etc/ssl/root.crl',
	'sslkey' => '/etc/ssl/client.key',
	'sslmode' => 'verify-full',
	'sslrootcert' => '/etc/ssl/ca.crt',
	'serverVersion' => '15',
];
$oracle = $network + [
	'charset' => 'AL32UTF8',
	'connectstring' => 'db:1521/app',
	'exclusive' => false,
	'instancename' => 'app1',
	'persistent' => true,
	'pooled' => true,
	'protocol' => 'TCP',
	'service' => true,
	'servicename' => 'app',
	'serverVersion' => '19',
];
$drivers = [
	'pdo_sqlite' => ['memory' => true, 'password' => 'secret', 'path' => '/data/app.db', 'user' => 'app', 'host' => 'localhost'],
	'sqlite3' => ['memory' => true, 'path' => '/data/app.db', 'host' => 'localhost'],
	'pdo_mysql' => $mysql + ['persistent' => true],
	'mysqli' => $mysql + [
		'persistent' => true,
		'ssl_ca' => '/etc/ssl/ca.crt',
		'ssl_capath' => '/etc/ssl/certs',
		'ssl_cert' => '/etc/ssl/client.crt',
		'ssl_cipher' => 'AES256-SHA',
		'ssl_key' => '/etc/ssl/client.key',
	],
	'pdo_pgsql' => $postgres + ['persistent' => true],
	'pgsql' => $postgres,
	'pdo_oci' => $oracle,
	'oci8' => $oracle,
	'pdo_sqlsrv' => $network + ['charset' => 'UTF-8', 'persistent' => true, 'serverVersion' => '15'],
	'sqlsrv' => $network + ['charset' => 'UTF-8', 'serverVersion' => '15'],
	'ibm_db2' => $network + ['persistent' => true, 'serverVersion' => '11.5'],
];

foreach ($drivers as $driver => $options) {
	Toolkit::test(function () use ($driver, $options): void {
		$options += ['driver' => $driver, 'defaultTableOptions' => ['charset' => 'utf8mb4'], 'driverOptions' => ['timeout' => 5], 'keepReplica' => true];
		$container = ContainerBuilder::of()
			->withCompiler(static function (Compiler $compiler) use ($options): void {
				$compiler->addExtension('nettrine.dbal', new DbalExtension());
				$compiler->addConfig(['nettrine.dbal' => ['connections' => ['default' => $options]]]);
			})->build();

		/** @var Connection $connection */
		$connection = $container->getByType(Connection::class);

		Assert::equal($options, array_intersect_key($connection->getParams(), $options));
		Assert::false($connection->isConnected());
	});
}

// Persistent is not set by default
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('nettrine.dbal', new DbalExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				nettrine.dbal:
					connections:
						default:
							driver: pdo_mysql
							host: db
							serverVersion: 8.0.0
			NEON
			));
		})->build();

	/** @var Connection $connection */
	$connection = $container->getByType(Connection::class);
	$params = $connection->getParams();

	foreach (['persistent', 'keepReplica', 'driverClass', 'port', 'url'] as $option) {
		Assert::null($params[$option] ?? null);
	}
});

// Option not supported by driver
Toolkit::test(function (): void {
	Assert::exception(function (): void {
		ContainerBuilder::of()
			->withCompiler(static function (Compiler $compiler): void {
				$compiler->addExtension('nettrine.dbal', new DbalExtension());
				$compiler->addConfig(Neonkit::load(<<<'NEON'
					nettrine.dbal:
						connections:
							default:
								driver: pdo_sqlite
								path: ":memory:"
								persistent: true
				NEON
				));
			})->build();
	}, ValidationException::class, "Unexpected item 'connections\u{a0}›\u{a0}default\u{a0}›\u{a0}persistent'%A?%");
});

// Driver class and keep replica
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('nettrine.dbal', new DbalExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				nettrine.dbal:
					connections:
						default:
							driver: pdo_sqlite
							driverClass: Doctrine\DBAL\Driver\PDO\SQLite\Driver
							path: ":memory:"
							keepReplica: true
			NEON
			));
		})->build();

	/** @var Connection $connection */
	$connection = $container->getByType(Connection::class);
	$params = $connection->getParams();

	Assert::type(Driver::class, $connection->getDriver());
	Assert::true($params['keepReplica']);
});

// Memory without path
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('nettrine.dbal', new DbalExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				nettrine.dbal:
					connections:
						default:
							driver: pdo_sqlite
							memory: true
			NEON
			));
		})->build();

	/** @var Connection $connection */
	$connection = $container->getByType(Connection::class);

	Assert::equal(1, $connection->fetchOne('SELECT 1'));
});

// Unix socket without host
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('nettrine.dbal', new DbalExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				nettrine.dbal:
					connections:
						default:
							driver: pdo_mysql
							unix_socket: /run/mysqld/mysqld.sock
							serverVersion: 8.0.0
			NEON
			));
		})->build();

	/** @var Connection $connection */
	$connection = $container->getByType(Connection::class);
	$params = $connection->getParams();

	Assert::same('/run/mysqld/mysqld.sock', $params['unix_socket']);
});

// Primary and replica without host of connection
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('nettrine.dbal', new DbalExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				nettrine.dbal:
					connections:
						default:
							driver: pdo_mysql
							wrapperClass: Doctrine\DBAL\Connections\PrimaryReadReplicaConnection
							serverVersion: 8.0.0
							primary:
								host: db1
							replica:
								read1:
									host: db2
			NEON
			));
		})->build();

	/** @var Connection $connection */
	$connection = $container->getByType(Connection::class);
	$params = $connection->getParams();

	Assert::type(PrimaryReadReplicaConnection::class, $connection);
	Assert::same('db1', $params['primary']['host'] ?? null);
	Assert::same('db2', $params['replica']['read1']['host'] ?? null);
});
