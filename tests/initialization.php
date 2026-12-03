<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/scripts/cli.php';
require_once __DIR__ . '/../backend/lib/initialization.php';
$config = database_config();
if (!str_ends_with($config['name'], '_test')) throw new RuntimeException('Use a dedicated DB_NAME ending in _test.');
$server = connect_database(false);
$server->exec("DROP DATABASE IF EXISTS `{$config['name']}`");
$server->exec("CREATE DATABASE `{$config['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
install_schema(db());
function check_init(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $message);
    echo 'PASS: ' . $message . "\n";
}
function fingerprint(): string {
    $data = [];
    foreach (rows('SHOW TABLES') as $table) {
        $name = array_values($table)[0];
        $data[$name] = rows("SELECT * FROM `$name` ORDER BY 1,2");
    }
    $data['sequences'] = rows('SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME', [database_config()['name']]);
    return hash('sha256', json_encode($data));
}
function rejects_init(callable $fn, string $message): void {
    $failed = false;
    try { $fn(); } catch (RuntimeException $e) { $failed = true; }
    // InnoDB may consume AUTO_INCREMENT values on a rolled-back insertion.
    check_init($failed, $message);
}
function inv_named(int $location, string $name): array {
    return row('SELECT v.* FROM inventory v JOIN ingredient i ON i.ingredient_id=v.ingredient_id WHERE location_id=? AND i.name=?', [$location,$name]);
}
function baseline_ok(): bool {
    $prepared = prepare_menu_initialization([]);
    foreach (rows('SELECT location_id FROM store') as $store) foreach ($prepared['targets'] as $target) {
        $inv = inv_named((int)$store['location_id'], $target['name']);
        if (!$inv) return false;
        foreach (['on_hand','capacity','reorder_point','reserve_level'] as $key) if ($inv[$key] !== $target[$key]) return false;
    }
    return initialization_ledger_differences() === [];
}
function create_test_store(string $name, int $x): array {
    $location = save_maintenance(['kind'=>'location','name'=>$name,'address'=>'Test only','location_type'=>'STORE','grid_x'=>$x,'grid_y'=>0],0)['id'];
    return ['location'=>$location,'store'=>(int)row('SELECT store_id FROM store WHERE location_id=?',[$location])['store_id']];
}
function change_stock(array $inv, array $changes): void {
    save_maintenance(array_replace(['kind'=>'inventory','location_id'=>$inv['location_id'],'ingredient_id'=>$inv['ingredient_id'],
        'capacity'=>$inv['capacity'],'reserve_level'=>$inv['reserve_level'],'reorder_point'=>$inv['reorder_point']], $changes), 0);
}
function start_init_worker(array $args = []): array {
    $pipes = [];
    $process = proc_open([PHP_BINARY,__DIR__.'/../backend/scripts/generate_data.php',...$args], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start initializer process.');
    fclose($pipes[0]); return [$process,$pipes];
}
function finish_init_worker(array $worker): array {
    [$process,$pipes] = $worker;
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException($error);
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

$catalog = read_menu_template(__DIR__.'/../docs/menu-template.md');
check_init($catalog['counts'] === ['categories'=>7,'ingredients'=>25,'drinks'=>40,'recipes'=>150], 'Markdown parser reads all seven categories, 40 products, 25 ingredients and 150 recipe rows');
$tmpDir = __DIR__.'/../tmp';
if (!is_dir($tmpDir)) mkdir($tmpDir, 0700, true);
$badMenu = tempnam($tmpDir, 'menu-check-');
try {
    $source = file_get_contents(__DIR__.'/../docs/menu-template.md');
    $bad = str_replace('I01 红茶液 320 ml', 'I01 红茶液 320 g', $source);
    check_init($bad !== $source, 'malformed fixture targets an existing Markdown recipe');
    file_put_contents($badMenu, $bad);
    rejects_init(fn()=>read_menu_template($badMenu), 'Markdown recipe unit mismatch is rejected');
    file_put_contents($badMenu, str_replace('I01 红茶液 320 ml', 'I01 红茶液 0 ml', $source));
    rejects_init(fn()=>read_menu_template($badMenu), 'Markdown zero recipe amount is rejected');
} finally { unlink($badMenu); }
$one = create_test_store('Seed test shop one', 0); $two = create_test_store('Seed test shop two', 1);
$center = save_maintenance(['kind'=>'location','name'=>'Seed test center','address'=>'Test only','location_type'=>'CENTER','grid_x'=>2,'grid_y'=>0],0)['id'];
$before = fingerprint();
$preview = finish_init_worker(start_init_worker(['--dry-run','--menu-file=docs/menu-template.md']));
check_init($before === fingerprint() && $preview['dry_run'], 'CLI preview changes neither rows nor AUTO_INCREMENT counters');
$first = run_data_initialization();
check_init(count(rows('SHOW TABLES')) === 17, 'initializer adds no ER tables');
check_init((int)row('SELECT COUNT(*) n FROM store_menu')['n'] === 80 && (int)row('SELECT COUNT(*) n FROM recipe')['n'] === 150, 'all current stores receive the full shared catalog');
check_init((int)row('SELECT COUNT(*) n FROM inventory v JOIN store s ON s.location_id=v.location_id')['n'] === 50 && baseline_ok(), 'store stock uses 40%, safety 25%, reserve 80%, and correct per-ingredient capacities');
check_init((int)row('SELECT COUNT(*) n FROM inventory WHERE location_id=? AND on_hand=0 AND capacity IS NULL',[$center])['n']===25, 'menu import fills all center ingredients with zero stock and unlimited capacity');
check_init((int)row('SELECT COUNT(*) n FROM employee')['n'] === 0 && count($first['modules']['menu']['staff_gaps']) === 2, 'missing employee category assignments are reported without inventing accounts');
$before = fingerprint(); run_data_initialization();
check_init($before === fingerprint(), 'immediate rerun is a complete database no-op, including movements and IDs');

$admin = save_maintenance(['kind'=>'employee','store_id'=>$one['store'],'name'=>'Test maker','login_name'=>'seed-test-maker','password'=>'test-password','role'=>'admin','category_ids'=>array_column(rows('SELECT category_id FROM category'),'category_id')],0)['id'];
$customer = insert_id('INSERT INTO customer(name,phone,password_hash) VALUES(?,?,?)', ['Test customer','18800000111',password_hash('test-password',PASSWORD_DEFAULT)]);
$drinkIds = [];
foreach ($catalog['drinks'] as $code=>$drink) $drinkIds[$code] = (int)row('SELECT drink_id FROM drink WHERE name=?',[$drink['name']])['drink_id'];
$order = place_order($customer,['store_id'=>$one['store'],'items'=>[
    ['drink_id'=>$drinkIds['K02'],'quantity'=>2],['drink_id'=>$drinkIds['D02'],'quantity'=>1],
    ['drink_id'=>$drinkIds['S03'],'quantity'=>1],['drink_id'=>$drinkIds['J05'],'quantity'=>1]]]);
check_init(row('SELECT SUM(quantity*unit_price) total FROM order_item WHERE order_id=?',[$order['order_id']])['total'] === '74.00', 'imported menu supports the documented cross-category checkout');
$history = rows("SELECT * FROM inventory_movement WHERE movement_type='CONSUMPTION' ORDER BY movement_id");
execute_sql('UPDATE store_menu SET current_price=99,is_available=0 WHERE drink_id=?',[$drinkIds['K02']]);
execute_sql("UPDATE drink SET description='Edited' WHERE drink_id=?",[$drinkIds['K02']]);
$jelly = (int)row("SELECT ingredient_id FROM ingredient WHERE name='Grass Jelly'")['ingredient_id'];
execute_sql('INSERT INTO recipe(drink_id,ingredient_id,amount) VALUES(?,?,1)',[$drinkIds['K02'],$jelly]);
run_data_initialization();
check_init(baseline_ok(), 'rerun after sales restores stock with adjustment movements');
check_init($history === rows("SELECT * FROM inventory_movement WHERE movement_type='CONSUMPTION' ORDER BY movement_id") && row('SELECT SUM(quantity*unit_price) total FROM order_item WHERE order_id=?',[$order['order_id']])['total'] === '74.00', 'historical order prices and consumption movements remain unchanged');
check_init(row('SELECT current_price,is_available FROM store_menu WHERE store_id=? AND drink_id=?',[$one['store'],$drinkIds['K02']]) === ['current_price'=>'16.00','is_available'=>1] && (int)row('SELECT COUNT(*) n FROM recipe WHERE drink_id=?',[$drinkIds['K02']])['n'] === 3, 'template restores edited menu price, availability and exact recipe');
$black = inv_named($one['location'],'Black Tea Base');
execute_sql('UPDATE inventory SET on_hand=on_hand+1 WHERE inventory_id=?',[$black['inventory_id']]);
$repair = run_data_initialization();
check_init(count($repair['modules']['menu']['ledger_repairs']) === 1 && baseline_ok(), 'physical-vs-ledger discrepancy is repaired by explicit adjustments');

$three = create_test_store('Seed test shop three', 3);
$workerA = start_init_worker(); $workerB = start_init_worker();
$resultA = finish_init_worker($workerA); $resultB = finish_init_worker($workerB);
check_init((int)row('SELECT COUNT(*) n FROM drink')['n'] === 40 && (int)row('SELECT COUNT(*) n FROM store_menu')['n'] === 120 && (int)row('SELECT COUNT(*) n FROM inventory v JOIN store s ON s.location_id=v.location_id')['n'] === 75 && baseline_ok(), 'two concurrent initializers populate a new store exactly once');
check_init($resultA['modules']['menu']['inventory_changes']['created'] + $resultB['modules']['menu']['inventory_changes']['created'] === 25, 'concurrent workers observe the committed inventory created by the other worker');

// Receive a large batch under its OLD capacity, then lower capacity to the template.
$black = inv_named($one['location'],'Black Tea Base');
change_stock($black,['capacity'=>'50000','reserve_level'=>'40000','reorder_point'=>'20000','adjustment'=>'-3000']);
$blackRequest = row("SELECT * FROM replenishment_request WHERE inventory_id=? AND status='OPEN'",[$black['inventory_id']]);
$green = inv_named($two['location'],'Jasmine Green Tea Base');
change_stock($green,['adjustment'=>'-11000']);
$greenRequest = row("SELECT * FROM replenishment_request WHERE inventory_id=? AND status='OPEN'",[$green['inventory_id']]);
foreach ([$black,$green] as $dest) save_maintenance(['kind'=>'inventory','location_id'=>$center,'ingredient_id'=>$dest['ingredient_id'],'adjustment'=>'90000','reorder_point'=>'0','reserve_level'=>'10000'],0);
$partial = dispatch_transfer(['source_location_id'=>$center,'destination_location_id'=>$one['location'],'expected_arrival_at'=>'2099-01-01 08:00:00','items'=>[['request_id'=>$blackRequest['request_id'],'quantity'=>'30000']]])['transfer_id'];
$full = dispatch_transfer(['source_location_id'=>$center,'destination_location_id'=>$two['location'],'items'=>[['request_id'=>$greenRequest['request_id'],'quantity'=>'23000']]])['transfer_id'];
$pearls = inv_named($one['location'],'Cooked Tapioca Pearls'); change_stock($pearls,['adjustment'=>'-2000']);
$unshipped = row("SELECT * FROM replenishment_request WHERE inventory_id=? AND status='OPEN'",[$pearls['inventory_id']]);
// A receipt into a CENTER must also be completed, without resetting center stock.
$lemon = inv_named($one['location'],'Lemon Juice');
save_maintenance(['kind'=>'inventory','location_id'=>$center,'ingredient_id'=>$lemon['ingredient_id'],'on_hand'=>'0','capacity'=>'50000','reorder_point'=>'10000','reserve_level'=>'30000'],0);
$centerInv = inv_named($center,'Lemon Juice');
$centerRequest = row("SELECT * FROM replenishment_request WHERE inventory_id=? AND status='OPEN'",[$centerInv['inventory_id']]);
change_stock($lemon,['adjustment'=>'3000']);
$toCenter = dispatch_transfer(['source_location_id'=>$one['location'],'destination_location_id'=>$center,'items'=>[['request_id'=>$centerRequest['request_id'],'quantity'=>'500']]])['transfer_id'];
$dispatchFacts = rows("SELECT * FROM inventory_movement WHERE movement_type='DISPATCH' ORDER BY movement_id");
$dispatchTimes = array_column(rows('SELECT transfer_id,dispatched_at FROM transfer ORDER BY transfer_id'),'dispatched_at','transfer_id');
$centerBefore = inv_named($center,'Black Tea Base')['on_hand'];
$dispatch = $dispatchFacts[0];
execute_sql('UPDATE inventory_movement SET quantity_delta=quantity_delta-1 WHERE movement_id=?',[$dispatch['movement_id']]);
$before = fingerprint();
rejects_init(fn()=>run_data_initialization(), 'inconsistent dispatch movement is rejected before reset');
check_init($before === fingerprint(), 'invalid transport facts do not partially settle or alter stock');
execute_sql('UPDATE inventory_movement SET quantity_delta=? WHERE movement_id=?',[$dispatch['quantity_delta'],$dispatch['movement_id']]);
$settled = run_data_initialization();
check_init(baseline_ok(), 'receipt before capacity reduction handles incoming stock above the NEW capacity');
check_init((int)row("SELECT COUNT(*) n FROM transfer WHERE status='IN_TRANSIT'")['n'] === 0 && (int)row("SELECT COUNT(*) n FROM replenishment_request WHERE status IN ('OPEN','PARTIAL')")['n'] === 0, 'all dispatched batches are received and all old active requests are closed');
check_init(row('SELECT status FROM replenishment_request WHERE request_id=?',[$blackRequest['request_id']])['status'] === 'CANCELLED' && row('SELECT requested_quantity FROM replenishment_request WHERE request_id=?',[$blackRequest['request_id']])['requested_quantity'] === '35000.000', 'partial request cancels only its outstanding demand while preserving original requested quantity');
check_init(row('SELECT status FROM replenishment_request WHERE request_id=?',[$greenRequest['request_id']])['status'] === 'FULFILLED' && row('SELECT status FROM replenishment_request WHERE request_id=?',[$unshipped['request_id']])['status'] === 'CANCELLED', 'fully delivered requests are fulfilled and never-shipped requests cancelled');
check_init(inv_named($center,'Black Tea Base')['on_hand'] === $centerBefore && inv_named($center,'Lemon Juice')['on_hand'] === '500.000', 'source is not deducted twice and center stock changes only for actual receipt');
check_init($dispatchFacts === rows("SELECT * FROM inventory_movement WHERE movement_type='DISPATCH' ORDER BY movement_id") && $dispatchTimes === array_column(rows('SELECT transfer_id,dispatched_at FROM transfer ORDER BY transfer_id'),'dispatched_at','transfer_id'), 'historical dispatch facts and timestamps are preserved');
check_init((int)row('SELECT COUNT(*) n FROM transfer WHERE received_at<>?',[$settled['initialized_at']])['n'] === 0 && (int)row("SELECT COUNT(*) n FROM inventory_movement WHERE movement_type='RECEIPT' AND occurred_at<>?",[$settled['initialized_at']])['n'] === 0, 'all new receipts use the same initialization timestamp');
$before = fingerprint(); run_data_initialization();
check_init($before === fingerprint(), 'settled transfers never receive duplicate movements or replacement timestamps');

// Fail after catalog writes and a ledger correction, proving whole-transaction rollback.
$black = inv_named($one['location'],'Black Tea Base');
execute_sql('UPDATE inventory SET on_hand=on_hand-1 WHERE inventory_id=?',[$black['inventory_id']]);
execute_sql('UPDATE store_menu SET current_price=99 WHERE store_id=? AND drink_id=?',[$one['store'],$drinkIds['K02']]);
$beforeRows = rows('SELECT * FROM inventory ORDER BY inventory_id');
$beforeMovements = rows('SELECT * FROM inventory_movement ORDER BY movement_id');
execute_sql("CREATE TRIGGER init_test_failure BEFORE UPDATE ON inventory FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Injected inventory failure'");
try { rejects_init(fn()=>run_data_initialization(), 'late inventory failure aborts initialization'); }
finally { execute_sql('DROP TRIGGER init_test_failure'); }
check_init($beforeRows === rows('SELECT * FROM inventory ORDER BY inventory_id') && $beforeMovements === rows('SELECT * FROM inventory_movement ORDER BY movement_id') && row('SELECT current_price FROM store_menu WHERE store_id=? AND drink_id=?',[$one['store'],$drinkIds['K02']])['current_price'] === '99.00', 'late failure rolls back prior catalog changes and adjustment movements');
run_data_initialization();

execute_sql("UPDATE ingredient SET unit='L' WHERE name='Black Tea Base'"); $before = fingerprint();
rejects_init(fn()=>run_data_initialization(), 'unit mismatch is rejected rather than silently converted');
check_init($before === fingerprint(), 'unit conflict leaves database untouched');
execute_sql("UPDATE ingredient SET unit='ml' WHERE name='Black Tea Base'");
$duplicate = insert_id('INSERT INTO drink(name,description,category_id) SELECT name,description,category_id FROM drink WHERE drink_id=?',[$drinkIds['K02']]); $before = fingerprint();
rejects_init(fn()=>run_data_initialization(), 'ambiguous duplicate product name is rejected');
check_init($before === fingerprint(), 'duplicate conflict leaves all existing records untouched');
execute_sql('DELETE FROM drink WHERE drink_id=?',[$duplicate]);
rejects_init(fn()=>run_data_initialization(['missing-module']), 'unknown modules fail closed');
$before = fingerprint(); $cli = finish_init_worker(start_init_worker());
check_init(!$cli['dry_run'] && $before === fingerprint(), 'default CLI applies idempotently without an interactive confirmation');
echo "Initialization checks completed in {$config['name']}.\n";
