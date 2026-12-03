<?php
declare(strict_types=1);
require_once __DIR__ . '/cli.php';
require_once __DIR__ . '/../lib/initialization.php';

try {
    $options = []; $modules = ['menu']; $list = false;
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--help' || $arg === '-h') {
            echo "Usage: php backend/scripts/generate_data.php [--module=menu] [--dry-run] [--menu-file=PATH]\n";
            echo "       php backend/scripts/generate_data.php --list-modules\n\n";
            echo "Default: APPLY the menu baseline to every current store in the configured database.\n";
            echo "Restore template prices/recipes, enable its products, set stock/capacity/thresholds,\n";
            echo "receive ALL in-transit transfers and cancel unshipped request remainders.\n";
            echo "--dry-run validates and reports the plan using SELECTs only; it writes no rows.\n";
            echo "Repeated runs without intervening business changes add no movements or master records.\n";
            echo "After sales/edits, rerunning intentionally restores the baseline using ADJUSTMENT movements.\n";
            exit(0);
        } elseif ($arg === '--dry-run') $options['dry_run'] = true;
        elseif ($arg === '--list-modules') $list = true;
        elseif (str_starts_with($arg, '--module=')) $modules = explode(',', substr($arg, 9));
        elseif (str_starts_with($arg, '--menu-file=')) $options['menu_file'] = substr($arg, 12);
        else throw new RuntimeException("Unknown argument: $arg (use --help)");
    }
    if ($list) {
        foreach (data_initialization_modules() as $name=>$module) echo $name . ': ' . $module['description'] . "\n";
        exit(0);
    }
    $report = run_data_initialization($modules, $options);
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Initialization failed: ' . $e->getMessage() . "\n");
    exit(1);
}
