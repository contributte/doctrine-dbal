<?php declare(strict_types = 1);

namespace Tests\Cases\Utils;

use Contributte\Tester\Toolkit;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\SQL\Parser;
use Nettrine\DBAL\Utils\QueryUtils;
use Tester\Assert;

require_once __DIR__ . '/../../bootstrap.php';

// Test highlight basic SQL
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users WHERE id = 1';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong style="color:#2D44AD">SELECT</strong>', $result);
	Assert::contains('<strong style="color:#2D44AD">FROM</strong>', $result);
	Assert::contains('<strong style="color:#2D44AD">WHERE</strong>', $result);
});

// Test highlight INSERT statement
Toolkit::test(function (): void {
	$sql = 'INSERT INTO users (name, email) VALUES (?, ?)';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong style="color:#2D44AD">INSERT INTO</strong>', $result);
	Assert::contains('<strong style="color:#2D44AD">VALUES</strong>', $result);
});

// Test highlight UPDATE statement
Toolkit::test(function (): void {
	$sql = 'UPDATE users SET name = ? WHERE id = ?';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong style="color:#2D44AD">UPDATE</strong>', $result);
	Assert::contains('<strong style="color:#2D44AD">SET</strong>', $result);
});

// Test highlight DELETE statement
Toolkit::test(function (): void {
	$sql = 'DELETE FROM users WHERE id = ?';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong style="color:#2D44AD">DELETE</strong>', $result);
});

// Test highlight with JOIN
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users LEFT JOIN orders ON users.id = orders.user_id';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong style="color:#2D44AD">LEFT JOIN</strong>', $result);
	Assert::contains('<strong>ON</strong>', $result);
});

// Test highlight with keywords AND, OR, IN
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users WHERE status = 1 AND role IN (1, 2) OR active = TRUE';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong>AND</strong>', $result);
	Assert::contains('<strong>OR</strong>', $result);
	Assert::contains('<strong>IN</strong>', $result);
	Assert::contains('<strong>TRUE</strong>', $result);
});

// Test highlight with comments
Toolkit::test(function (): void {
	$sql = 'SELECT /* comment */ * FROM users';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<em style="color:gray">/* comment */</em>', $result);
});

// Test highlight escapes HTML
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users WHERE name = "<script>alert(1)</script>"';
	$result = QueryUtils::highlight($sql);

	Assert::notContains('<script>', $result);
	Assert::contains('&lt;script&gt;', $result);
});

// Test getSource with empty source paths
Toolkit::test(function (): void {
	$result = QueryUtils::getSource([], []);

	Assert::equal([], $result);
});

// Test getSource with matching path
Toolkit::test(function (): void {
	$sourcePaths = [__DIR__];
	$backtrace = [
		['file' => __DIR__ . '/Service.php', 'line' => '42'],
		['file' => '/vendor/doctrine/dbal/Connection.php', 'line' => '100'],
	];

	$result = QueryUtils::getSource($sourcePaths, $backtrace);

	Assert::count(1, $result);
	Assert::contains('/Service.php', $result[0]['file']);
});

// Test getSource skips entries without file/line
Toolkit::test(function (): void {
	$sourcePaths = [__DIR__];
	$backtrace = [
		['file' => null, 'line' => null],
		['file' => __DIR__ . '/Service.php', 'line' => '42'],
	];

	$result = QueryUtils::getSource($sourcePaths, $backtrace);

	Assert::count(1, $result);
});

// Test expand with positional parameters (no conversion needed)
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users WHERE id = ?';
	$params = ['1'];
	$types = [0 => ParameterType::STRING];

	[$resultSql, $resultParams] = QueryUtils::expand($sql, $params, $types);

	Assert::equal($sql, $resultSql);
	Assert::equal($params, $resultParams);
});

// Test expand with named parameters
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users WHERE id = :id';
	$params = ['id' => '1'];
	$types = ['id' => ParameterType::STRING];

	[$resultSql] = QueryUtils::expand($sql, $params, $types);

	Assert::notEqual($sql, $resultSql);
	Assert::contains('?', $resultSql);
});

