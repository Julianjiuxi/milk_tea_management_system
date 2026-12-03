<?php
declare(strict_types=1);
// XAMPP defaults; override via environment or ignored database.local.php.
function database_config(): array {
    $path = __DIR__ . '/database.local.php';
    $config = is_file($path) ? require $path : [];
    foreach (['host'=>'127.0.0.1','port'=>'3306','name'=>'milk_tea_ms','user'=>'root','pass'=>''] as $key=>$default) {
        $env = getenv('DB_' . strtoupper($key));
        $config[$key] = $env !== false ? $env : ($config[$key] ?? $default);
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $config['name'])) throw new RuntimeException('Invalid database name.');
    return $config;
}
function connect_database(bool $selectDatabase = true): PDO {
    $c = database_config();
    $dsn = "mysql:host={$c['host']};port={$c['port']};charset=utf8mb4";
    if ($selectDatabase) $dsn .= ";dbname={$c['name']}";
    $pdo = new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    $pdo->exec("SET time_zone = '+08:00'");
    return $pdo;
}
function db(): PDO {
    static $pdo;
    return $pdo ??= connect_database();
}
