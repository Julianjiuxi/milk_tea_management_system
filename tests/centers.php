<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/scripts/cli.php';
require_once __DIR__.'/../backend/lib/initialization.php';
require_once __DIR__.'/../backend/lib/schema_migrations.php';
require_once __DIR__.'/../backend/lib/queries.php';
$config=database_config();
if (!str_ends_with($config['name'],'_test')) throw new RuntimeException('Use a dedicated _test database.');
$server=connect_database(false);
$server->exec("DROP DATABASE IF EXISTS `{$config['name']}`");
$server->exec("CREATE DATABASE `{$config['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
install_schema(db());
function center_check(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$message);
    echo 'PASS: '.$message."\n";
}
function center_reject(callable $fn,string $message): void {
    try {$fn();} catch (BusinessError $e) {center_check(true,$message);return;}
    center_check(false,$message);
}
function center_body(int $location): array {
    $items=[];
    foreach (rows('SELECT * FROM inventory WHERE location_id=? ORDER BY ingredient_id',[$location]) as $inv) {
        $values=array_intersect_key($inv,array_flip(['on_hand','reorder_point','reserve_level']));
        $items[]=['ingredient_id'=>(int)$inv['ingredient_id'],'expected'=>$values]+$values;
    }
    return ['kind'=>'center_inventory','location_id'=>$location,'items'=>$items];
}