// Test expand with array parameter
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users WHERE id IN (?)';
	$params = [[1, 2, 3]];
	$types = [ArrayParameterType::INTEGER];

	[$resultSql, $resultParams] = QueryUtils::expand($sql, $params, $types);

	Assert::contains('?, ?, ?', $resultSql);
	Assert::count(3, $resultParams);
});

// Test expandSql basic replacement
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users WHERE id = ?';
	$params = ['1'];

	$result = QueryUtils::expandSql($sql, $params);

	Assert::equal('SELECT * FROM users WHERE id = 1', $result);
});

// Test expandSql with multiple parameters
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users WHERE id = ? AND name = ?';
	$params = ['1', "'John'"];

	$result = QueryUtils::expandSql($sql, $params);

	Assert::equal("SELECT * FROM users WHERE id = 1 AND name = 'John'", $result);
});

// Test expandSql preserves LIKE patterns with %
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users WHERE name LIKE ?';
	$params = ["'%john%'"];

	$result = QueryUtils::expandSql($sql, $params);

	Assert::equal("SELECT * FROM users WHERE name LIKE '%john%'", $result);
});

// Test highlight INNER JOIN
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users INNER JOIN orders ON users.id = orders.user_id';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong style="color:#2D44AD">INNER JOIN</strong>', $result);
});

// Test highlight GROUP BY and ORDER BY
Toolkit::test(function (): void {
	$sql = 'SELECT COUNT(*) FROM users GROUP BY status ORDER BY created_at';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong style="color:#2D44AD">GROUP BY</strong>', $result);
	Assert::contains('<strong style="color:#2D44AD">ORDER BY</strong>', $result);
});

// Test highlight LIMIT and OFFSET
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users LIMIT 10 OFFSET 20';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong style="color:#2D44AD">LIMIT</strong>', $result);
	Assert::contains('<strong style="color:#2D44AD">OFFSET</strong>', $result);
});

// Test highlight NULL and NOT NULL
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users WHERE deleted_at IS NULL AND status IS NOT NULL';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong>IS</strong>', $result);
	Assert::contains('<strong>NULL</strong>', $result);
	Assert::contains('<strong>NOT</strong>', $result);
});

// Test highlight DISTINCT
Toolkit::test(function (): void {
	$sql = 'SELECT DISTINCT name FROM users';
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong>DISTINCT</strong>', $result);
});

// Test highlight LIKE
Toolkit::test(function (): void {
	$sql = "SELECT * FROM users WHERE name LIKE '%john%'";
	$result = QueryUtils::highlight($sql);

	Assert::contains('<strong>LIKE</strong>', $result);
});

// getSource skips missing source path
Toolkit::test(function (): void {
	$backtrace = [
		['file' => __DIR__ . '/Service.php', 'line' => '42'],
		['file' => '/vendor/doctrine/dbal/Connection.php', 'line' => '100'],
	];

	Assert::same([], QueryUtils::getSource([__DIR__ . '/missing'], $backtrace));
	Assert::same([$backtrace[0]], QueryUtils::getSource([__DIR__ . '/missing', __DIR__], $backtrace));
});

// Test expandSql expands only real parameters
Toolkit::test(function (): void {
	Assert::same("SELECT 'a?' WHERE id = 1", QueryUtils::expandSql("SELECT 'a?' WHERE id = ?", [1]));
	Assert::same("SELECT 'really?'", QueryUtils::expandSql("SELECT 'really?'", []));
	Assert::same("SELECT 1 -- why?\n", QueryUtils::expandSql("SELECT 1 -- why?\n", []));
	Assert::same('SELECT /* why? */ 1', QueryUtils::expandSql('SELECT /* why? */ ?', [1]));
	Assert::same('SELECT "paid?" FROM orders WHERE id = 1', QueryUtils::expandSql('SELECT "paid?" FROM orders WHERE id = ?', [1]));
	Assert::same("SELECT data ?? 'key'", QueryUtils::expandSql("SELECT data ?? 'key'", []));
	Assert::same("SELECT * FROM users WHERE name LIKE '%john%' AND id = 1", QueryUtils::expandSql("SELECT * FROM users WHERE name LIKE '%john%' AND id = ?", [1]));
	Assert::same('SELECT :id, 1', QueryUtils::expandSql('SELECT :id, ?', [1]));
});

