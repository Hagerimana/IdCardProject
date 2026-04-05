<?php

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $isHttps,
]);

session_start();

$GLOBALS['app_config'] = require __DIR__ . '/../config/app.php';
$dbConfig = require __DIR__ . '/../config/database.php';

require_once __DIR__ . '/helpers.php';

ensure_directories();

$locations = load_locations();
$districtDataset = build_district_dataset($locations);
$locationIndex = build_location_index($locations);
$pdoError = null;
$pdo = null;

/**
 * Connect to MySQL with or without selecting a database.
 */
function connect_mysql(array $dbConfig, ?string $database = null): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%d;%scharset=%s',
        $dbConfig['host'],
        $dbConfig['port'],
        $database ? 'dbname=' . $database . ';' : '',
        $dbConfig['charset']
    );

    return new PDO(
        $dsn,
        $dbConfig['username'],
        $dbConfig['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
}

/**
 * Execute schema SQL statements to bootstrap the database automatically.
 */
function run_schema_file(PDO $pdo, string $schemaPath): void
{
    if (!is_file($schemaPath)) {
        throw new RuntimeException('Schema file was not found at ' . $schemaPath);
    }

    $sql = file_get_contents($schemaPath);
    if ($sql === false) {
        throw new RuntimeException('Unable to read schema file.');
    }

    $normalized = str_replace(["\r\n", "\r"], "\n", $sql);
    $statements = preg_split('/;\s*(?:\n|$)/', $normalized) ?: [];

    foreach ($statements as $statement) {
        $statement = trim($statement);
        if ($statement === '' || str_starts_with($statement, '--')) {
            continue;
        }

        $pdo->exec($statement);
    }
}

try {
    $pdo = connect_mysql($dbConfig, $dbConfig['database']);
} catch (Throwable $exception) {
    try {
        $serverPdo = connect_mysql($dbConfig, null);
        run_schema_file($serverPdo, project_root() . '/database/schema.sql');
        $pdo = connect_mysql($dbConfig, $dbConfig['database']);
    } catch (Throwable $bootstrapException) {
        $pdoError = $bootstrapException->getMessage();
    }
}



