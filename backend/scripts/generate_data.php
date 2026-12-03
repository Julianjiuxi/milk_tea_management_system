<?php
declare(strict_types=1);
require_once __DIR__ . '/cli.php';
require_once __DIR__ . '/../lib/initialization.php';

try {
    $options = []; $modules = ['menu']; $list = false;
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--help' || $arg === '-h') {
            echo "Usage: php backend/scripts/generate_data.php [--module=menu|customers|menu,customers] [--dry-run]\n";
            echo "       Menu: --menu-file=PATH\n";
            echo "       Customers: --user-file=PATH --customer-count=10000 --customer-seed=42 --phone-start=0 --batch-size=1000\n";
            echo "       php backend/scripts/generate_data.php --list-modules\n\n";
            echo "Default: APPLY the menu baseline to every current store in the configured database.\n";
            echo "Restore template prices/recipes, enable its products, set stock/capacity/thresholds,\n";
            echo "receive ALL in-transit transfers and cancel unshipped request remainders.\n";
            echo "--dry-run validates and reports the plan using SELECTs only; it writes no rows.\n";
            echo "Repeated runs without intervening business changes add no movements or master records.\n";
            echo "After sales/edits, rerunning intentionally restores the baseline using ADJUSTMENT movements.\n";
            echo "Use --module=customers to generate ONLY customers, without resetting menu or stock.\n";
            echo "customer-count is the number of target phones (not an increment); reruns append missing phones only.\n";
            echo "Names may repeat; phone numbers are unique. Existing accounts and passwords are preserved.\n";
            echo "New generated customers log in with password 00000000; the database stores its password hash.\n";
            exit(0);
        } elseif ($arg === '--dry-run') $options['dry_run'] = true;
        elseif ($arg === '--list-modules') $list = true;
        elseif (str_starts_with($arg, '--module=')) $modules = explode(',', substr($arg, 9));
        elseif (str_starts_with($arg, '--menu-file=')) $options['menu_file'] = substr($arg, 12);
        elseif (str_starts_with($arg, '--user-file=')) $options['user_file'] = substr($arg, 12);
        elseif (str_starts_with($arg, '--customer-count=')) $options['customer_count'] = substr($arg, 17);
        elseif (str_starts_with($arg, '--customer-seed=')) $options['customer_seed'] = substr($arg, 16);
        elseif (str_starts_with($arg, '--phone-start=')) $options['phone_start'] = substr($arg, 14);
        elseif (str_starts_with($arg, '--batch-size=')) $options['batch_size'] = substr($arg, 13);
        else throw new RuntimeException("Unknown argument: $arg (use --help)");
    }
    if ($list) {
        foreach (data_initialization_modules() as $name=>$module) echo $name . ': ' . $module['description'] . "\n";
        exit(0);
    }
    if (!in_array('customers',$modules,true) && array_intersect(array_keys($options),['user_file','customer_count','customer_seed','phone_start','batch_size'])) {
        throw new RuntimeException('Customer options require --module=customers (or --module=menu,customers).');
    }
    $report = run_data_initialization($modules, $options);
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Initialization failed: ' . $e->getMessage() . "\n");
    exit(1);
}
