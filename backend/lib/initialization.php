<?php
declare(strict_types=1);
require_once __DIR__ . '/menu_template.php';
require_once __DIR__ . '/customer_generation.php';

/** Public registry shared by menu setup, customers and future history generators. */
function data_initialization_modules(): array {
    return ['menu'=>[
        'description'=>'Import the Markdown menu into every current store, settle transfers and reset store stock.',
        'prepare'=>'prepare_menu_initialization',
        'run'=>'initialize_menu_module',
    ], 'customers'=>[
        'description'=>'Append customers from the Markdown name/phone pools; preserve existing accounts.',
        'prepare'=>'prepare_customer_generation',
        'run'=>'initialize_customers_module',
    ]];
}

/** One transaction and one database timestamp for all selected modules. No nested commits. */
function run_data_initialization(array $modules = ['menu'], array $options = []): array {
    $registry = data_initialization_modules(); $prepared = [];
    if (!$modules || count(array_unique($modules)) !== count($modules)) throw new RuntimeException('Select distinct initialization modules.');
    foreach ($modules as $name) {
        if (!isset($registry[$name])) throw new RuntimeException("Unknown initialization module: $name");
        $prepared[$name] = ($registry[$name]['prepare'])($options);
    }
    if (db()->inTransaction()) throw new LogicException('Initialization owns its transaction.');
    // Customer-only initialization also works before any location exists. A named lock
    // serializes generators in that case and stays held until the outer commit completes.
    $lockName = 'milk_tea_init_' . hash('sha256',database_config()['name']);
    $lockName = substr($lockName,0,64);
    $locked = false;
    try {
        if (!(bool)($options['dry_run'] ?? false)) {
            $locked = (int)row('SELECT GET_LOCK(?,30) AS acquired',[$lockName])['acquired'] === 1;
            if (!$locked) throw new RuntimeException('Another data initialization is running; retry after it finishes.');
        }
        return business_transaction(function() use ($modules, $registry, $prepared, $options) {
            $time = business_time(); $dryRun = (bool)($options['dry_run'] ?? false);
            $report = ['database'=>database_config()['name'], 'initialized_at'=>$time, 'dry_run'=>$dryRun, 'modules'=>[]];
            foreach ($modules as $name) $report['modules'][$name] = ($registry[$name]['run'])($prepared[$name], $time, $dryRun);
            return $report;
        });
    } finally {
        if ($locked) row('SELECT RELEASE_LOCK(?) AS released',[$lockName]);
    }
}

function prepare_menu_initialization(array $options): array {
    $catalog = read_menu_template($options['menu_file'] ?? __DIR__ . '/../../docs/menu-template.md');
    $profile = require __DIR__ . '/../config/initialization.php';
    foreach (['reserve_percent','reorder_percent','stock_percent'] as $key) {
        if (!isset($profile[$key]) || !is_int($profile[$key]) || $profile[$key] < 0 || $profile[$key] > 100) throw new RuntimeException("Invalid initialization percentage: $key");
    }
    if ($profile['reorder_percent'] > $profile['reserve_percent'] || $profile['stock_percent'] < $profile['reorder_percent']) throw new RuntimeException('Require reorder <= reserve and initial stock >= reorder.');
    $targets = [];
    foreach ($catalog['ingredients'] as $code=>$ingredient) {
        $setting = $profile['store_capacity'][$ingredient['name']] ?? null;
        if (!$setting || $setting['unit'] !== $ingredient['unit']) throw new RuntimeException("Missing or incompatible capacity profile for {$ingredient['name']}.");
        $capacity = fixed_units($setting['capacity'], 3, true);
        // Round in integer thousandths; no floating point quantities reach the database.
        $targets[$code] = ['name'=>$ingredient['name'], 'unit'=>$ingredient['unit'], 'capacity'=>decimal_value($capacity),
            'reserve_level'=>decimal_value(intdiv($capacity * $profile['reserve_percent'] + 50, 100)),
            'reorder_point'=>decimal_value(intdiv($capacity * $profile['reorder_percent'] + 50, 100)),
            'on_hand'=>decimal_value(intdiv($capacity * $profile['stock_percent'] + 50, 100))];
    }
    return ['catalog'=>$catalog, 'targets'=>$targets];
}

function initialization_signed_units(string $value): int {
    return str_starts_with($value, '-') ? -fixed_units(substr($value, 1)) : fixed_units($value);
}

