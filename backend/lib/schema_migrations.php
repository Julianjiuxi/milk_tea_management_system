<?php
declare(strict_types=1);
require_once __DIR__ . '/business.php';

/** Non-destructive upgrade: nullable capacity and empty ingredient rows for centers. */
function migrate_center_inventory(bool $apply = false): array {
    $database = database_config()['name'];
    $column = row("SHOW COLUMNS FROM inventory LIKE 'capacity'");
    if (!$column) throw new RuntimeException('Install or migrate the ER schema first.');
    $constraint = row("SELECT cc.CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS cc
        JOIN information_schema.TABLE_CONSTRAINTS tc ON tc.CONSTRAINT_SCHEMA=cc.CONSTRAINT_SCHEMA AND tc.CONSTRAINT_NAME=cc.CONSTRAINT_NAME
        WHERE tc.TABLE_SCHEMA=? AND tc.TABLE_NAME='inventory' AND tc.CONSTRAINT_NAME='ck_inventory_levels'", [$database]);
    $clause = strtolower(preg_replace('/[\s`]+/', '', $constraint['CHECK_CLAUSE'] ?? ''));
    $alter = $column['Null'] !== 'YES' || substr_count($clause, 'capacityisnull') < 2;
    $missing = (int)row("SELECT COUNT(*) AS n FROM location l CROSS JOIN ingredient i
        LEFT JOIN inventory v ON v.location_id=l.location_id AND v.ingredient_id=i.ingredient_id
        WHERE l.location_type='CENTER' AND v.inventory_id IS NULL")['n'];
    $finite = (int)row("SELECT COUNT(*) AS n FROM inventory v JOIN location l ON l.location_id=v.location_id WHERE l.location_type='CENTER' AND v.capacity IS NOT NULL")['n'];
    $report = ['database'=>$database,'apply'=>$apply,'alter_capacity_column'=>$alter,
        'center_capacities_to_clear'=>$finite,'missing_center_ingredient_rows'=>$missing];
    if (!$apply || (!$alter && !$missing && !$finite)) return $report;
    $directory = __DIR__ . '/../../tmp';
    if (!is_dir($directory) && !mkdir($directory, 0700, true)) throw new RuntimeException('Cannot create migration backup directory.');
    $backup = $directory . '/center-inventory-before-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.json';
    $snapshot = ['database'=>$database,'inventory_schema'=>row('SHOW CREATE TABLE inventory'),
        'center_inventory'=>rows("SELECT v.* FROM inventory v JOIN location l ON l.location_id=v.location_id WHERE l.location_type='CENTER' ORDER BY v.inventory_id")];
    if (file_put_contents($backup, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX) === false) throw new RuntimeException('Cannot save pre-upgrade inventory backup.');
    if ($alter) {
        $maria = stripos(row('SELECT VERSION() AS v')['v'], 'MariaDB') !== false;
        $drop = $constraint ? ($maria ? 'DROP CONSTRAINT' : 'DROP CHECK') . ' ck_inventory_levels, ' : '';
        // DDL commits independently; keep the entire constraint/column change in one ALTER.
        execute_sql('ALTER TABLE inventory ' . $drop . 'MODIFY COLUMN capacity DECIMAL(12,3) NULL,
            ADD CONSTRAINT ck_inventory_levels CHECK (
                on_hand >= 0 AND (capacity IS NULL OR on_hand <= capacity) AND
                0 <= reorder_point AND reorder_point <= reserve_level AND
                (capacity IS NULL OR reserve_level <= capacity))');
    }
    $report['created_rows'] = business_transaction(function() {
        execute_sql("UPDATE inventory v JOIN location l ON l.location_id=v.location_id SET v.capacity=NULL WHERE l.location_type='CENTER' AND v.capacity IS NOT NULL");
        return ensure_center_inventory_rows();
    });
    $report['backup'] = realpath($backup);
    return $report;
}
