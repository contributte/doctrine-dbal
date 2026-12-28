<?php declare(strict_types = 1);

namespace Tests\Cases\Tracy;

use Composer\InstalledVersions;
use Contributte\Tester\Toolkit;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connections\PrimaryReadReplicaConnection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryException;
use LogicException;
use Nettrine\DBAL\ConnectionFactory;
use Nettrine\DBAL\Middleware\Debug\DebugMiddleware;
use Nettrine\DBAL\Middleware\Debug\DebugQuery;
use Nettrine\DBAL\Middleware\Debug\DebugStack;
use Nettrine\DBAL\Tracy\ConnectionPanel;
use PDO;
use PDOException;
use Tester\Assert;
use Tracy\Bar;
use Tracy\BlueScreen;

require_once __DIR__ . '/../../bootstrap.php';

// Question mark in literal
Toolkit::test(function (): void {
	$stack = new DebugStack();
	$configuration = new Configuration();
	$configuration->setMiddlewares([new DebugMiddleware($stack)]);
	$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration);
	$panel = ConnectionPanel::initialize($stack, $connection, 'default', new Bar(), new BlueScreen());

	$connection->fetchOne("SELECT 'really?' WHERE 1 = ?", [1]);

	Assert::contains('1q', $panel->getTab());
	Assert::contains('really?', $panel->getPanel());
});

// Parser of the connection platform is used and closed connection is not reopened
Toolkit::test(function (): void {
	$stack = new DebugStack();
	$configuration = new Configuration();
	$configuration->setMiddlewares([new DebugMiddleware($stack)]);
	$connection = (new ConnectionFactory())->createConnection(['driver' => 'pdo_mysql', 'host' => 'invalid', 'serverVersion' => '8.0.0'], $configuration);
	$panel = ConnectionPanel::initialize($stack, $connection, 'default', new Bar(), new BlueScreen());

	$query = new DebugQuery("SELECT 'it\\'s ?' WHERE id = ?");
	$query->setValue(1, 123456, ParameterType::INTEGER);
	$stack->addQuery('default', $query);

	$html = html_entity_decode(strip_tags($panel->getPanel()), ENT_QUOTES | ENT_HTML5);

	// Parser of MySQL platform supports backslash escapes since doctrine/dbal 4.3.5
	if (version_compare((string) InstalledVersions::getVersion('doctrine/dbal'), '4.3.5', '>=')) {
		Assert::contains("SELECT 'it\\'s ?' WHERE id = 123456", $html);
	}

	Assert::contains('Queries: 1', $html);
	Assert::false($connection->isConnected());
});

// Values are displayed for parameters bound in different order
Toolkit::test(function (): void {
	$stack = new DebugStack();
	$configuration = new Configuration();
	$configuration->setMiddlewares([new DebugMiddleware($stack)]);
	$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration);
	$panel = ConnectionPanel::initialize($stack, $connection, 'default', new Bar(), new BlueScreen());

	$statement = $connection->prepare('SELECT ? AS id, ? AS role');
	$statement->bindValue(2, 'admin');
	$statement->bindValue(1, 123456, ParameterType::INTEGER);

	Assert::equal(['id' => 123456, 'role' => 'admin'], $statement->executeQuery()->fetchAssociative());
	Assert::contains('SELECT 123456 AS id, admin AS role', strip_tags($panel->getPanel()));
});

// Named parameters with the leading colon and parameters without value, SQLite uses null instead of it
Toolkit::test(function (): void {
	foreach ([
		['SELECT :id AS id', [':id' => 123456], 'SELECT 123456 AS id'],
		['SELECT :id AS id', ['id' => 123456], 'SELECT 123456 AS id'],
		['SELECT :id AS id, :name AS name', ['id' => 123456], 'SELECT :id AS id, :name AS name'],
		['SELECT ? AS id, ? AS name', [1 => 123456], 'SELECT 123456 AS id, ? AS name'],
	] as [$sql, $params, $expected]) {
		$stack = new DebugStack();
		$configuration = new Configuration();
		$configuration->setMiddlewares([new DebugMiddleware($stack)]);
		$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration);
		$panel = ConnectionPanel::initialize($stack, $connection, 'default', new Bar(), new BlueScreen());

		$statement = $connection->prepare($sql);

		foreach ($params as $name => $value) {
			$statement->bindValue($name, $value);
		}

		Assert::same('123456', (string) $statement->executeQuery()->fetchOne());
		Assert::contains($expected, strip_tags($panel->getPanel()));
	}
});

// Platform is not detected when there are no queries
Toolkit::test(function (): void {
	$connection = DriverManager::getConnection(['driver' => 'pdo_mysql', 'host' => 'invalid']);
	$panel = ConnectionPanel::initialize(new DebugStack(), $connection, 'default', new Bar(), new BlueScreen());

	Assert::notContains('ms', strip_tags($panel->getTab()));
	Assert::contains('No queries', $panel->getPanel());
	Assert::false($connection->isConnected());
});

