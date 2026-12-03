<?php
declare(strict_types=1);
require_once __DIR__ . '/cli.php';
require_once __DIR__ . '/../lib/database_files.php';
try {
    $path = null;
    foreach (array_slice($argv,1) as $arg) {
        if ($arg==='--help') { echo "Usage: php backend/scripts/export_database.php --output=PATH.sql\nUses the configured DB_* database; refuses to overwrite files.\n"; exit; }
        if (!str_starts_with($arg,'--output=') || $path!==null) throw new RuntimeException('Specify exactly one --output=PATH.sql.');
        $path = substr($arg,9);
    }
    if (!$path || !str_ends_with(strtolower($path),'.sql')) throw new RuntimeException('Specify --output=PATH.sql.');
    echo json_encode(['database'=>database_config()['name'],'export'=>export_database_file($path)],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),"\n";
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage()."\n"); exit(1); }
