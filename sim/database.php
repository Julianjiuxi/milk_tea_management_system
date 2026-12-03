<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/scripts/cli.php';
require_once __DIR__ . '/../backend/lib/database_files.php';

function sim_tables(): array {
    return ['customer','location','store','category','drink','employee','employee_category','ingredient','recipe','store_menu',
        'inventory','sales_order','order_item','replenishment_request','transfer','transfer_item','inventory_movement'];
}
function sim_create_database(string $name): void {
    if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$name) || !str_contains($name,'_sim')) throw new RuntimeException('Use a new database name containing _sim.');
    $server = connect_database(false);
    $query=$server->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?'); $query->execute([$name]);
    if ($query->fetch()) throw new RuntimeException("Target $name already exists. Use a new target and replay its baseline; existing databases are never cleared.");
    $server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
}
function sim_copy_baseline(string $source,string $time): array {
    $target=database_config()['name'];
    if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$source) || $source===$target) throw new RuntimeException('Choose a different source database.');
    install_schema(db());
    $reader=connect_database(false);
    $reader->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $reader->beginTransaction(); db()->beginTransaction(); $counts=[];
    try {
        foreach (array_slice(sim_tables(),0,11) as $table) {
            $columns=array_column(rows("SHOW COLUMNS FROM `$table`"),'Field');
            $fields=implode(',',array_map(static fn($c)=>"`$c`",$columns));
            $reader->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
            $statement=$reader->query("SELECT $fields FROM `$source`.`$table` ORDER BY 1,2");
            $batch=[]; $counts[$table]=0;
            $flush=static function() use (&$batch,$table,$fields,$columns): void {
                if (!$batch) return;
                $tuple='('.implode(',',array_fill(0,count($columns),'?')).')';
                execute_sql("INSERT INTO `$table`($fields) VALUES ".implode(',',array_fill(0,count($batch),$tuple)),array_merge(...$batch));
                $batch=[];
            };
            while ($record=$statement->fetch()) { $batch[]=array_values($record); $counts[$table]++; if (count($batch)===500) $flush(); }
            $statement->closeCursor(); $flush(); $reader->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,true);
        }
        // Current physical stock is the scenario's starting snapshot. December business
        // history is not copied into the scenario that starts in January.
        foreach (rows('SELECT inventory_id,on_hand FROM inventory ORDER BY inventory_id') as $inv) movement((int)$inv['inventory_id'],fixed_units($inv['on_hand']),'OPENING',$time);
        foreach (rows('SELECT v.inventory_id FROM inventory v JOIN store s ON s.location_id=v.location_id ORDER BY v.inventory_id') as $inv) ensure_request((int)$inv['inventory_id'],$time);
        db()->commit(); $reader->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack(); if ($reader->inTransaction()) $reader->rollBack(); throw $e;
    }
    return $counts;
}

