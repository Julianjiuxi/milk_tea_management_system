<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

class BusinessError extends RuntimeException {
    public array $details;
    public function __construct(string $message, array $details = [], int $status = 400) {
        parent::__construct($message, $status); $this->details = $details;
    }
}
function rows(string $sql, array $args = []): array {
    $pdo=db(); $start=microtime(true);
    try { $stmt=$pdo->prepare($sql); $stmt->execute($args); return $stmt->fetchAll(); }
    finally {
        $elapsed=(microtime(true)-$start)*1000;
        $GLOBALS['query_ms']=($GLOBALS['query_ms']??0)+$elapsed;
        if (isset($GLOBALS['sql_trace'])) $GLOBALS['sql_trace'][]=['sql'=>$sql,'args'=>$args,'ms'=>$elapsed];
    }
}
function row(string $sql, array $args = []): ?array { return rows($sql, $args)[0] ?? null; }
function execute_sql(string $sql, array $args = []): void {
    $pdo=db(); $start=microtime(true);
    try { $stmt=$pdo->prepare($sql); $stmt->execute($args); }
    finally { $GLOBALS['query_ms']=($GLOBALS['query_ms']??0)+(microtime(true)-$start)*1000; }
}
function insert_id(string $sql, array $args = []): int {
    execute_sql($sql, $args); return (int)db()->lastInsertId();
}
function text_value($value, int $max = 100, bool $required = true): string {
    if (!is_scalar($value) && $value !== null) throw new BusinessError('Invalid text value.');
    $value = trim((string)$value);
    if (($required && $value === '') || mb_strlen($value) > $max) throw new BusinessError("Text is required and must be at most $max characters.");
    return $value;
}
function positive_id($value): int {
    if (!is_scalar($value)) throw new BusinessError('Invalid record ID.');
    if (!preg_match('/^[1-9][0-9]{0,9}$/D', (string)$value) || (float)$value > 4294967295) throw new BusinessError('Invalid record ID.');
    return (int)$value;
}
function fixed_units($value, int $scale = 3, bool $positive = false): int {
    $s = (string)$value;
    if (!preg_match('/^\d{1,9}(?:\.\d{1,' . $scale . '})?$/D', $s)) throw new BusinessError("Use a non-negative number with at most $scale decimal places.");
    [$a,$b] = array_pad(explode('.', $s), 2, '');
    $units = (int)$a * (10 ** $scale) + (int)str_pad($b, $scale, '0');
    $limit = $scale === 2 ? 9999999999 : 999999999999;
    if ($units > $limit || ($positive && $units === 0)) throw new BusinessError('Quantity or price is outside the allowed range.');
    return $units;
}
function decimal_value(int $units, int $scale = 3): string {
    $sign = $units < 0 ? '-' : ''; $units = abs($units); $factor = 10 ** $scale;
    return $sign . intdiv($units, $factor) . '.' . str_pad((string)($units % $factor), $scale, '0', STR_PAD_LEFT);
}
function business_transaction(callable $work, ?array $locationIds = null) {
    // Location is the serialization boundary: a checkout locks one location, a
    // dispatch locks two. Metadata edits and initialization deliberately lock all
    // locations, before touching recipes/staff/stock. Never take a snapshot before
    // these locking reads; a waiter must see the preceding transaction's commit.
    $pdo = db();
    if ($locationIds!==null) { $locationIds=array_values(array_unique(array_map('intval',$locationIds))); sort($locationIds,SORT_NUMERIC); }
    for ($attempt=0;;$attempt++) {
        $pdo->beginTransaction();
        try {
            if ($locationIds===null) rows('SELECT location_id FROM location ORDER BY location_id FOR UPDATE');
            else foreach ($locationIds as $id) {
                if (!row('SELECT location_id FROM location WHERE location_id=? FOR UPDATE',[$id])) throw new BusinessError('Location no longer exists.',[],404);
            }
            $result = $work(); $pdo->commit(); return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            // Only DB-only callbacks are allowed. Retry a rolled-back deadlock,
            // never a business rejection or a connection/commit ambiguity.
            if ($e instanceof PDOException && (int)($e->errorInfo[1]??0)===1213 && $attempt<2) { usleep(10000*($attempt+1)); continue; }
            throw $e;
        }
    }
}
/** Optional trusted clock input for offline callers; HTTP actions never forward it. */
function business_time(?string $override = null): string {
    if ($override === null) return (string)row('SELECT CURRENT_TIMESTAMP(3) AS t')['t'];
    $format = strlen($override) === 19 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.v';
    $date = DateTimeImmutable::createFromFormat('!' . $format, $override, new DateTimeZone('Asia/Shanghai'));
    if (!$date || $date->format($format) !== $override) throw new BusinessError('Use a valid business timestamp with optional three-digit milliseconds.');
    return $date->format('Y-m-d H:i:s.v');
}
function require_record(string $table, string $column, int $id): array {
    // table/column are internal constants, never request strings.
    $r = row("SELECT * FROM $table WHERE $column = ?", [$id]);
    if (!$r) throw new BusinessError('Record no longer exists.', [], 404);
    return $r;
}
function incoming_units(int $inventoryId): int {
    $r = row("SELECT COALESCE(SUM(ti.quantity),0) AS qty
        FROM transfer_item ti JOIN transfer t ON t.transfer_id=ti.transfer_id
        JOIN replenishment_request r ON r.request_id=ti.request_id
        WHERE r.inventory_id=? AND t.status='IN_TRANSIT'", [$inventoryId]);
    return fixed_units($r['qty']);
}
function request_totals(int $requestId): array {
    $r = row("SELECT
        COALESCE(SUM(CASE WHEN t.status='RECEIVED' THEN ti.quantity ELSE 0 END),0) AS received,
        COALESCE(SUM(CASE WHEN t.status='IN_TRANSIT' THEN ti.quantity ELSE 0 END),0) AS transit
        FROM transfer_item ti JOIN transfer t ON t.transfer_id=ti.transfer_id WHERE ti.request_id=?", [$requestId]);
    return ['received'=>fixed_units($r['received']), 'transit'=>fixed_units($r['transit'])];
}
function ensure_request(int $inventoryId, string $time): void {
    $inv = require_record('inventory','inventory_id',$inventoryId);
    if (fixed_units($inv['on_hand']) >= fixed_units($inv['reorder_point'])) return;
    if (row("SELECT request_id FROM replenishment_request WHERE inventory_id=? AND status IN ('OPEN','PARTIAL')", [$inventoryId])) return;
    // Replenish to reserve, not capacity. Existing promises are counted.
    $need = fixed_units($inv['reserve_level']) - fixed_units($inv['on_hand']) - incoming_units($inventoryId);
    if ($need > 0) execute_sql("INSERT INTO replenishment_request(inventory_id,requested_quantity,created_at) VALUES(?,?,?)",
        [$inventoryId,decimal_value($need),$time]);
}
function movement(int $inventoryId, int $delta, string $type, string $time, ?int $orderItem = null, ?int $transferItem = null): void {
    if ($delta === 0) return;
    execute_sql('INSERT INTO inventory_movement(inventory_id,quantity_delta,movement_type,occurred_at,order_item_id,transfer_item_id) VALUES(?,?,?,?,?,?)',
        [$inventoryId,decimal_value($delta),$type,$time,$orderItem,$transferItem]);
}
/** A NULL capacity removes the business limit, not DECIMAL's numeric range. */
function inventory_fits(array $inventory, int $stock, int $incoming = 0): bool {
    $total = $stock + $incoming;
    return $stock >= 0 && $total <= 999999999999 &&
        ($inventory['capacity'] === null || $total <= fixed_units($inventory['capacity']));
}
/** Add missing ingredient rows without inventing stock or zero-amount movements. */
function ensure_center_inventory_rows(?int $locationId = null): int {
    if (!db()->inTransaction()) throw new LogicException('Center inventory setup requires a business transaction.');
    $filter = $locationId === null ? '' : ' AND l.location_id=?';
    $args = $locationId === null ? [] : [$locationId];
    $missing = rows("SELECT l.location_id,i.ingredient_id FROM location l CROSS JOIN ingredient i
        LEFT JOIN inventory v ON v.location_id=l.location_id AND v.ingredient_id=i.ingredient_id
        WHERE l.location_type='CENTER' AND v.inventory_id IS NULL$filter ORDER BY l.location_id,i.ingredient_id", $args);
    foreach ($missing as $pair) execute_sql('INSERT INTO inventory(location_id,ingredient_id,on_hand,capacity,reorder_point,reserve_level) VALUES(?,?,0,NULL,0,0)', [$pair['location_id'],$pair['ingredient_id']]);
    return count($missing);
}
function save_center_inventory(array $body, ?string $time = null): array {
    $locationId = positive_id($body['location_id'] ?? '');
    $items = $body['items'] ?? [];
    if (!is_array($items) || !$items || count($items) > 1000) throw new BusinessError('Provide 1–1000 center inventory entries.');
    return business_transaction(function() use ($locationId,$items,$time) {
        $location = require_record('location','location_id',$locationId);
        if ($location['location_type'] !== 'CENTER') throw new BusinessError('Select a transfer center.');
        $created = ensure_center_inventory_rows($locationId); $seen = []; $prepared = [];
        foreach ($items as $input) {
            if (!is_array($input)) throw new BusinessError('Invalid inventory entry.');
            $ingredient = positive_id($input['ingredient_id'] ?? '');
            if (isset($seen[$ingredient])) throw new BusinessError('An ingredient cannot appear twice.');
            $seen[$ingredient] = true;
            $inv = row('SELECT v.*,i.name FROM inventory v JOIN ingredient i ON i.ingredient_id=v.ingredient_id WHERE v.location_id=? AND v.ingredient_id=?', [$locationId,$ingredient]);
            if (!$inv) throw new BusinessError('Unknown ingredient.');
            $target = []; $expected = $input['expected'] ?? null;
            if (!is_array($expected)) throw new BusinessError('Reload inventory before saving.');
            foreach (['on_hand','reorder_point','reserve_level'] as $key) {
                $target[$key] = fixed_units($input[$key] ?? '');
                if (fixed_units($expected[$key] ?? '') !== fixed_units($inv[$key])) throw new BusinessError('Inventory changed for '.$inv['name'].'. Reload before saving; no entries were changed.', [], 409);
            }
            if ($target['reorder_point'] > $target['reserve_level']) throw new BusinessError('Require 0 ≤ reorder point ≤ reserve level.');
            if (!inventory_fits(['capacity'=>null], $target['on_hand'], incoming_units((int)$inv['inventory_id']))) throw new BusinessError('Stock plus incoming quantity exceeds the supported numeric range.');
            $prepared[] = ['inventory'=>$inv,'target'=>$target];
        }
        $time = business_time($time); $updated = 0;
        foreach ($prepared as $p) {
            $inv = $p['inventory']; $target = $p['target'];
            $changed = $inv['capacity'] !== null;
            foreach ($target as $key=>$value) if ($value !== fixed_units($inv[$key])) $changed = true;
            if (!$changed) continue;
            execute_sql('UPDATE inventory SET on_hand=?,capacity=NULL,reorder_point=?,reserve_level=? WHERE inventory_id=?',
                [decimal_value($target['on_hand']),decimal_value($target['reorder_point']),decimal_value($target['reserve_level']),$inv['inventory_id']]);
            movement((int)$inv['inventory_id'], $target['on_hand'] - fixed_units($inv['on_hand']), 'ADJUSTMENT', $time);
            ensure_request((int)$inv['inventory_id'], $time); $updated++;
        }
        return ['location_id'=>$locationId,'created'=>$created,'updated'=>$updated,'saved_at'=>$time];
    },[$locationId]);
}
function place_order(int $customerId, array $body, ?string $time = null): array {
    $storeId = positive_id($body['store_id'] ?? '');
    $items = $body['items'] ?? null;
    if (!is_array($items) || count($items) < 1 || count($items) > 100) throw new BusinessError('An order requires 1–100 items.');
    $locationId=(int)require_record('store','store_id',$storeId)['location_id'];
    return business_transaction(function() use ($customerId,$storeId,$items,$time) {
        require_record('customer','customer_id',$customerId);
        $store = require_record('store','store_id',$storeId);
        $prepared = []; $demand = []; $shortages = [];
        foreach ($items as $input) {
            if (!is_array($input)) throw new BusinessError('Invalid order item.');
            $drinkId = positive_id($input['drink_id'] ?? '');
            $qty = positive_id($input['quantity'] ?? '');
            if ($qty > 9999) throw new BusinessError('Quantity must be between 1 and 9999.');
            $drink = row('SELECT d.*,m.current_price,m.is_available FROM drink d JOIN store_menu m ON m.drink_id=d.drink_id WHERE d.drink_id=? AND m.store_id=?',[$drinkId,$storeId]);
            if (!$drink || !$drink['is_available']) throw new BusinessError('A selected drink is unavailable.');
            $recipe = rows('SELECT r.*,i.name,i.unit FROM recipe r JOIN ingredient i ON i.ingredient_id=r.ingredient_id WHERE drink_id=?',[$drinkId]);
            if (!$recipe) throw new BusinessError('A selected drink has no recipe.');
            $maker = row('SELECT e.employee_id FROM employee e JOIN employee_category ec ON ec.employee_id=e.employee_id WHERE e.store_id=? AND ec.category_id=? ORDER BY e.employee_id LIMIT 1',[$storeId,$drink['category_id']]);
            if (!$maker) throw new BusinessError('No employee in this store is assigned to the selected drink category.');
            foreach ($recipe as $r) {
                $id = (int)$r['ingredient_id'];
                $demand[$id] = ($demand[$id] ?? 0) + fixed_units($r['amount']) * $qty;
            }
            $prepared[] = ['drink'=>$drink,'quantity'=>$qty,'recipe'=>$recipe,'maker'=>(int)$maker['employee_id']];
        }
        $inventories = [];
        foreach ($demand as $ingredientId=>$need) {
            $inv = row('SELECT v.*,i.name,i.unit FROM inventory v JOIN ingredient i ON i.ingredient_id=v.ingredient_id WHERE location_id=? AND v.ingredient_id=?',[$store['location_id'],$ingredientId]);
            $stock = $inv ? fixed_units($inv['on_hand']) : 0;
            if (!$inv || $need > $stock) {
                $ing = $inv ?: require_record('ingredient','ingredient_id',$ingredientId);
                $shortages[] = ['name'=>$ing['name'],'unit'=>$ing['unit'],'need'=>decimal_value($need),'stock'=>decimal_value($stock)];
            } else $inventories[$ingredientId] = $inv;
        }
        if ($shortages) throw new BusinessError('Insufficient ingredients. The entire order was rejected.', ['shortages'=>$shortages],409);
        $time = business_time($time);
        $orderId = insert_id('INSERT INTO sales_order(customer_id,store_id,ordered_at) VALUES(?,?,?)',[$customerId,$storeId,$time]);
        foreach ($prepared as $item) {
            $itemId = insert_id('INSERT INTO order_item(order_id,drink_id,maker_employee_id,quantity,unit_price) VALUES(?,?,?,?,?)',
                [$orderId,$item['drink']['drink_id'],$item['maker'],$item['quantity'],$item['drink']['current_price']]);
            foreach ($item['recipe'] as $r) {
                movement((int)$inventories[$r['ingredient_id']]['inventory_id'], -fixed_units($r['amount'])*$item['quantity'],'CONSUMPTION',$time,$itemId);
            }
        }
        foreach ($demand as $id=>$need) {
            $inv = $inventories[$id];
            execute_sql('UPDATE inventory SET on_hand=? WHERE inventory_id=?',[decimal_value(fixed_units($inv['on_hand'])-$need),$inv['inventory_id']]);
            ensure_request((int)$inv['inventory_id'],$time);
        }
        return ['order_id'=>$orderId,'ordered_at'=>$time];
    },[$locationId]);
}
function dispatch_transfer(array $body, ?string $time = null): array {
    $source = positive_id($body['source_location_id'] ?? '');
    $destination = positive_id($body['destination_location_id'] ?? '');
    $items = $body['items'] ?? [];
    if ($source === $destination || !is_array($items) || !$items || count($items)>100) throw new BusinessError('Select distinct locations and 1–100 transfer items.');
    $eta = $body['expected_arrival_at'] ?? null;
    if ($eta !== null && $eta !== '') {
        $eta = business_time((string)$eta);
    } else $eta = null;
    return business_transaction(function() use ($source,$destination,$items,$eta,$time) {
        require_record('location','location_id',$source); require_record('location','location_id',$destination);
        $requestNeeds=[]; $prepared=[]; $sourceNeeds=[]; $destinationNeeds=[];
        foreach ($items as $input) {
            if (!is_array($input)) throw new BusinessError('Invalid transfer item.');
            $requestId=positive_id($input['request_id'] ?? ''); $qty=fixed_units($input['quantity'] ?? '',3,true);
            $request=require_record('replenishment_request','request_id',$requestId);
            if (!in_array($request['status'],['OPEN','PARTIAL'],true)) throw new BusinessError('The request is no longer active.',[],409);
            $dest=require_record('inventory','inventory_id',(int)$request['inventory_id']);
            if ((int)$dest['location_id'] !== $destination) throw new BusinessError('All requests must target the transfer destination.');
            $origin=row('SELECT * FROM inventory WHERE location_id=? AND ingredient_id=?',[$source,$dest['ingredient_id']]);
            if (!$origin) throw new BusinessError('The source has no inventory for this ingredient.');
            $requestNeeds[$requestId]=($requestNeeds[$requestId]??0)+$qty;
            $totals=request_totals($requestId);
            if ($requestNeeds[$requestId] > fixed_units($request['requested_quantity'])-$totals['received']-$totals['transit']) throw new BusinessError('The allocation exceeds the unassigned request quantity.',[],409);
            $sourceNeeds[$origin['inventory_id']]=($sourceNeeds[$origin['inventory_id']]??0)+$qty;
            $destinationNeeds[$dest['inventory_id']]=($destinationNeeds[$dest['inventory_id']]??0)+$qty;
            if ($sourceNeeds[$origin['inventory_id']] > max(0,fixed_units($origin['on_hand'])-fixed_units($origin['reserve_level']))) throw new BusinessError('The source must retain its reserve level.',[],409);
            if (!inventory_fits($dest, fixed_units($dest['on_hand']), incoming_units((int)$dest['inventory_id'])+$destinationNeeds[$dest['inventory_id']])) throw new BusinessError('The destination has insufficient capacity or numeric range, including goods already in transit.',[],409);
            $prepared[]=['request'=>$requestId,'quantity'=>$qty,'origin'=>(int)$origin['inventory_id']];
        }
        $time=business_time($time);
        $id=insert_id('INSERT INTO transfer(source_location_id,destination_location_id,dispatched_at,expected_arrival_at) VALUES(?,?,?,?)',[$source,$destination,$time,$eta]);
        foreach ($prepared as $p) {
            $itemId=insert_id('INSERT INTO transfer_item(transfer_id,request_id,quantity) VALUES(?,?,?)',[$id,$p['request'],decimal_value($p['quantity'])]);
            movement($p['origin'],-$p['quantity'],'DISPATCH',$time,null,$itemId);
        }
        foreach ($sourceNeeds as $invId=>$qty) {
            execute_sql('UPDATE inventory SET on_hand=on_hand-? WHERE inventory_id=?',[decimal_value($qty),$invId]);
            ensure_request((int)$invId,$time);
        }
        foreach (array_keys($requestNeeds) as $requestId) execute_sql("UPDATE replenishment_request SET status='PARTIAL' WHERE request_id=?",[$requestId]);
        return ['transfer_id'=>$id];
    },[$source,$destination]);
}
function receive_transfer(int $id, ?string $time = null): array {
    $transfer=require_record('transfer','transfer_id',$id);
    return business_transaction(fn()=>receive_transfer_in_transaction($id, business_time($time)),[(int)$transfer['destination_location_id']]);
}
/** Caller owns the business transaction/location locks and supplies one event time. */
function receive_transfer_in_transaction(int $id, string $time, bool $createRequests = true): array {
        if (!db()->inTransaction()) throw new LogicException('Receipt requires a business transaction.');
        $transfer=require_record('transfer','transfer_id',$id);
        if ($transfer['status']!=='IN_TRANSIT') throw new BusinessError('This transfer has already been received.',[],409);
        $items=rows('SELECT ti.*,r.inventory_id FROM transfer_item ti JOIN replenishment_request r ON r.request_id=ti.request_id WHERE ti.transfer_id=?',[$id]);
        if (!$items) throw new BusinessError('Transfer has no items.');
        $sums=[];
        foreach ($items as $item) $sums[$item['inventory_id']]=($sums[$item['inventory_id']]??0)+fixed_units($item['quantity']);
        foreach ($sums as $invId=>$qty) {
            $inv=require_record('inventory','inventory_id',(int)$invId);
            if ((int)$inv['location_id'] !== (int)$transfer['destination_location_id']) throw new BusinessError('Invalid transfer destination.');
            if (!inventory_fits($inv, fixed_units($inv['on_hand']), $qty)) throw new BusinessError('Receipt would exceed the destination capacity or numeric range.',[],409);
        }
        execute_sql("UPDATE transfer SET status='RECEIVED',received_at=? WHERE transfer_id=?",[$time,$id]);
        foreach ($items as $item) movement((int)$item['inventory_id'],fixed_units($item['quantity']),'RECEIPT',$time,null,(int)$item['transfer_item_id']);
        foreach ($sums as $invId=>$qty) execute_sql('UPDATE inventory SET on_hand=on_hand+? WHERE inventory_id=?',[decimal_value($qty),$invId]);
        foreach (array_unique(array_column($items,'request_id')) as $requestId) {
            $request=require_record('replenishment_request','request_id',(int)$requestId);
            $totals=request_totals((int)$requestId);
            $status=$totals['received']>=fixed_units($request['requested_quantity'])?'FULFILLED':'PARTIAL';
            execute_sql('UPDATE replenishment_request SET status=? WHERE request_id=?',[$status,$requestId]);
        }
        if ($createRequests) foreach (array_keys($sums) as $invId) ensure_request((int)$invId,$time);
        return ['transfer_id'=>$id];
}
function cancel_request(int $id): array {
    $request=require_record('replenishment_request','request_id',$id);
    $inventory=require_record('inventory','inventory_id',(int)$request['inventory_id']);
    return business_transaction(function() use ($id) {
        $r=require_record('replenishment_request','request_id',$id);
        if (!in_array($r['status'],['OPEN','PARTIAL'],true)) throw new BusinessError('Request is not active.',[],409);
        if (request_totals($id)['transit']>0) throw new BusinessError('A request with goods in transit cannot be cancelled.',[],409);
        execute_sql("UPDATE replenishment_request SET status='CANCELLED' WHERE request_id=?",[$id]);
        return ['request_id'=>$id];
    },[(int)$inventory['location_id']]);
}
function save_maintenance(array $body, int $actor): array {
    $kind=$body['kind']??'';
    if ($kind === 'center_inventory') return save_center_inventory($body);
    $scope=$kind==='inventory' ? [positive_id($body['location_id']??'')] : null;
    return business_transaction(function() use ($body,$kind,$actor) {
        $id=isset($body['id']) && $body['id']!==null ? positive_id($body['id']) : null;
        if ($kind==='location') {
            $type=$body['location_type']??'';
            if (!in_array($type,['STORE','CENTER'],true)) throw new BusinessError('Invalid location type.');
            $name=text_value($body['name']??''); $address=text_value($body['address']??'',255,false);
            foreach (['grid_x','grid_y'] as $key) if (filter_var($body[$key]??null,FILTER_VALIDATE_INT)===false || abs((int)$body[$key])>1000000) throw new BusinessError('Grid coordinates must be integers within ±1000000.');
            if ($id) {
                $old=require_record('location','location_id',$id);
                if ($old['location_type']!==$type) throw new BusinessError('An existing location type cannot be changed.');
                execute_sql('UPDATE location SET name=?,address=?,grid_x=?,grid_y=? WHERE location_id=?',[$name,$address,$body['grid_x'],$body['grid_y'],$id]);
            } else {
                $id=insert_id('INSERT INTO location(name,location_type,grid_x,grid_y,address) VALUES(?,?,?,?,?)',[$name,$type,$body['grid_x'],$body['grid_y'],$address]);
                if ($type==='STORE') execute_sql('INSERT INTO store(location_id) VALUES(?)',[$id]);
                else ensure_center_inventory_rows($id);
            }
        } elseif ($kind==='category' || $kind==='ingredient') {
            $name=text_value($body['name']??'');
            if ($kind==='category') {
                if ($id) { require_record('category','category_id',$id); execute_sql('UPDATE category SET name=? WHERE category_id=?',[$name,$id]); }
                else $id=insert_id('INSERT INTO category(name) VALUES(?)',[$name]);
            } else {
                $unit=text_value($body['unit']??'',16);
                if ($id) {
                    $old=require_record('ingredient','ingredient_id',$id);
                    if ($old['unit']!==$unit && (row('SELECT inventory_id FROM inventory WHERE ingredient_id=? LIMIT 1',[$id]) || row('SELECT drink_id FROM recipe WHERE ingredient_id=? LIMIT 1',[$id]))) throw new BusinessError('The unit of an ingredient already used in stock or recipes cannot be changed.');
                    execute_sql('UPDATE ingredient SET name=?,unit=? WHERE ingredient_id=?',[$name,$unit,$id]);
                } else {
                    $id=insert_id('INSERT INTO ingredient(name,unit) VALUES(?,?)',[$name,$unit]);
                    ensure_center_inventory_rows();
                }
            }
        } elseif ($kind==='drink') {
            $store=positive_id($body['store_id']??''); require_record('store','store_id',$store);
            $category=positive_id($body['category_id']??''); require_record('category','category_id',$category);
            $name=text_value($body['name']??''); $description=text_value($body['description']??'',500,false);
            $price=decimal_value(fixed_units($body['price']??'',2,true),2);
            $recipe=$body['recipe']??[];
            if (!is_array($recipe) || !$recipe || count($recipe)>100) throw new BusinessError('A drink needs 1–100 recipe ingredients.');
            $seen=[]; $validated=[];
            foreach ($recipe as $r) {
                $ing=positive_id($r['ingredient_id']??'');
                require_record('ingredient','ingredient_id',$ing);
                if (isset($seen[$ing])) throw new BusinessError('An ingredient cannot appear twice in a recipe.');
                $seen[$ing]=true; $validated[]=[$ing,decimal_value(fixed_units($r['amount']??'',3,true))];
            }
            if ($id) {
                require_record('drink','drink_id',$id);
                execute_sql('UPDATE drink SET name=?,description=?,category_id=? WHERE drink_id=?',[$name,$description,$category,$id]);
                execute_sql('DELETE FROM recipe WHERE drink_id=?',[$id]);
            } else $id=insert_id('INSERT INTO drink(name,description,category_id) VALUES(?,?,?)',[$name,$description,$category]);
            foreach ($validated as [$ing,$amount]) execute_sql('INSERT INTO recipe(drink_id,ingredient_id,amount) VALUES(?,?,?)',[$id,$ing,$amount]);
            if (!is_bool($body['is_available']??null)) throw new BusinessError('Availability must be true or false.');
            execute_sql('INSERT INTO store_menu(store_id,drink_id,current_price,is_available) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE current_price=VALUES(current_price),is_available=VALUES(is_available)',[$store,$id,$price,(int)$body['is_available']]);
        } elseif ($kind==='employee') {
            $store=positive_id($body['store_id']??''); require_record('store','store_id',$store);
            $name=text_value($body['name']??''); $login=text_value($body['login_name']??'',64);
            $role=$body['role']??'';
            if (!in_array($role,['admin','staff'],true)) throw new BusinessError('Invalid employee role.');
            if ($id===$actor && $role!=='admin') throw new BusinessError('You cannot remove your own administrator role.');
            $categories=$body['category_ids']??[];
            if (!is_array($categories) || count($categories)>100) throw new BusinessError('Invalid category list.');
            $categories=array_unique(array_map('positive_id',$categories));
            foreach ($categories as $cat) require_record('category','category_id',$cat);
            $password=$body['password']??'';
            if (!is_string($password) || (($password!=='' || !$id) && (strlen($password)<6 || strlen($password)>72))) throw new BusinessError('A new password must contain 6–72 bytes.');
            if ($id) {
                $old=require_record('employee','employee_id',$id);
                if ((int)$old['store_id']!==$store) throw new BusinessError('An existing employee belongs to a fixed store.');
                execute_sql('UPDATE employee SET name=?,login_name=?,role=? WHERE employee_id=?',[$name,$login,$role,$id]);
                if ($password!=='') execute_sql('UPDATE employee SET password_hash=? WHERE employee_id=?',[password_hash($password,PASSWORD_DEFAULT),$id]);
                execute_sql('DELETE FROM employee_category WHERE employee_id=?',[$id]);
            } else $id=insert_id('INSERT INTO employee(store_id,name,login_name,role,password_hash) VALUES(?,?,?,?,?)',[$store,$name,$login,$role,password_hash($password,PASSWORD_DEFAULT)]);
            foreach ($categories as $cat) execute_sql('INSERT INTO employee_category(employee_id,category_id) VALUES(?,?)',[$id,$cat]);
        } elseif ($kind==='inventory') {
            $location=positive_id($body['location_id']??''); $place=require_record('location','location_id',$location);
            $ingredient=positive_id($body['ingredient_id']??''); require_record('ingredient','ingredient_id',$ingredient);
            $old=row('SELECT * FROM inventory WHERE location_id=? AND ingredient_id=?',[$location,$ingredient]);
            $capacity=$place['location_type']==='CENTER' ? null : fixed_units($body['capacity']??'');
            $reorder=fixed_units($body['reorder_point']??''); $reserve=fixed_units($body['reserve_level']??'');
            $stock=$old ? fixed_units($old['on_hand']) : fixed_units($body['on_hand']??'0');
            // For existing stock use a signed adjustment, never overwrite a stale absolute balance.
            $adjust=$body['adjustment']??'0';
            if ($old) {
                $negative=str_starts_with((string)$adjust,'-');
                $delta=fixed_units($negative?substr((string)$adjust,1):$adjust)*($negative?-1:1);
                $stock+=$delta;
            } else $delta=$stock;
            $incoming=$old?incoming_units((int)$old['inventory_id']):0;
            $capacityValue=$capacity===null ? null : decimal_value($capacity);
            if ($reorder>$reserve || ($capacity!==null && $reserve>$capacity) || !inventory_fits(['capacity'=>$capacityValue],$stock,$incoming)) throw new BusinessError('Require non-negative stock, reorder ≤ reserve, and sufficient capacity for stock plus incoming goods. Centers have no capacity limit.');
            $time=business_time();
            if ($old) {
                $id=(int)$old['inventory_id'];
                execute_sql('UPDATE inventory SET on_hand=?,capacity=?,reorder_point=?,reserve_level=? WHERE inventory_id=?',[decimal_value($stock),$capacityValue,decimal_value($reorder),decimal_value($reserve),$id]);
            } else $id=insert_id('INSERT INTO inventory(location_id,ingredient_id,on_hand,capacity,reorder_point,reserve_level) VALUES(?,?,?,?,?,?)',[$location,$ingredient,decimal_value($stock),$capacityValue,decimal_value($reorder),decimal_value($reserve)]);
            movement($id,$delta,$old?'ADJUSTMENT':'OPENING',$time);
            ensure_request($id,$time);
        } else throw new BusinessError('Unknown maintenance operation.');
        return ['id'=>$id];
    },$scope);
}
