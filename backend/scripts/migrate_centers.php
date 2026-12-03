<?php
declare(strict_types=1);
require_once __DIR__ . '/cli.php';
require_once __DIR__ . '/../lib/schema_migrations.php';
try {
    $args = array_slice($argv, 1);
    if (array_diff($args, ['--apply'])) throw new RuntimeException('Usage: php backend/scripts/migrate_centers.php [--apply]');
    echo json_encode(migrate_center_inventory(in_array('--apply', $args, true)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
