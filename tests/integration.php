<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/scripts/cli.php';
$config=database_config();
if (!str_ends_with($config['name'],'_test')) { fwrite(STDERR,"Use a dedicated DB_NAME ending in _test.\n"); exit(1); }
$server=connect_database(false);
$server->exec("DROP DATABASE IF EXISTS `{$config['name']}`");
$server->exec("CREATE DATABASE `{$config['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
install_schema(db());
function check(bool $condition,string $message): void {
    if (!$condition) throw new RuntimeException('FAIL: '.$message);
    echo 'PASS: '.$message."\n";
}
function rejects(callable $action,string $message): void {
    try { $action(); } catch (BusinessError|PDOException $e) { check(true,$message); return; }
    check(false,$message);
}
function quantity(int $id): string { return require_record('inventory','inventory_id',$id)['on_hand']; }
check(count(rows('SHOW TABLES'))===17,'17 relational tables match the ER');
check((int)row('SELECT COUNT(*) n FROM drink')['n']===0,'schema imports without demo data');
$store=save_maintenance(['kind'=>'location','name'=>'Test shop','address'=>'Test only','location_type'=>'STORE','grid_x'=>0,'grid_y'=>0],0)['id'];
$storeId=(int)row('SELECT store_id FROM store WHERE location_id=?',[$store])['store_id'];
$center=save_maintenance(['kind'=>'location','name'=>'Test center','address'=>'Test only','location_type'=>'CENTER','grid_x'=>1,'grid_y'=>0],0)['id'];
$category=save_maintenance(['kind'=>'category','name'=>'Test tea'],0)['id'];
$ingredient=save_maintenance(['kind'=>'ingredient','name'=>'Test milk','unit'=>'L'],0)['id'];
$inventory=save_maintenance(['kind'=>'inventory','location_id'=>$store,'ingredient_id'=>$ingredient,'on_hand'=>'1.000','capacity'=>'10','reserve_level'=>'1','reorder_point'=>'0.5'],0)['id'];
$origin=save_maintenance(['kind'=>'inventory','location_id'=>$center,'ingredient_id'=>$ingredient,'on_hand'=>'10','capacity'=>'20','reserve_level'=>'2','reorder_point'=>'1'],0)['id'];
$customer=insert_id('INSERT INTO customer(name,phone,password_hash) VALUES(?,?,?)',['Test customer','12345678901',password_hash('test-password',PASSWORD_DEFAULT)]);
$other=insert_id('INSERT INTO customer(name,phone,password_hash) VALUES(?,?,?)',['Other customer','12345678902',password_hash('test-password',PASSWORD_DEFAULT)]);
$admin=save_maintenance(['kind'=>'employee','store_id'=>$storeId,'name'=>'Test admin','login_name'=>'test-admin','role'=>'admin','password'=>'test-password','category_ids'=>[$category]],0)['id'];
$drinkInput=['kind'=>'drink','store_id'=>$storeId,'category_id'=>$category,'name'=>'Test tea A','description'=>'','price'=>'12.50','is_available'=>true,'recipe'=>[['ingredient_id'=>$ingredient,'amount'=>'0.400']]];
$drinkA=save_maintenance($drinkInput,$admin)['id'];
$drinkInput['name']='Test tea B';
$drinkB=save_maintenance($drinkInput,$admin)['id'];
$before=count(rows('SELECT * FROM inventory_movement'));
rejects(fn()=>place_order($customer,['store_id'=>$storeId,'items'=>[['drink_id'=>$drinkA,'quantity'=>2],['drink_id'=>$drinkB,'quantity'=>1]]]),'combined cart shortage rejects the whole order');
check(quantity($inventory)==='1.000' && count(rows('SELECT * FROM sales_order'))===0 && count(rows('SELECT * FROM inventory_movement'))===$before,'rejected order leaves no stock, order or movement changes');
$result=place_order($customer,['store_id'=>$storeId,'items'=>[['drink_id'=>$drinkA,'quantity'=>1],['drink_id'=>$drinkB,'quantity'=>1]]]);
check(quantity($inventory)==='0.200' && count(rows("SELECT * FROM inventory_movement WHERE movement_type='CONSUMPTION'"))===2,'successful order consumes aggregate ingredients and writes item movements');
$item=row('SELECT * FROM order_item WHERE order_id=? LIMIT 1',[$result['order_id']]);
check($item['unit_price']==='12.50' && (int)$item['maker_employee_id']===$admin,'server selects the eligible maker and transaction price');
$request=row('SELECT * FROM replenishment_request WHERE inventory_id=?',[$inventory]);
check($request['requested_quantity']==='0.800' && $request['status']==='OPEN','low stock creates one request to the reserve level');
rejects(fn()=>execute_sql('INSERT INTO replenishment_request(inventory_id,requested_quantity,created_at) VALUES(?,0.1,NOW())',[$inventory]),'unique generated key rejects a second active request');
$dispatch=['source_location_id'=>$center,'destination_location_id'=>$store,'expected_arrival_at'=>'2099-01-01 08:00:00','items'=>[['request_id'=>$request['request_id'],'quantity'=>'0.500']]];
$transfer=dispatch_transfer($dispatch)['transfer_id'];
check(quantity($origin)==='9.500' && quantity($inventory)==='0.200','dispatch deducts source immediately without crediting destination');
rejects(fn()=>save_maintenance(['kind'=>'inventory','location_id'=>$store,'ingredient_id'=>$ingredient,'capacity'=>'0.6','reserve_level'=>'0.5','reorder_point'=>'0.1'],$admin),'capacity changes account for goods already in transit');
rejects(fn()=>dispatch_transfer($dispatch),'duplicate allocation cannot exceed unassigned demand');
rejects(fn()=>cancel_request((int)$request['request_id']),'cannot cancel a request with goods in transit');
check(row('SELECT status FROM replenishment_request WHERE request_id=?',[$request['request_id']])['status']==='PARTIAL','in-transit request stays active');
receive_transfer($transfer);
check(quantity($inventory)==='0.700','early receipt before ETA is allowed');
rejects(fn()=>receive_transfer($transfer),'duplicate receipt rejected');
check(quantity($inventory)==='0.700','duplicate receipt creates no stock');
$dispatch['items'][0]['quantity']='0.300';
save_maintenance(['kind'=>'inventory','location_id'=>$center,'ingredient_id'=>$ingredient,'capacity'=>'20','reserve_level'=>'2','reorder_point'=>'1','adjustment'=>'-7.400'],$admin);
rejects(fn()=>dispatch_transfer($dispatch),'a center must retain its reserve level just like a store');
check(quantity($origin)==='2.100','rejected dispatch preserves source stock');
save_maintenance(['kind'=>'inventory','location_id'=>$center,'ingredient_id'=>$ingredient,'capacity'=>'20','reserve_level'=>'2','reorder_point'=>'1','adjustment'=>'7.400'],$admin);
$second=dispatch_transfer($dispatch)['transfer_id']; receive_transfer($second);
check(row('SELECT status FROM replenishment_request WHERE request_id=?',[$request['request_id']])['status']==='FULFILLED','request fulfilled only after all requested goods arrive');
$drinkInput['id']=$drinkA; $drinkInput['name']='Test tea A'; $drinkInput['price']='18.00'; $drinkInput['recipe'][0]['amount']='0.200';
save_maintenance($drinkInput,$admin);
check(row('SELECT unit_price FROM order_item WHERE order_item_id=?',[$item['order_item_id']])['unit_price']==='12.50','menu changes preserve historical unit price');
check(row('SELECT quantity_delta FROM inventory_movement WHERE order_item_id=?',[$item['order_item_id']])['quantity_delta']==='-0.400','recipe changes preserve historical consumption');
rejects(fn()=>save_maintenance(['kind'=>'inventory','location_id'=>$store,'ingredient_id'=>$ingredient,'capacity'=>'10','reserve_level'=>'1','reorder_point'=>'2'],$admin),'invalid threshold ordering rejected');
rejects(fn()=>execute_sql("INSERT INTO replenishment_request(inventory_id,requested_quantity,created_at) VALUES(?,0,NOW())",[$inventory]),'database checks enforce positive request quantity');
$balance=rows('SELECT v.inventory_id,v.on_hand,COALESCE(SUM(m.quantity_delta),0) AS balance FROM inventory v LEFT JOIN inventory_movement m ON m.inventory_id=v.inventory_id GROUP BY v.inventory_id,v.on_hand');
check(count(array_filter($balance,fn($v)=>fixed_units($v['on_hand'])!==fixed_units($v['balance'])))===0,'all stock balances reconcile with movements');
require_once __DIR__.'/../backend/lib/queries.php';
check(orders_data($other)['orders']===[],'customer order query is scoped to the current account');
echo "Integration checks completed. Test fixtures exist only in {$config['name']}.\n";
