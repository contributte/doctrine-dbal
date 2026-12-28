<?php declare(strict_types = 1);

namespace Tests\Cases\Tracy;

use Composer\InstalledVersions;
use Contributte\Tester\Toolkit;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\ParameterType;
use Nettrine\DBAL\ConnectionFactory;
use Nettrine\DBAL\Middleware\Debug\DebugMiddleware;
use Nettrine\DBAL\Middleware\Debug\DebugQuery;
use Nettrine\DBAL\Middleware\Debug\DebugStack;
use Nettrine\DBAL\Tracy\ConnectionPanel;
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

// Platform is not detected when there are no queries
Toolkit::test(function (): void {
	$connection = DriverManager::getConnection(['driver' => 'pdo_mysql', 'host' => 'invalid']);
	$panel = ConnectionPanel::initialize(new DebugStack(), $connection, 'default', new Bar(), new BlueScreen());

	Assert::notContains('ms', strip_tags($panel->getTab()));
	Assert::contains('No queries', $panel->getPanel());
	Assert::false($connection->isConnected());
});
