<?php declare(strict_types = 1);

namespace Tests\Cases\DI;

use Contributte\Tester\Toolkit;
use Contributte\Tester\Utils\ContainerBuilder;
use Contributte\Tester\Utils\Neonkit;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Connections\PrimaryReadReplicaConnection;
use Doctrine\DBAL\Driver\PDO\MySQL\Driver;
use Nette\DI\Compiler;
use Nettrine\DBAL\ConnectionFactory;
use Nettrine\DBAL\DI\DbalExtension;
use Nettrine\DBAL\Exceptions\LogicalException;
use Tester\Assert;

require_once __DIR__ . '/../../bootstrap.php';

// Dynamic url
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('nettrine.dbal', new DbalExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				nettrine.dbal:
					connections:
						default:
							driver: pdo_mysql
							url: %env.URL%
			NEON
			));
		})->buildWith(['env' => ['URL' => 'mysql://user:secret@db:3307/app?serverVersion=8.0.0']]);
	$container->initialize();

	/** @var Connection $connection */
	$connection = $container->getByType(Connection::class);
	$params = $connection->getParams();

	Assert::same('mysqli', $params['driver']);
	Assert::same('db', $params['host']);
	Assert::same(3307, $params['port']);
	Assert::same('user', $params['user']);
	Assert::same('secret', $params['password']);
	Assert::same('app', $params['dbname']);
	Assert::false(isset($params['url']));
});

// Dynamic port as string
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('nettrine.dbal', new DbalExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				nettrine.dbal:
					connections:
						default:
							driver: mysqli
							host: db
							port: %env.PORT%
							serverVersion: 8.0.0
			NEON
			));
		})->buildWith(['env' => ['PORT' => '3307']]);
	$container->initialize();

	/** @var Connection $connection */
	$connection = $container->getByType(Connection::class);
	$params = $connection->getParams();

	Assert::same(3307, $params['port']);
});

// Dynamic port as integer
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('nettrine.dbal', new DbalExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				nettrine.dbal:
					connections:
						default:
							driver: mysqli
							host: db
							port: %env.PORT%
							serverVersion: 8.0.0
			NEON
			));
		})->buildWith(['env' => ['PORT' => 3307]]);
	$container->initialize();

	/** @var Connection $connection */
	$connection = $container->getByType(Connection::class);
	$params = $connection->getParams();

	Assert::same(3307, $params['port']);
});

// Empty dynamic port
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('nettrine.dbal', new DbalExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				nettrine.dbal:
					connections:
						default:
							driver: mysqli
							host: db
							port: %env.PORT%
							serverVersion: 8.0.0
			NEON
			));
		})->buildWith(['env' => ['PORT' => '']]);
	$container->initialize();

	/** @var Connection $connection */
	$connection = $container->getByType(Connection::class);
	$params = $connection->getParams();

	Assert::false(isset($params['port']));
});

// Non-numeric dynamic port
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('nettrine.dbal', new DbalExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				nettrine.dbal:
					connections:
						default:
							driver: mysqli
							host: db
							port: %env.PORT%
							serverVersion: 8.0.0
			NEON
			));
		})->buildWith(['env' => ['PORT' => 'abc']]);
	$container->initialize();

	Assert::exception(
		fn () => $container->getByType(Connection::class),
		LogicalException::class,
		'Port of connection must be a number, "abc" given.'
	);
});

// Dynamic persistent, driver class and keep replica
Toolkit::test(function (): void {
	$container = ContainerBuilder::of()
		->withCompiler(static function (Compiler $compiler): void {
			$compiler->addExtension('nettrine.dbal', new DbalExtension());
			$compiler->addConfig(Neonkit::load(<<<'NEON'
				nettrine.dbal:
					connections:
						default:
							driver: pdo_mysql
							driverClass: %env.DRIVER_CLASS%
							host: db
							persistent: %env.PERSISTENT%
							keepReplica: %env.KEEP_REPLICA%
							serverVersion: 8.0.0
			NEON
			));
		})->buildWith(['env' => ['DRIVER_CLASS' => Driver::class, 'PERSISTENT' => true, 'KEEP_REPLICA' => true]]);
	$container->initialize();

	/** @var Connection $connection */
	$connection = $container->getByType(Connection::class);
	$params = $connection->getParams();

	Assert::type(Driver::class, $connection->getDriver());
	Assert::true($params['persistent'] ?? null);
	Assert::true($params['keepReplica'] ?? null);
});