function initialization_ledger_differences(): array {
    $differences = [];
    foreach (rows('SELECT v.inventory_id,v.on_hand,COALESCE(SUM(m.quantity_delta),0) AS balance
        FROM inventory v LEFT JOIN inventory_movement m ON m.inventory_id=v.inventory_id GROUP BY v.inventory_id,v.on_hand ORDER BY v.inventory_id') as $r) {
        $delta = fixed_units($r['on_hand']) - initialization_signed_units($r['balance']);
        if ($delta !== 0) $differences[] = ['inventory_id'=>(int)$r['inventory_id'], 'physical_stock'=>$r['on_hand'],
            'previous_ledger_balance'=>$r['balance'], 'adjustment'=>decimal_value($delta)];
    }
    return $differences;
}

/** Physical stock is authoritative when repairing an existing ledger discrepancy. */
function initialization_reconcile_ledger(string $time): array {
    if (!db()->inTransaction()) throw new LogicException('Ledger repair requires a business transaction.');
    $changes = initialization_ledger_differences();
    foreach ($changes as $change) movement($change['inventory_id'], initialization_signed_units($change['adjustment']), 'ADJUSTMENT', $time);
    return $changes;
}

/** General inventory baseline primitive for future data-generation modules. */
function initialization_set_inventory(int $location, int $ingredient, array $target, string $time): array {
    if (!db()->inTransaction()) throw new LogicException('Inventory initialization requires a business transaction.');
    $values = [];
    $place = require_record('location','location_id',$location);
    foreach (['on_hand','capacity','reorder_point','reserve_level'] as $key) $values[$key] = $key==='capacity' && $place['location_type']==='CENTER' ? null : fixed_units($target[$key] ?? '');
    if ($values['reorder_point'] > $values['reserve_level'] || ($values['capacity']!==null && ($values['on_hand']>$values['capacity'] || $values['reserve_level']>$values['capacity']))) throw new RuntimeException('Invalid inventory baseline.');
    $old = row('SELECT * FROM inventory WHERE location_id=? AND ingredient_id=?', [$location,$ingredient]);
    $capacityValue = $values['capacity']===null ? null : decimal_value($values['capacity']);
    if (!inventory_fits(['capacity'=>$capacityValue],$values['on_hand'],$old?incoming_units((int)$old['inventory_id']):0)) throw new RuntimeException('Settle incoming goods before reducing inventory capacity.');
    $args = array_map(static fn($value)=>$value===null ? null : decimal_value($value), array_values($values));
    if (!$old) {
        $id = insert_id('INSERT INTO inventory(location_id,ingredient_id,on_hand,capacity,reorder_point,reserve_level) VALUES(?,?,?,?,?,?)', [$location,$ingredient,...$args]);
        movement($id, $values['on_hand'], 'OPENING', $time);
        return ['inventory_id'=>$id, 'action'=>'created', 'adjustment'=>decimal_value($values['on_hand'])];
    }
    $id = (int)$old['inventory_id']; $changed = false;
    foreach ($values as $key=>$value) if ($value !== ($old[$key]===null ? null : fixed_units($old[$key]))) $changed = true;
    $balance = initialization_signed_units(row('SELECT COALESCE(SUM(quantity_delta),0) AS balance FROM inventory_movement WHERE inventory_id=?', [$id])['balance']);
    movement($id, fixed_units($old['on_hand']) - $balance, 'ADJUSTMENT', $time);
    $delta = $values['on_hand'] - fixed_units($old['on_hand']);
    if ($changed) execute_sql('UPDATE inventory SET on_hand=?,capacity=?,reorder_point=?,reserve_level=? WHERE inventory_id=?', [...$args,$id]);
    movement($id, $delta, 'ADJUSTMENT', $time);
    return ['inventory_id'=>$id, 'action'=>$changed ? 'updated' : 'unchanged', 'adjustment'=>decimal_value($delta)];
}

/** Check transport facts before making any changes; do not invent missing dispatches. */
function initialization_transfer_plan(): array {
    $transfers = rows("SELECT * FROM transfer WHERE status='IN_TRANSIT' ORDER BY transfer_id");
    $incoming = [];
    foreach ($transfers as $transfer) {
        $items = rows('SELECT ti.*,r.inventory_id,r.status AS request_status,r.requested_quantity,v.location_id,v.ingredient_id
            FROM transfer_item ti JOIN replenishment_request r ON r.request_id=ti.request_id
            JOIN inventory v ON v.inventory_id=r.inventory_id WHERE ti.transfer_id=?', [$transfer['transfer_id']]);
        if (!$items) throw new RuntimeException("Transfer {$transfer['transfer_id']} has no items.");
        foreach ($items as $item) {
            if ((int)$item['location_id'] !== (int)$transfer['destination_location_id'] || !in_array($item['request_status'], ['OPEN','PARTIAL'], true)) throw new RuntimeException("Transfer {$transfer['transfer_id']} has an inconsistent destination/request.");
            $origin = row('SELECT inventory_id FROM inventory WHERE location_id=? AND ingredient_id=?', [$transfer['source_location_id'],$item['ingredient_id']]);
            $dispatch = row("SELECT * FROM inventory_movement WHERE transfer_item_id=? AND movement_type='DISPATCH'", [$item['transfer_item_id']]);
            if (!$origin || !$dispatch || (int)$dispatch['inventory_id'] !== (int)$origin['inventory_id'] ||
                initialization_signed_units($dispatch['quantity_delta']) !== -fixed_units($item['quantity'])) throw new RuntimeException("Transfer item {$item['transfer_item_id']} has a missing or inconsistent dispatch movement.");
            if (row("SELECT movement_id FROM inventory_movement WHERE transfer_item_id=? AND movement_type='RECEIPT'", [$item['transfer_item_id']])) throw new RuntimeException("In-transit item {$item['transfer_item_id']} already has a receipt movement.");
            $totals = request_totals((int)$item['request_id']);
            if ($totals['received'] + $totals['transit'] > fixed_units($item['requested_quantity'])) throw new RuntimeException("Request {$item['request_id']} is over-allocated.");
            $id = (int)$item['inventory_id'];
            $incoming[$id] = ($incoming[$id] ?? 0) + fixed_units($item['quantity']);
        }
    }
    foreach ($incoming as $id=>$quantity) {
        $inv = require_record('inventory', 'inventory_id', $id);
        if (!inventory_fits($inv, fixed_units($inv['on_hand']), $quantity)) throw new RuntimeException("Existing stock plus transit exceeds capacity or numeric range for inventory $id. Correct the existing transfer data first.");
    }
    return array_map(static fn($t)=>(int)$t['transfer_id'], $transfers);
}

function initialization_request_plan(): array {
    $plan = [];
    foreach (rows("SELECT * FROM replenishment_request WHERE status IN ('OPEN','PARTIAL') ORDER BY request_id") as $r) {
        $totals = request_totals((int)$r['request_id']);
        $received = $totals['received'] + $totals['transit'];
        $remaining = max(0, fixed_units($r['requested_quantity']) - $received);
        $plan[] = ['request_id'=>(int)$r['request_id'], 'status'=>$remaining === 0 ? 'FULFILLED' : 'CANCELLED',
            'received_after_settlement'=>decimal_value($received), 'cancelled_unshipped_quantity'=>decimal_value($remaining)];
    }
    return $plan;
}

function initialization_staff_gaps(array $stores, array $categories): array {
    $coverage = [];
    foreach (rows('SELECT DISTINCT e.store_id,c.name FROM employee e JOIN employee_category ec ON ec.employee_id=e.employee_id JOIN category c ON c.category_id=ec.category_id') as $r) $coverage[(int)$r['store_id']][] = mb_strtolower($r['name']);
    $gaps = [];
    foreach ($stores as $store) {
        $missing = array_values(array_filter(array_column($categories, 'name'), static fn($name)=>!in_array(mb_strtolower($name), $coverage[(int)$store['store_id']] ?? [], true)));
        if ($missing) $gaps[] = ['store_id'=>(int)$store['store_id'], 'store'=>$store['name'], 'missing_categories'=>$missing];
    }
    return $gaps;
}

function initialize_menu_module(array $prepared, string $time, bool $dryRun): array {
    $catalog = $prepared['catalog']; $targets = $prepared['targets'];
    $stores = rows('SELECT s.store_id,s.location_id,l.name,l.location_type FROM store s JOIN location l ON l.location_id=s.location_id ORDER BY s.store_id');
    if (!$stores) throw new RuntimeException('Create at least one real store with setup.php or maintenance before initializing its menu.');
    foreach ($stores as $s) if ($s['location_type'] !== 'STORE') throw new RuntimeException('A store is linked to a non-STORE location.');
    $categoryIds = []; $ingredientIds = []; $drinkIds = [];
    foreach ($catalog['categories'] as $code=>$c) $categoryIds[$code] = row('SELECT category_id FROM category WHERE name=?', [$c['name']])['category_id'] ?? null;
    foreach ($catalog['ingredients'] as $code=>$i) {
        $old = row('SELECT ingredient_id,unit FROM ingredient WHERE name=?', [$i['name']]);
        if ($old && $old['unit'] !== $i['unit']) throw new RuntimeException("Ingredient unit conflict for {$i['name']}: database={$old['unit']}, template={$i['unit']}. No automatic conversion is performed.");
        $ingredientIds[$code] = $old['ingredient_id'] ?? null;
    }
    foreach ($catalog['drinks'] as $code=>$d) {
        $matches = rows('SELECT drink_id FROM drink WHERE name=? ORDER BY drink_id', [$d['name']]);
        if (count($matches) > 1) throw new RuntimeException("Ambiguous existing product name: {$d['name']}. Resolve duplicates before initialization.");
        $drinkIds[$code] = $matches[0]['drink_id'] ?? null;
    }
    $transfers = initialization_transfer_plan();
    $requests = initialization_request_plan();
    $report = ['source'=>$catalog['path'], 'source_sha256'=>$catalog['sha256'], 'catalog'=>$catalog['counts'],
        'stores'=>array_map(static fn($s)=>['store_id'=>(int)$s['store_id'], 'name'=>$s['name']], $stores),
        'store_menu_rows'=>count($stores) * count($catalog['drinks']), 'store_inventory_rows'=>count($stores) * count($targets),
        'store_defaults'=>$targets, 'transfers_to_receive'=>$transfers, 'requests_to_close'=>$requests,
        'ledger_repairs'=>initialization_ledger_differences(), 'staff_gaps'=>initialization_staff_gaps($stores, $catalog['categories']),
        'scope'=>'Menu prices/availability and template stock reset in all current stores. All existing transfers/active requests are settled globally. Centers and non-template inventory keep their physical balances except actual transfer receipts; existing ledger discrepancies are repaired.'];
    if ($dryRun) return $report; // All preceding operations are SELECTs, including validation.

    initialization_reconcile_ledger($time);
    foreach ($transfers as $id) receive_transfer_in_transaction($id, $time, false);
    // Receipt may have changed an active request to FULFILLED. Close the original plan,
    // including partial and never-dispatched requests, without creating new demand.
    foreach ($requests as $request) {
        if (request_totals($request['request_id'])['transit'] !== 0) throw new RuntimeException('Unsettled transfer remains.');
        execute_sql('UPDATE replenishment_request SET status=? WHERE request_id=?', [$request['status'],$request['request_id']]);
    }
    foreach ($catalog['categories'] as $code=>$c) {
        if ($categoryIds[$code] === null) $categoryIds[$code] = insert_id('INSERT INTO category(name) VALUES(?)', [$c['name']]);
        else execute_sql('UPDATE category SET name=? WHERE category_id=?', [$c['name'],$categoryIds[$code]]);
    }
    foreach ($catalog['ingredients'] as $code=>$i) {
        if ($ingredientIds[$code] === null) $ingredientIds[$code] = insert_id('INSERT INTO ingredient(name,unit) VALUES(?,?)', [$i['name'],$i['unit']]);
        else execute_sql('UPDATE ingredient SET name=? WHERE ingredient_id=?', [$i['name'],$ingredientIds[$code]]);
    }
    $report['center_inventory_rows_created'] = ensure_center_inventory_rows();
    foreach ($catalog['drinks'] as $code=>$d) {
        if ($drinkIds[$code] === null) $drinkIds[$code] = insert_id('INSERT INTO drink(name,description,category_id) VALUES(?,?,?)', [$d['name'],$d['description'],$categoryIds[$d['category']]]);
        else execute_sql('UPDATE drink SET name=?,description=?,category_id=? WHERE drink_id=?', [$d['name'],$d['description'],$categoryIds[$d['category']],$drinkIds[$code]]);
        $recipeIds = [];
        foreach ($d['recipe'] as $ingredientCode=>$amount) {
            $recipeIds[] = (int)$ingredientIds[$ingredientCode];
            execute_sql('INSERT INTO recipe(drink_id,ingredient_id,amount) VALUES(?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount)', [$drinkIds[$code],$ingredientIds[$ingredientCode],$amount]);
        }
        $marks = implode(',', array_fill(0, count($recipeIds), '?'));
        execute_sql("DELETE FROM recipe WHERE drink_id=? AND ingredient_id NOT IN ($marks)", [$drinkIds[$code],...$recipeIds]);
        foreach ($stores as $store) execute_sql('INSERT INTO store_menu(store_id,drink_id,current_price,is_available) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE current_price=VALUES(current_price),is_available=1', [$store['store_id'],$drinkIds[$code],$d['price']]);
    }
    $report['inventory_changes'] = ['created'=>0, 'updated'=>0, 'unchanged'=>0];
    foreach ($stores as $store) foreach ($targets as $code=>$target) {
        $result = initialization_set_inventory((int)$store['location_id'], (int)$ingredientIds[$code], $target, $time);
        $report['inventory_changes'][$result['action']]++;
    }
    if (initialization_ledger_differences()) throw new RuntimeException('Final inventory ledger reconciliation failed.');
    if (row("SELECT transfer_id FROM transfer WHERE status='IN_TRANSIT' LIMIT 1") || row("SELECT request_id FROM replenishment_request WHERE status IN ('OPEN','PARTIAL') LIMIT 1")) throw new RuntimeException('Final transfer/request settlement failed.');
    $report['settled_at'] = $time;
    return $report;
}
