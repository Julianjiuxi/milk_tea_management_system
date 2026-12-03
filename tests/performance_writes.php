<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/lib/business.php';
require_once __DIR__.'/../sim/database.php';
$options=getopt('',['output:','samples:','phase:']);$samples=(int)($options['samples']??20);
if(!str_contains(database_config()['name'],'_sim_')||!str_ends_with(database_config()['name'],'_test')||!isset($options['output'])||$samples<3||$samples>100)throw new RuntimeException('Use a disposable generated _sim_*_test copy and --output=FILE [--samples=20].');
function write_summary(array $v):array{$s=$v;sort($s);$n=count($s);return ['samples_ms'=>$v,'median_ms'=>($s[intdiv($n-1,2)]+$s[intdiv($n,2)])/2,'p95_ms'=>$s[(int)ceil($n*.95)-1],'max_ms'=>max($s)];}
function timed_sql(string $sql,array $args,bool $select=false):array{
    $start=microtime(true);db()->beginTransaction();
    try{$result=$select?rows($sql,$args):insert_id($sql,$args);db()->commit();}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    return [(microtime(true)-$start)*1000,$result];
}
$before=sim_fingerprints();$report=['database'=>database_config()['name'],'phase'=>$options['phase']??'unknown','samples'=>$samples,'semantics'=>'Single-row SQL with valid FK/CHECK constraints; INSERT/DELETE include COMMIT. Fixture graph is removed in reverse FK order. Business workflows are measured separately.','tables'=>[]];
$values=[];$time='2026-12-01 08:00:00.000';$source=(int)row('SELECT location_id FROM location ORDER BY location_id LIMIT 1')['location_id'];
for($n=0;$n<$samples;$n++){
    $tag='PERF_'.bin2hex(random_bytes(6));$ids=[];$fixtures=[];
    $insert=function(string $table,string $columns,array $args,string $pk)use(&$ids,&$values,&$fixtures){
        [$ms,$id]=timed_sql("INSERT INTO `$table` ($columns) VALUES (".implode(',',array_fill(0,count($args),'?')).')',$args);
        $ids[$table]=$id;$values[$table]['insert'][]=$ms;
        $keys=explode(',',$pk);$predicate=implode(' AND ',array_map(fn($k)=>"$k=?",$keys));
        $keyValues=count($keys)===1?[$id]:array_slice($args,0,count($keys));
        [$read,$result]=timed_sql("SELECT * FROM `$table` WHERE $predicate",$keyValues,true);
        if(count($result)!==1)throw new RuntimeException('Point lookup failed: '.$table);
        $values[$table]['select'][]=$read;$fixtures[]=[$table,$predicate,$keyValues];
    };
    $insert('customer','name,phone,password_hash',[$tag,'P'.substr($tag,5),str_repeat('x',60)],'customer_id');
    $insert('location','name,location_type,grid_x,grid_y,address',[$tag,'STORE',0,0,'Benchmark fixture'],'location_id');
    $insert('store','location_id',[$ids['location']],'store_id');
    $insert('category','name',[$tag],'category_id');
    $insert('drink','category_id,name,description',[$ids['category'],$tag,'Benchmark fixture'],'drink_id');
    $insert('employee','store_id,name,login_name,password_hash,role',[$ids['store'],$tag,$tag,str_repeat('x',60),'staff'],'employee_id');
    $insert('employee_category','employee_id,category_id',[$ids['employee'],$ids['category']],'employee_id,category_id');
    $insert('ingredient','name,unit',[$tag,'g'],'ingredient_id');
    $insert('recipe','drink_id,ingredient_id,amount',[$ids['drink'],$ids['ingredient'],'1.000'],'drink_id,ingredient_id');
    $insert('store_menu','store_id,drink_id,current_price,is_available',[$ids['store'],$ids['drink'],'10.00',1],'store_id,drink_id');
    $insert('inventory','location_id,ingredient_id,on_hand,capacity,reorder_point,reserve_level',[$ids['location'],$ids['ingredient'],'1.000','10.000','0.000','0.000'],'inventory_id');
    $insert('sales_order','customer_id,store_id,ordered_at',[$ids['customer'],$ids['store'],$time],'order_id');
    $insert('order_item','order_id,drink_id,maker_employee_id,quantity,unit_price',[$ids['sales_order'],$ids['drink'],$ids['employee'],1,'10.00'],'order_item_id');
    $insert('replenishment_request','inventory_id,requested_quantity,created_at,status',[$ids['inventory'],'1.000',$time,'FULFILLED'],'request_id');
    $insert('transfer','source_location_id,destination_location_id,dispatched_at,received_at,status',[$source,$ids['location'],$time,$time,'RECEIVED'],'transfer_id');
    $insert('transfer_item','transfer_id,request_id,quantity',[$ids['transfer'],$ids['replenishment_request'],'1.000'],'transfer_item_id');
    $insert('inventory_movement','inventory_id,quantity_delta,movement_type,occurred_at',[$ids['inventory'],'1.000','OPENING',$time],'movement_id');
    foreach(array_reverse($fixtures) as [$table,$predicate,$args]){
        [$ms]=timed_sql("DELETE FROM `$table` WHERE $predicate",$args);$values[$table]['delete'][]=$ms;
        if(row("SELECT 1 n FROM `$table` WHERE $predicate",$args))throw new RuntimeException('Delete did not remove fixture.');
    }
}
foreach($values as $table=>$operations)foreach($operations as $op=>$times)$report['tables'][$table][$op]=write_summary($times);
$report['all_business_rows_unchanged']=sim_fingerprints()===$before;
$report['thresholds_passed']=true;
foreach($report['tables'] as $operations)foreach($operations as $op=>$stats)if($stats['max_ms']>=($op==='insert'?1000:2000))$report['thresholds_passed']=false;
file_put_contents($options['output'],json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
echo json_encode(['tables'=>count($values),'samples_per_operation'=>$samples,'all_business_rows_unchanged'=>$report['all_business_rows_unchanged'],'thresholds_passed'=>$report['thresholds_passed']],JSON_PRETTY_PRINT),"\n";
if(!$report['all_business_rows_unchanged']||!$report['thresholds_passed'])exit(1);