/** Row-content signatures include IDs and generated columns, but no wall-clock metadata. */
function sim_fingerprints(): array {
    $result=[];
    foreach (sim_tables() as $table) {
        $pk=array_column(rows("SHOW KEYS FROM `$table` WHERE Key_name='PRIMARY'"),'Column_name');
        $order=implode(',',array_map(static fn($c)=>"`$c`",$pk));
        $hash=hash_init('sha256'); $count=0;
        db()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
        try {
            $statement=db()->query("SELECT * FROM `$table` ORDER BY $order");
            while ($r=$statement->fetch()) { hash_update($hash,json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n"); $count++; }
            $statement->closeCursor();
        } finally { db()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,true); }
        $result[$table]=['rows'=>$count,'sha256'=>hash_final($hash)];
    }
    return $result;
}

function sim_validate(array $config,bool $completed=true): array {
    $counts=[]; foreach (sim_tables() as $table) $counts[$table]=(int)row("SELECT COUNT(*) AS n FROM `$table`")['n'];
    $checks=[];
    $checks['table_count']=count(rows('SHOW TABLES'))===17;
    $checks['ledger_balances']=(int)row('SELECT COUNT(*) AS n FROM inventory v LEFT JOIN (SELECT inventory_id,SUM(quantity_delta) AS balance FROM inventory_movement GROUP BY inventory_id) m ON m.inventory_id=v.inventory_id WHERE v.on_hand<>COALESCE(m.balance,0)')['n']===0;
    $checks['inventory_bounds']=(int)row('SELECT COUNT(*) AS n FROM inventory WHERE on_hand<0 OR reorder_point<0 OR reorder_point>reserve_level OR (capacity IS NOT NULL AND (on_hand>capacity OR reserve_level>capacity))')['n']===0;
    $checks['source_and_receipt_movements']=(int)row("SELECT COUNT(*) AS n FROM transfer_item ti JOIN transfer t ON t.transfer_id=ti.transfer_id
        JOIN replenishment_request r ON r.request_id=ti.request_id JOIN inventory v ON v.inventory_id=r.inventory_id
        LEFT JOIN inventory src ON src.location_id=t.source_location_id AND src.ingredient_id=v.ingredient_id
        LEFT JOIN inventory_movement d ON d.transfer_item_id=ti.transfer_item_id AND d.movement_type='DISPATCH'
        LEFT JOIN inventory_movement a ON a.transfer_item_id=ti.transfer_item_id AND a.movement_type='RECEIPT'
        WHERE src.inventory_id IS NULL OR d.movement_id IS NULL OR d.inventory_id<>src.inventory_id OR d.quantity_delta<>-ti.quantity OR d.occurred_at<>t.dispatched_at
        OR t.destination_location_id<>v.location_id OR t.dispatched_at<r.created_at
        OR (t.status='RECEIVED' AND (a.movement_id IS NULL OR a.inventory_id<>v.inventory_id OR a.quantity_delta<>ti.quantity OR a.occurred_at<>t.received_at OR t.received_at<t.dispatched_at))
        OR (t.status='IN_TRANSIT' AND a.movement_id IS NOT NULL)")['n']===0;
    $checks['order_consumption']=(int)row("SELECT COUNT(*) AS n FROM order_item oi JOIN sales_order o ON o.order_id=oi.order_id JOIN store s ON s.store_id=o.store_id
        JOIN recipe r ON r.drink_id=oi.drink_id LEFT JOIN inventory v ON v.location_id=s.location_id AND v.ingredient_id=r.ingredient_id
        LEFT JOIN inventory_movement m ON m.order_item_id=oi.order_item_id AND m.inventory_id=v.inventory_id AND m.movement_type='CONSUMPTION'
        WHERE m.movement_id IS NULL OR m.quantity_delta<>-r.amount*oi.quantity OR m.occurred_at<>o.ordered_at")['n']===0;
    $checks['no_extra_consumption']=(int)row("SELECT COUNT(*) AS n FROM inventory_movement WHERE movement_type='CONSUMPTION'")['n']===(int)row('SELECT COUNT(*) AS n FROM order_item oi JOIN recipe r ON r.drink_id=oi.drink_id')['n'];
    $checks['orders_have_items']=(int)row('SELECT COUNT(*) AS n FROM sales_order o WHERE NOT EXISTS(SELECT 1 FROM order_item oi WHERE oi.order_id=o.order_id)')['n']===0;
    $checks['opening_time']=(int)row('SELECT COUNT(*) AS n FROM inventory_movement WHERE occurred_at<?',[$config['start_time']])['n']===0;
    $checks['business_hours']=(int)row('SELECT COUNT(*) AS n FROM sales_order WHERE TIME(ordered_at)<? OR TIME(ordered_at)>=?',[$config['open'].':00',$config['close'].':00'])['n']===0;
    $checks['requests_not_overallocated']=(int)row("SELECT COUNT(*) AS n FROM replenishment_request r LEFT JOIN
        (SELECT ti.request_id,SUM(ti.quantity) AS quantity FROM transfer_item ti JOIN transfer t ON t.transfer_id=ti.transfer_id GROUP BY ti.request_id) x ON x.request_id=r.request_id
        WHERE COALESCE(x.quantity,0)>r.requested_quantity OR (r.status='FULFILLED' AND COALESCE(x.quantity,0)<>r.requested_quantity)")['n']===0;
    $orphans=0;
    foreach (rows('SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=? AND REFERENCED_TABLE_NAME IS NOT NULL',[database_config()['name']]) as $fk) {
        $orphans+=(int)row("SELECT COUNT(*) AS n FROM `{$fk['TABLE_NAME']}` c LEFT JOIN `{$fk['REFERENCED_TABLE_NAME']}` p ON c.`{$fk['COLUMN_NAME']}`=p.`{$fk['REFERENCED_COLUMN_NAME']}` WHERE c.`{$fk['COLUMN_NAME']}` IS NOT NULL AND p.`{$fk['REFERENCED_COLUMN_NAME']}` IS NULL")['n'];
    }
    $checks['foreign_keys']=$orphans===0;
    if ($completed) {
        $checks['successful_order_target']=$counts['sales_order']===$config['orders'];
        $checks['no_in_transit']=(int)row("SELECT COUNT(*) AS n FROM transfer WHERE status='IN_TRANSIT'")['n']===0;
        $checks['no_active_requests']=(int)row("SELECT COUNT(*) AS n FROM replenishment_request WHERE status IN ('OPEN','PARTIAL')")['n']===0;
        $checks['eta_receipts']=(int)row('SELECT COUNT(*) AS n FROM transfer WHERE expected_arrival_at IS NULL OR received_at<>expected_arrival_at')['n']===0;
        $checks['transport_distance']=(int)row('SELECT COUNT(*) AS n FROM transfer t JOIN location s ON s.location_id=t.source_location_id JOIN location d ON d.location_id=t.destination_location_id WHERE ABS(TIMESTAMPDIFF(MICROSECOND,t.dispatched_at,t.received_at)/1000-ROUND((ABS(s.grid_x-d.grid_x)+ABS(s.grid_y-d.grid_y))*60000/?))>1',[$config['speed_grid_per_minute']])['n']===0;
    }
    $large=array_keys(array_filter($counts,static fn($n)=>$n>50000));
    return ['checks'=>$checks,'passed'=>!in_array(false,$checks,true),'counts'=>$counts,'total_rows'=>array_sum($counts),
        'average_rows'=>array_sum($counts)/17,'tables_over_50000'=>$large,'course_scale_passed'=>array_sum($counts)>=170000 && count($large)>=2];
}
