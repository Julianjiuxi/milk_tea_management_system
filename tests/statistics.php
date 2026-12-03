<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/scripts/cli.php';
require_once __DIR__.'/../backend/lib/queries.php';
$database=database_config()['name'];
if (!str_ends_with($database,'_test')) throw new RuntimeException('Use an isolated DB_NAME ending in _test.');
$server=connect_database(false);
$server->exec("DROP DATABASE IF EXISTS `$database`");
$server->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
install_schema(db());
function stats_check(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$message);
    echo 'PASS: '.$message."\n";
}
$password=password_hash('test-password',PASSWORD_DEFAULT);
business_transaction(function() use ($password): void {
    execute_sql("INSERT INTO location(location_id,name,location_type,grid_x,grid_y,address) VALUES
        (1,'Statistics shop','STORE',0,0,'test'),(2,'Statistics center','CENTER',1,0,'test')");
    execute_sql('INSERT INTO store(store_id,location_id) VALUES(1,1)');
    execute_sql("INSERT INTO category(category_id,name) VALUES(1,'Tea')");
    execute_sql("INSERT INTO ingredient(ingredient_id,name,unit) VALUES(1,'Milk','ml')");
    execute_sql("INSERT INTO drink(drink_id,category_id,name) VALUES(1,1,'Milk Tea'),(2,1,'Black Tea')");
    execute_sql('INSERT INTO recipe VALUES(1,1,1),(2,1,1)');
    execute_sql('INSERT INTO store_menu VALUES(1,1,10.25,1),(1,2,5,1)');
    execute_sql("INSERT INTO employee(employee_id,store_id,name,login_name,password_hash,role) VALUES(1,1,'Test admin','test-admin',?,'admin')",[$password]);
    execute_sql('INSERT INTO employee_category VALUES(1,1)');
    execute_sql("INSERT INTO customer(customer_id,name,phone,password_hash) VALUES(1,'Test customer','12345678901',?)",[$password]);
    execute_sql('INSERT INTO inventory(inventory_id,location_id,ingredient_id,on_hand,capacity,reorder_point,reserve_level) VALUES(1,1,1,126.875,1000,10,80),(2,2,1,953,NULL,0,0)');
    execute_sql("INSERT INTO sales_order(order_id,customer_id,store_id,ordered_at) VALUES
        (1,1,1,'2026-01-01 00:00:00.000'),(2,1,1,'2026-01-02 23:59:59.999'),(3,1,1,'2026-01-03 00:00:00.000')");
    execute_sql('INSERT INTO order_item(order_item_id,order_id,drink_id,maker_employee_id,quantity,unit_price) VALUES(1,1,1,1,2,10.25),(2,1,2,1,1,5),(3,2,1,1,1,10.25),(4,3,1,1,9,10.25)');
    execute_sql("INSERT INTO replenishment_request(request_id,inventory_id,requested_quantity,created_at,status) VALUES(1,1,100,'2026-01-01 00:00:00','PARTIAL')");
    execute_sql("INSERT INTO transfer(transfer_id,source_location_id,destination_location_id,dispatched_at,received_at,status) VALUES
        (1,2,1,'2026-01-01 08:00:00','2026-01-01 08:10:00','RECEIVED'),
        (2,2,1,'2026-01-02 09:00:00','2026-01-02 09:20:00','RECEIVED'),
        (3,2,1,'2026-01-02 10:00:00','2026-01-02 10:40:00','RECEIVED'),
        (4,2,1,'2026-01-03 00:00:00','2026-01-03 00:10:00','RECEIVED'),
        (5,2,1,'2026-01-02 11:00:00',NULL,'IN_TRANSIT')");
    execute_sql('INSERT INTO transfer_item(transfer_item_id,transfer_id,request_id,quantity) VALUES(1,1,1,4),(2,1,1,6),(3,2,1,10),(4,3,1,10),(5,4,1,10),(6,5,1,7)');
    movement(1,100000,'OPENING','2025-12-31 08:00:00');
    movement(2,1000000,'OPENING','2025-12-31 08:00:00');
    execute_sql("INSERT INTO inventory_movement(inventory_id,order_item_id,quantity_delta,movement_type,occurred_at)
        SELECT 1,i.order_item_id,-i.quantity,'CONSUMPTION',o.ordered_at FROM order_item i JOIN sales_order o ON o.order_id=i.order_id");
    execute_sql("INSERT INTO inventory_movement(inventory_id,transfer_item_id,quantity_delta,movement_type,occurred_at)
        SELECT 2,i.transfer_item_id,-i.quantity,'DISPATCH',t.dispatched_at FROM transfer_item i JOIN transfer t ON t.transfer_id=i.transfer_id");
    execute_sql("INSERT INTO inventory_movement(inventory_id,transfer_item_id,quantity_delta,movement_type,occurred_at)
        SELECT 1,i.transfer_item_id,i.quantity,'RECEIPT',t.received_at FROM transfer_item i JOIN transfer t ON t.transfer_id=i.transfer_id WHERE t.status='RECEIVED'");
    movement(1,-125,'ADJUSTMENT','2026-01-02 12:00:00');
});
$data=statistics_data('2026-01-01','2026-01-02');
stats_check($data['summary']['orders']===2 && $data['summary']['cups']===4,'orders are counted once despite multiple lines; final millisecond is included and next midnight excluded');
stats_check($data['summary']['revenue']==='35.75' && $data['summary']['average_order_value']==='17.88','revenue uses transaction prices and average order value uses order count');
stats_check($data['summary']['first_order_date']==='2026-01-01' && $data['summary']['last_order_date']==='2026-01-02','coverage describes actual orders in the requested window');
$stock=$data['inventory'][0];
stats_check($stock['opening_balance']==='100.000' && $stock['on_hand']==='126.875' && $stock['in_transit']==='7.000','historical opening, current stock and current incoming quantities remain separate');
$flows=array_values(array_filter($data['movements'],fn($r)=>(int)$r['location_id']===1));
stats_check(array_sum(array_column($flows,'consumption'))===4.0 && array_sum(array_column($flows,'receipt'))===30.0 && array_sum(array_column($flows,'adjustment'))===-0.125,'consumption, receipts and signed adjustments are preserved separately');
stats_check((float)$stock['opening_balance']+array_sum(array_column($flows,'delta'))===125.875,'historical closing balance excludes movements after the end date');
stats_check(count($data['transfers'])===2 && (int)$data['transfers'][0]['transfer_count']===1 && (float)$data['transfers'][0]['quantity']===10.0,'multiple lines for one ingredient count as one received batch');
stats_check(array_sum(array_column($data['transfers'],'transfer_count'))===3 && (float)array_sum(array_column($data['transfers'],'total_minutes'))===70.0,'weighted transit time retains 70 minutes over three batches and excludes in-transit/later receipts');
stats_check(statistics_data('2026-01-02','2026-01-01')===$data,'reversed dates normalize consistently');
$single=statistics_data('2026-01-02','2026-01-02');
stats_check($single['summary']['orders']===1 && $single['inventory'][0]['opening_balance']==='107.000','single-day selection carries forward all earlier movements');
$empty=statistics_data('2027-01-01','2027-01-02');
stats_check($empty['summary']['orders']===0 && $empty['summary']['average_order_value']===null && !$empty['sales'] && !$empty['transfers'],'empty periods have zero counts and no invented average');
foreach(['2026-02-29','2026-13-40','2026-1-1'] as $date) {
    try { statistics_data($date); throw new RuntimeException('Invalid date accepted.'); }
    catch(BusinessError $e) { stats_check($e->getCode()===400,'invalid date rejected: '.$date); }
}
stats_check(count(rows("SELECT v.inventory_id FROM inventory v LEFT JOIN inventory_movement m ON m.inventory_id=v.inventory_id GROUP BY v.inventory_id,v.on_hand HAVING v.on_hand<>SUM(m.quantity_delta)"))===0,'test fixture ledger balances reconcile');
echo 'Statistics checks completed in '.$database.".\n";
