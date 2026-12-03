<?php
declare(strict_types=1);
require_once __DIR__.'/../sim/engine.php';
$database=database_config()['name'];
if (!str_ends_with($database,'_test')) throw new RuntimeException('Use an isolated DB_NAME ending in _test.');
$server=connect_database(false);
$server->exec("DROP DATABASE IF EXISTS `$database`"); $server->exec("CREATE DATABASE `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
install_schema(db());
function sim_check(bool $ok,string $message): void { if (!$ok) throw new RuntimeException('FAIL: '.$message); echo 'PASS: '.$message."\n"; }
function sim_reject(callable $call,string $message): void { try { $call(); } catch (Throwable $e) { sim_check(true,$message); return; } throw new RuntimeException('FAIL: '.$message); }
$config=require __DIR__.'/../sim/config.php'; $config['orders']=120;
$t0=$config['start_time'];
sim_check(business_time('2026-01-01 08:00:00')==='2026-01-01 08:00:00.000' && business_time('2026-01-01 08:00:00.123')==='2026-01-01 08:00:00.123','trusted clock accepts seconds and exact milliseconds');
sim_reject(fn()=>business_time('2026-02-30 08:00:00'),'invalid virtual dates are rejected');
$queue=new SimQueue(); $queue->setExtractFlags(SplPriorityQueue::EXTR_DATA);
$queue->insert('arrival',[1,2,0]); $queue->insert('dispatch',[1,1,1]); $queue->insert('receipt-a',[1,0,2]); $queue->insert('receipt-b',[1,0,3]);
$order=[]; while (!$queue->isEmpty()) $order[]=$queue->extract();
sim_check($order===['receipt-a','receipt-b','dispatch','arrival'],'equal-time events have stable receipt, dispatch, arrival ordering');
$r1=new SimRandom(42); $r2=new SimRandom(42); $equal=true;
for ($i=0;$i<100;$i++) if ($r1->uniform()!==$r2->uniform()) $equal=false;
sim_check($equal,'local random streams repeat independently with the same seed');
$next=sim_next_arrival(sim_milliseconds('2026-01-01 22:00:00'),new SimRandom(42),$config);
sim_check($next>sim_milliseconds('2026-01-02 07:30:00') && $next<sim_milliseconds('2026-01-02 22:00:00'),'next-day arrivals retain an exponential opening wait');
business_transaction(function() use ($t0): void {
    execute_sql("INSERT INTO location(location_id,name,location_type,grid_x,grid_y,address) VALUES(1,'Sim shop','STORE',0,0,'test'),(2,'Sim center','CENTER',80,0,'test')");
    execute_sql('INSERT INTO store(store_id,location_id) VALUES(1,1)');
    execute_sql("INSERT INTO category(category_id,name) VALUES(1,'Test category')");
    execute_sql("INSERT INTO ingredient(ingredient_id,name,unit) VALUES(1,'Test ingredient','g')");
    execute_sql("INSERT INTO drink(drink_id,category_id,name,description) VALUES(1,1,'Tea A','test'),(2,1,'Tea B','test')");
    execute_sql('INSERT INTO recipe(drink_id,ingredient_id,amount) VALUES(1,1,100),(2,1,100)');
    execute_sql('INSERT INTO store_menu(store_id,drink_id,current_price) VALUES(1,1,12.50),(1,2,15.00)');
    execute_sql("INSERT INTO employee(employee_id,store_id,name,login_name,password_hash,role) VALUES(1,1,'Maker','sim-maker',?,'admin')",[password_hash('test-password',PASSWORD_DEFAULT)]);
    execute_sql('INSERT INTO employee_category(employee_id,category_id) VALUES(1,1)');
    execute_sql("INSERT INTO customer(customer_id,name,phone,password_hash) VALUES(1,'Customer A','13200000000',?),(2,'Customer B','18600000000',?)",[password_hash('00000000',PASSWORD_DEFAULT),password_hash('00000000',PASSWORD_DEFAULT)]);
    execute_sql('INSERT INTO inventory(inventory_id,location_id,ingredient_id,on_hand,capacity,reorder_point,reserve_level) VALUES(1,1,1,400,1000,250,800),(2,2,1,1,NULL,0,0)');
    movement(1,400000,'OPENING',$t0); movement(2,1000,'OPENING',$t0);
});
sim_reject(fn()=>place_order(1,['store_id'=>1,'items'=>[['drink_id'=>1,'quantity'=>1]]],'invalid'),'invalid order timestamp rolls back before writing history');
sim_check((int)row('SELECT COUNT(*) AS n FROM sales_order')['n']===0 && row('SELECT on_hand FROM inventory WHERE inventory_id=1')['on_hand']==='400.000','failed timestamp leaves stock and orders untouched');
$context=sim_preflight($config);
$log=__DIR__.'/../tmp/sim-rejections-'.bin2hex(random_bytes(5)).'.jsonl';
try {
    $simulation=new OfflineSimulation($config,$context,$log); $result=$simulation->run(); unset($simulation);
    sim_check($result['successful_orders']===120 && $result['rejected_orders']>0 && $result['attempted_orders']===120+$result['rejected_orders'],'target counts successful orders, while shortage rejections remain outside the database');
    sim_check($result['center_adjustments']>0 && $result['dispatched_transfers']>0 && $result['received_transfers']===$result['dispatched_transfers'],'low source stock is replenished and every dispatched transfer is drained');
    $validation=sim_validate($config);
    sim_check($validation['passed'],'virtual chronology, business hours, consumption, transfer effects, balances and foreign keys pass validation');
    sim_check(!$validation['course_scale_passed'],'small verification fixtures are not reported as meeting course scale');
    sim_check((int)row("SELECT COUNT(*) AS n FROM inventory_movement WHERE movement_type='ADJUSTMENT' AND occurred_at>='2026-01-01' AND occurred_at<'2026-02-01'")['n']>0,'center replenishment uses virtual rather than wall-clock time');
    sim_check(count(file($log,FILE_IGNORE_NEW_LINES))===$result['rejected_orders'],'each rejected arrival has an external reproducible record');
    sim_check((int)row('SELECT COUNT(*) AS n FROM (SELECT order_id,SUM(quantity) cups,COUNT(*) line_count,COUNT(DISTINCT drink_id) drinks FROM order_item GROUP BY order_id) x WHERE cups<1 OR cups>10 OR line_count<>drinks')['n']===0,'carts contain one to ten cups and distinct drink lines');
    sim_reject(fn()=>sim_preflight($config),'a populated simulation cannot silently run again');
} finally { if (is_file($log)) unlink($log); }
echo 'Simulation checks completed in '.$database.".\n";
