<?php
declare(strict_types=1);

$envGet = static function (string $key, string $default): string {
    $v = getenv($key);
    if ($v !== false && $v !== '') {
        return (string)$v;
    }
    if (isset($_SERVER[$key]) && (string)$_SERVER[$key] !== '') {
        return (string)$_SERVER[$key];
    }
    return $default;
};

$dbHost = $envGet('GW_DB_HOST', '127.0.0.1');
$dbPort = $envGet('GW_DB_PORT', '8889');
$dbName = $envGet('GW_DB_NAME', 'graywalls_db');
$dbUser = $envGet('GW_DB_USER', 'root');
$dbPass = getenv('GW_DB_PASS') !== false ? (string)getenv('GW_DB_PASS') : (isset($_SERVER['GW_DB_PASS']) ? (string)$_SERVER['GW_DB_PASS'] : 'root');
$dbCharset = 'utf8mb4';

$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset={$dbCharset}";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
} catch (PDOException $e) {
    http_response_code(500);
    exit('Database connection failed.');
}