// Test expandSql with missing and extra parameters
Toolkit::test(function (): void {
	Assert::same('SELECT ?', QueryUtils::expandSql('SELECT ?', []));
	Assert::same('SELECT 1, ?', QueryUtils::expandSql('SELECT ?, ?', [1]));
	Assert::same('SELECT ?, 2', QueryUtils::expandSql('SELECT ?, ?', [1 => 2]));
	Assert::same('SELECT 1', QueryUtils::expandSql('SELECT ?', [1, 2]));
});

// Test expandSql with parameters bound in different order
Toolkit::test(function (): void {
	Assert::same("SELECT * FROM users WHERE id = 1 AND name = 'John'", QueryUtils::expandSql('SELECT * FROM users WHERE id = ? AND name = ?', [1 => "'John'", 0 => 1]));
});

// Test expandSql with null and booleans
Toolkit::test(function (): void {
	Assert::same('SELECT (), (1), ()', QueryUtils::expandSql('SELECT (?), (?), (?)', [null, true, false]));
});

// Test expand and expandSql with named, array and empty array parameters
Toolkit::test(function (): void {
	[$sql, $params] = QueryUtils::expand(
		"SELECT ':ids' FROM users WHERE id IN (:ids) AND role IN (:roles) AND (status = :status OR previous = :status)",
		['status' => 'active', 'ids' => [1, 2], 'roles' => []],
		['ids' => ArrayParameterType::INTEGER, 'roles' => ArrayParameterType::STRING]
	);

	Assert::same([1, 2, 'active', 'active'], $params);
	Assert::same("SELECT ':ids' FROM users WHERE id IN (1, 2) AND role IN (NULL) AND (status = active OR previous = active)", QueryUtils::expandSql($sql, $params));
});

// Test expand and expandSql with parser supporting backslash escapes (MySQL)
Toolkit::test(function (): void {
	$parser = new Parser(true);
	$sql = "SELECT 'it\\'s ?' WHERE id = ?";

	Assert::same("SELECT 'it\\'s ?' WHERE id = 1", QueryUtils::expandSql($sql, [1], $parser));

	[$resultSql, $resultParams] = QueryUtils::expand("SELECT 'it\\'s :id' WHERE id = :id", ['id' => 1], [], $parser);
	Assert::same("SELECT 'it\\'s :id' WHERE id = ?", $resultSql);
	Assert::same([1], $resultParams);
});

// Test expand with named parameters bound with the leading colon
Toolkit::test(function (): void {
	Assert::same(
		['SELECT * FROM users WHERE id = ? AND name = ?', [1, 'John'], [ParameterType::INTEGER, ParameterType::STRING]],
		QueryUtils::expand(
			'SELECT * FROM users WHERE id = :id AND name = :name',
			[':name' => 'John', ':id' => 1],
			[':name' => ParameterType::STRING, ':id' => ParameterType::INTEGER]
		)
	);
});

// Test expand with array parameter and missing positional parameter
Toolkit::test(function (): void {
	$sql = 'SELECT * FROM users WHERE id IN (?) AND name = ?';

	Assert::same([$sql, [[1, 2]], [ArrayParameterType::INTEGER]], QueryUtils::expand($sql, [[1, 2]], [ArrayParameterType::INTEGER]));
});

// Test expand and expandSql with literal too long for the parser
Toolkit::test(function (): void {
	ini_set('pcre.backtrack_limit', '100');
	$parser = new Parser(true);
	$literal = str_repeat("it\\'s ", 100000);

	$sql = sprintf("INSERT INTO articles (id, content) VALUES (?, '%s')", $literal);
	Assert::same($sql, QueryUtils::expandSql($sql, [1], $parser));

	$sql = sprintf("INSERT INTO articles (id, content) VALUES (:id, '%s')", $literal);
	Assert::same([$sql, ['id' => 1], ['id' => ParameterType::INTEGER]], QueryUtils::expand($sql, ['id' => 1], ['id' => ParameterType::INTEGER], $parser));
});