// Dynamic replica url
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
								url: %env.PRIMARY%
							replica:
								read1:
									url: %env.REPLICA%
			NEON
			));
		})->buildWith(['env' => ['PRIMARY' => 'mysql://user:secret@db1/app', 'REPLICA' => 'mysql://user:secret@db2:3308/app']]);
	$container->initialize();

	/** @var Connection $connection */
	$connection = $container->getByType(Connection::class);
	$params = $connection->getParams();

	Assert::type(PrimaryReadReplicaConnection::class, $connection);
	Assert::same('db1', $params['primary']['host']);
	Assert::same('db2', $params['replica']['read1']['host']);
	Assert::same(3308, $params['replica']['read1']['port']);
});

// Dynamic url gives the same parameters as static url
$urls = [
	'mysql://app:p%40ss%2Fword@db.example.com:3307/app?serverVersion=8.0.0&charset=utf8mb4',
	'postgresql://app@db.example.com/app?serverVersion=15&sslmode=require',
	'sqlite:///data/app.db',
	'sqlite:///:memory:',
	'pdo-mysql://db.example.com?serverVersion=8.0.0',
];

foreach ($urls as $url) {
	Toolkit::test(function () use ($url): void {
		$params = [];

		foreach ([str_replace('%', '%%', $url), '%env.URL%'] as $configuredUrl) {
			$container = ContainerBuilder::of()
				->withCompiler(static function (Compiler $compiler) use ($configuredUrl): void {
					$compiler->addExtension('nettrine.dbal', new DbalExtension());
					$compiler->addConfig([
						'nettrine.dbal' => [
							'connections' => [
								'default' => ['driver' => 'pdo_sqlite', 'url' => $configuredUrl],
							],
						],
					]);
				})->buildWith(['env' => ['URL' => $url]]);
			$container->initialize();

			/** @var Connection $connection */
			$connection = $container->getByType(Connection::class);
			$params[] = array_filter($connection->getParams(), fn (mixed $value): bool => $value !== null);
		}

		Assert::equal($params[0], $params[1]);
	});
}

// Parts of url
Toolkit::test(function (): void {
	$connection = (new ConnectionFactory())->createConnection([
		'driver' => 'pdo_sqlite',
		'host' => 'overridden',
		'keepReplica' => true,
		'url' => 'mysql://app:p%40ss%2Fword@db.example.com:3307/app?serverVersion=8.0.0&charset=utf8mb4',
	]);

	Assert::equal([
		'driver' => 'mysqli',
		'host' => 'db.example.com',
		'port' => 3307,
		'user' => 'app',
		'password' => 'p@ss/word',
		'dbname' => 'app',
		'serverVersion' => '8.0.0',
		'charset' => 'utf8mb4',
		'keepReplica' => true,
	], $connection->getParams());
});

// Static port
foreach ([3307, '3307'] as $port) {
	Toolkit::test(function () use ($port): void {
		$container = ContainerBuilder::of()
			->withCompiler(static function (Compiler $compiler) use ($port): void {
				$compiler->addExtension('nettrine.dbal', new DbalExtension());
				$compiler->addConfig([
					'nettrine.dbal' => [
						'connections' => [
							'default' => ['driver' => 'mysqli', 'host' => 'db', 'port' => $port, 'serverVersion' => '8.0.0'],
						],
					],
				]);
			})->build();

		/** @var Connection $connection */
		$connection = $container->getByType(Connection::class);

		Assert::same(3307, $connection->getParams()['port'] ?? null);
	});
}

// Ports of primary and replicas
Toolkit::test(function (): void {
	$connection = (new ConnectionFactory())->createConnection([
		'driver' => 'pdo_mysql',
		'wrapperClass' => PrimaryReadReplicaConnection::class,
		'serverVersion' => '8.0.0',
		'primary' => ['host' => 'db1', 'port' => '3307'],
		'replica' => [
			'read1' => ['host' => 'db2', 'port' => ''],
			'read2' => ['host' => 'db3', 'port' => 3308],
		],
	]);
	$params = $connection->getParams();

	Assert::same(['host' => 'db1', 'port' => 3307], array_intersect_key($params['primary'] ?? [], ['host' => true, 'port' => true]));
	Assert::same(['host' => 'db2'], array_intersect_key($params['replica']['read1'] ?? [], ['host' => true, 'port' => true]));
	Assert::same(['host' => 'db3', 'port' => 3308], array_intersect_key($params['replica']['read2'] ?? [], ['host' => true, 'port' => true]));
});

// Invalid ports
foreach (['-1', '33.07', '3307 ', '%env.PORT%'] as $port) {
	Toolkit::test(function () use ($port): void {
		Assert::exception(
			fn () => (new ConnectionFactory())->createConnection(['driver' => 'pdo_mysql', 'primary' => ['port' => $port]]),
			LogicalException::class,
			sprintf('Port of connection must be a number, "%s" given.', str_replace('%', '%%', $port))
		);
	});
}