// Reproduce the existing NOT NULL schema with one stocked ingredient and 24 missing.
execute_sql('ALTER TABLE inventory DROP CONSTRAINT ck_inventory_levels, MODIFY capacity DECIMAL(12,3) NOT NULL,
    ADD CONSTRAINT ck_inventory_levels CHECK(on_hand>=0 AND on_hand<=capacity AND 0<=reorder_point AND reorder_point<=reserve_level AND reserve_level<=capacity)');
$catalog=read_menu_template(__DIR__.'/../docs/menu-template.md');
foreach ($catalog['ingredients'] as $i) execute_sql('INSERT INTO ingredient(name,unit) VALUES(?,?)',[$i['name'],$i['unit']]);
$center=insert_id("INSERT INTO location(name,location_type,grid_x,grid_y,address) VALUES('Test transfer center','CENTER',12,15,'Test only')");
$firstIngredient=(int)row('SELECT ingredient_id FROM ingredient ORDER BY ingredient_id LIMIT 1')['ingredient_id'];
$oldInventory=insert_id('INSERT INTO inventory(location_id,ingredient_id,on_hand,capacity,reorder_point,reserve_level) VALUES(?,?,1234,10000,10,20)',[$center,$firstIngredient]);
movement($oldInventory,1234000,'OPENING',business_time());
$oldMovements=rows('SELECT * FROM inventory_movement ORDER BY movement_id');
$plan=migrate_center_inventory();
center_check($plan['alter_capacity_column'] && $plan['missing_center_ingredient_rows']===24 && row("SHOW COLUMNS FROM inventory LIKE 'capacity'")['Null']==='NO','migration preview identifies the old schema without modifying it');
$migration=migrate_center_inventory(true);
center_check(row("SHOW COLUMNS FROM inventory LIKE 'capacity'")['Null']==='YES' && $migration['created_rows']===24 && is_file($migration['backup']),'migration upgrades capacity and backs up the prior center inventory');
center_check(row('SELECT on_hand,capacity FROM inventory WHERE inventory_id=?',[$oldInventory])===['on_hand'=>'1234.000','capacity'=>null] && $oldMovements===rows('SELECT * FROM inventory_movement ORDER BY movement_id'),'upgrade preserves real stock, IDs and historical movements');
center_check((int)row('SELECT COUNT(*) n FROM inventory WHERE location_id=?',[$center])['n']===25,'existing center receives all 25 ingredient rows');
$repeat=migrate_center_inventory(true);
center_check(!$repeat['alter_capacity_column'] && !$repeat['missing_center_ingredient_rows'] && !isset($repeat['backup']),'migration is idempotent');
$another=save_maintenance(['kind'=>'location','name'=>'Another center','location_type'=>'CENTER','grid_x'=>1,'grid_y'=>2,'address'=>'Test only'],0)['id'];
center_check((int)row('SELECT COUNT(*) n FROM inventory WHERE location_id=? AND on_hand=0 AND capacity IS NULL',[$another])['n']===25,'new centers automatically get zero-stock unlimited rows for every ingredient');
$storeLocation=save_maintenance(['kind'=>'location','name'=>'Test store','location_type'=>'STORE','grid_x'=>1,'grid_y'=>0,'address'=>'Test only'],0)['id'];
$storeId=(int)row('SELECT store_id FROM store WHERE location_id=?',[$storeLocation])['store_id'];
run_data_initialization();
center_check(row('SELECT on_hand FROM inventory WHERE inventory_id=?',[$oldInventory])['on_hand']==='1234.000','menu reinitialization does not reset center stock');
$data=catalog_data(true);
center_check(count($data['stores'])===1 && count(array_filter($data['locations'],fn($l)=>$l['location_type']==='CENTER'))===2,'store selector remains limited to stores while administrator locations include centers');

$body=center_body($center);$body['items'][0]['on_hand']='12345';$body['items'][0]['reorder_point']='0';$body['items'][0]['reserve_level']='10000';
$body['items'][1]['on_hand']='6789';
$saved=save_maintenance($body,0);
center_check($saved['updated']===2 && row('SELECT capacity,on_hand FROM inventory WHERE inventory_id=?',[$oldInventory])===['capacity'=>null,'on_hand'=>'12345.000'],'batch editor saves multiple ingredients above the old capacity');
center_check(initialization_ledger_differences()===[],'batch stock changes reconcile with movements');
$count=(int)row('SELECT COUNT(*) n FROM inventory_movement')['n'];
center_check(save_maintenance(center_body($center),0)['updated']===0 && (int)row('SELECT COUNT(*) n FROM inventory_movement')['n']===$count,'unchanged batch save creates no movement');
$invalid=center_body($center);$invalid['items'][0]['on_hand']='22345';$invalid['items'][1]['reserve_level']='1';$invalid['items'][1]['reorder_point']='2';
center_reject(fn()=>save_maintenance($invalid,0),'invalid threshold rejects the entire batch');
center_check(row('SELECT on_hand FROM inventory WHERE inventory_id=?',[$oldInventory])['on_hand']==='12345.000','failed batch leaves earlier rows unchanged');
$stale=center_body($center);$stale['items'][0]['on_hand']='99999';
$storeInv=row('SELECT * FROM inventory WHERE location_id=? AND ingredient_id=?',[$storeLocation,$firstIngredient]);
save_maintenance(['kind'=>'inventory','location_id'=>$storeLocation,'ingredient_id'=>$firstIngredient,'capacity'=>$storeInv['capacity'],'reserve_level'=>$storeInv['reserve_level'],'reorder_point'=>$storeInv['reorder_point'],'adjustment'=>'-'.$storeInv['on_hand']],0);
$request=row("SELECT * FROM replenishment_request WHERE inventory_id=? AND status='OPEN'",[$storeInv['inventory_id']]);
$dispatch=dispatch_transfer(['source_location_id'=>$center,'destination_location_id'=>$storeLocation,'items'=>[['request_id'=>$request['request_id'],'quantity'=>'500']]]);
center_reject(fn()=>save_maintenance($stale,0),'stale batch cannot overwrite stock consumed by a concurrent dispatch');
center_check(row('SELECT on_hand FROM inventory WHERE inventory_id=?',[$oldInventory])['on_hand']==='11845.000','stale edit preserves post-dispatch stock');
$requestData=transfers_data();
$found=array_values(array_filter($requestData['requests'],fn($r)=>(int)$r['request_id']===(int)$request['request_id']))[0];
center_check(count(array_filter($found['candidates'],fn($c)=>(int)$c['location_id']===$center))===1,'stocked center appears among eligible transfer sources');
center_reject(fn()=>dispatch_transfer(['source_location_id'=>$center,'destination_location_id'=>$storeLocation,'items'=>[['request_id'=>$request['request_id'],'quantity'=>'2000']]]),'unlimited capacity still enforces finite transferable stock and reserve');
receive_transfer($dispatch['transfer_id']);

// A center can receive much more than its old capacity, and still uses real receipts.
save_maintenance(['kind'=>'inventory','location_id'=>$center,'ingredient_id'=>$firstIngredient,'reorder_point'=>'100000','reserve_level'=>'200000','adjustment'=>'0'],0);
$centerRequest=row("SELECT * FROM replenishment_request WHERE inventory_id=? AND status IN ('OPEN','PARTIAL')",[$oldInventory]);
save_maintenance(['kind'=>'inventory','location_id'=>$storeLocation,'ingredient_id'=>$firstIngredient,'capacity'=>'1000000','reorder_point'=>'0','reserve_level'=>'0','adjustment'=>'400000'],0);
$incoming=dispatch_transfer(['source_location_id'=>$storeLocation,'destination_location_id'=>$center,'items'=>[['request_id'=>$centerRequest['request_id'],'quantity'=>'150000']]])['transfer_id'];
receive_transfer($incoming);
center_check(row('SELECT on_hand,capacity FROM inventory WHERE inventory_id=?',[$oldInventory])===['on_hand'=>'161845.000','capacity'=>null],'center dispatch reservation and receipt bypass capacity caps without bypassing bookkeeping');
center_check(initialization_ledger_differences()===[],'all dispatch and receipt balances reconcile');
center_reject(fn()=>save_maintenance(['kind'=>'inventory','location_id'=>$storeLocation,'ingredient_id'=>$firstIngredient,'capacity'=>null,'reorder_point'=>'0','reserve_level'=>'0'],0),'stores still require an explicit finite capacity');
$wrong=center_body($center);$wrong['location_id']=$storeLocation;
center_reject(fn()=>save_maintenance($wrong,0),'center batch endpoint cannot change store inventory');
$dup=center_body($center);$dup['items'][]=$dup['items'][0];
center_reject(fn()=>save_maintenance($dup,0),'duplicate ingredients are rejected');
$negative=center_body($center);$negative['items'][0]['on_hand']='-1';
center_reject(fn()=>save_maintenance($negative,0),'negative stock is rejected');
$extra=save_maintenance(['kind'=>'ingredient','name'=>'Test extra ingredient','unit'=>'g'],0)['id'];
center_check((int)row('SELECT COUNT(*) n FROM inventory WHERE ingredient_id=? AND capacity IS NULL',[$extra])['n']===2,'new ingredients automatically appear in every center');
save_maintenance(['kind'=>'employee','store_id'=>$storeId,'name'=>'Test admin','login_name'=>'test-admin','password'=>'test-password','role'=>'admin','category_ids'=>[]],0);
echo "Center checks completed in {$config['name']}.\n";