// Passwords of primary and replicas are masked
Toolkit::test(function (): void {
	$stack = new DebugStack();
	$configuration = new Configuration();
	$configuration->setMiddlewares([new DebugMiddleware($stack)]);
	$connection = DriverManager::getConnection([
		'driver' => 'pdo_sqlite',
		'wrapperClass' => PrimaryReadReplicaConnection::class,
		'primary' => ['memory' => true, 'host' => 'db-primary', 'password' => 'primary-secret'],
		'replica' => [
			'read1' => ['memory' => true, 'host' => 'db-read1', 'password' => 'replica1-secret'],
			'read2' => ['memory' => true, 'host' => 'db-read2', 'password' => 'replica2-secret'],
		],
	], $configuration);
	$panel = ConnectionPanel::initialize($stack, $connection, 'default', new Bar(), new BlueScreen());

	$connection->fetchOne('SELECT 1');
	$html = $panel->getPanel();

	Assert::notContains('primary-secret', $html);
	Assert::notContains('replica1-secret', $html);
	Assert::notContains('replica2-secret', $html);
	Assert::contains('db-primary', $html);
	Assert::contains('db-read1', $html);
	Assert::contains('db-read2', $html);
	Assert::same('primary-secret', $connection->getParams()['primary']['password'] ?? null);
});

// Password of connection is masked, other parameters are displayed
Toolkit::test(function (): void {
	$connection = DriverManager::getConnection([
		'driver' => 'pdo_mysql',
		'serverVersion' => '8.0.0',
		'host' => 'db.example.com',
		'user' => 'app',
		'password' => 'connection-secret',
		'driverOptions' => ['password' => 'option-secret', 'timeout' => 123456],
	]);
	$stack = new DebugStack();
	$stack->addQuery('default', new DebugQuery('SELECT 1'));
	$panel = ConnectionPanel::initialize($stack, $connection, 'default', new Bar(), new BlueScreen());

	$html = $panel->getPanel();

	Assert::notContains('connection-secret', $html);
	Assert::notContains('option-secret', $html);
	Assert::contains('db.example.com', $html);
	Assert::contains('123456', $html);
});

// SQL is escaped in blue screen
Toolkit::test(function (): void {
	ini_set('zend.exception_ignore_args', '0');
	$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

	try {
		$connection->executeQuery('SELECT unknown /* <b> */');
		Assert::fail('Exception expected');
	} catch (DriverException $e) {
		$panel = ConnectionPanel::renderException($e->getPrevious()?->getPrevious());
		Assert::same('SELECT unknown /* &lt;b&gt; */', $panel['panel'] ?? null);
	}
});

// SQL of PDO is escaped in blue screen
foreach (['query', 'prepare'] as $method) {
	Toolkit::test(function () use ($method): void {
		ini_set('zend.exception_ignore_args', '0');
		$pdo = new PDO('sqlite::memory:');

		$e = Assert::exception(fn () => $pdo->$method('SELECT unknown /* <b> */'), PDOException::class);
		Assert::same(['tab' => 'SQL', 'panel' => 'SELECT unknown /* &lt;b&gt; */'], ConnectionPanel::renderException($e));

		ini_set('zend.exception_ignore_args', '1');
		$e = Assert::exception(fn () => $pdo->$method('SELECT unknown'), PDOException::class);
		Assert::null(ConnectionPanel::renderException($e));
	});
}

// DQL is escaped in blue screen
Toolkit::test(function (): void {
	$dql = 'SELECT u FROM User u WHERE u.name = "<b>"';
	$panel = ConnectionPanel::renderException(new QueryException('Syntax error', 0, new LogicException($dql)));

	Assert::same(['tab' => 'DQL', 'panel' => 'SELECT u FROM User u WHERE u.name = &quot;&lt;b&gt;&quot;'], $panel);
});

// Other exceptions have no panel
Toolkit::test(function (): void {
	Assert::null(ConnectionPanel::renderException(null));
	Assert::null(ConnectionPanel::renderException(new LogicException('SELECT 1')));
	Assert::null(ConnectionPanel::renderException(new QueryException('Syntax error')));
	Assert::null(ConnectionPanel::renderException(new PDOException('Connection refused')));
});

// Exception without arguments in trace
Toolkit::test(function (): void {
	ini_set('zend.exception_ignore_args', '1');
	$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

	try {
		$connection->executeQuery('SELECT unknown');
		Assert::fail('Exception expected');
	} catch (DriverException $e) {
		Assert::null(ConnectionPanel::renderException($e->getPrevious()?->getPrevious()));
	}
});
