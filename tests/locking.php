<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/lib/business.php';
if(!str_ends_with(database_config()['name'],'_test'))throw new RuntimeException('Use an isolated _test database.');
if(($argv[1]??'')==='hold'){
    business_transaction(function(){echo "locked\n";flush();if(trim((string)fgets(STDIN))!=='release')throw new RuntimeException('Parent disconnected.');},[(int)$argv[2]]);exit;
}
if(($argv[1]??'')==='receive'){
    try{receive_transfer((int)$argv[2]);echo 'accepted';}catch(BusinessError $e){echo 'rejected';}exit;
}
if(($argv[1]??'')==='dispatch'){
    try{dispatch_transfer(['source_location_id'=>(int)$argv[2],'destination_location_id'=>(int)$argv[3],'items'=>[['request_id'=>(int)$argv[4],'quantity'=>'3']]]);echo 'accepted';}catch(BusinessError $e){echo 'rejected';}exit;
}
// Run after integration.php; never reset a database inside this test.
$first=row('SELECT * FROM store ORDER BY store_id LIMIT 1');$ingredient=(int)row('SELECT ingredient_id FROM ingredient LIMIT 1')['ingredient_id'];$cat=(int)row('SELECT category_id FROM category LIMIT 1')['category_id'];$customer=(int)row('SELECT customer_id FROM customer LIMIT 1')['customer_id'];$drink=(int)row('SELECT drink_id FROM drink LIMIT 1')['drink_id'];
$location=save_maintenance(['kind'=>'location','name'=>'Parallel shop','location_type'=>'STORE','address'=>'test','grid_x'=>3,'grid_y'=>3],1)['id'];
$store=(int)row('SELECT store_id FROM store WHERE location_id=?',[$location])['store_id'];
save_maintenance(['kind'=>'employee','store_id'=>$store,'name'=>'Parallel staff','login_name'=>'parallel-staff','password'=>'test-password','role'=>'staff','category_ids'=>[$cat]],1);
save_maintenance(['kind'=>'inventory','location_id'=>$location,'ingredient_id'=>$ingredient,'on_hand'=>'10','capacity'=>'100','reorder_point'=>'2','reserve_level'=>'5'],1);
execute_sql('INSERT INTO store_menu VALUES(?,?,10,1)',[$store,$drink]);
$pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'hold',(string)$first['location_id']],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
if(trim((string)fgets($pipes[1]))!=='locked')throw new RuntimeException('Lock worker did not start.');
$ok=false;
try{
    execute_sql('SET SESSION innodb_lock_wait_timeout=2');
    place_order($customer,['store_id'=>$store,'items'=>[['drink_id'=>$drink,'quantity'=>1]]]);$ok=true;
}finally{fwrite($pipes[0],"release\n");fclose($pipes[0]);stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($process)!==0)throw new RuntimeException($error);}
if(!$ok)throw new RuntimeException('Unrelated store was blocked.');
echo "PASS: another store can commit while the first location remains exclusively locked.\n";
// Make a real request and race two receipts. Only one may credit stock.
$v=row('SELECT * FROM inventory WHERE location_id=? AND ingredient_id=?',[$location,$ingredient]);
save_maintenance(['kind'=>'inventory','location_id'=>$location,'ingredient_id'=>$ingredient,'capacity'=>'100','reorder_point'=>'2','reserve_level'=>'5','adjustment'=>decimal_value(-fixed_units($v['on_hand']))],1);
$request=row("SELECT request_id FROM replenishment_request WHERE inventory_id=? AND status='OPEN'",[$v['inventory_id']]);
$source=row("SELECT v.* FROM inventory v JOIN location l ON l.location_id=v.location_id WHERE l.location_type='CENTER' AND v.ingredient_id=? LIMIT 1",[$ingredient]);
$t=dispatch_transfer(['source_location_id'=>$source['location_id'],'destination_location_id'=>$location,'items'=>[['request_id'=>$request['request_id'],'quantity'=>'1']]])['transfer_id'];
$workers=[];
for($i=0;$i<2;$i++){$p=[];$proc=proc_open([PHP_BINARY,__FILE__,'receive',(string)$t],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$p);fclose($p[0]);$workers[]=[$proc,$p];}
$out=[];foreach($workers as [$proc,$p]){$out[]=trim(stream_get_contents($p[1]));$err=stream_get_contents($p[2]);fclose($p[1]);fclose($p[2]);if(proc_close($proc)!==0)throw new RuntimeException($err);}sort($out);
if($out!==['accepted','rejected']||row('SELECT on_hand FROM inventory WHERE inventory_id=?',[$v['inventory_id']])['on_hand']!=='1.000')throw new RuntimeException('Concurrent receipt credited stock more than once.');
echo "PASS: concurrent receipts produce one commit, one rejection and one inventory credit.\n";
$workers=[];$before=(int)row('SELECT COUNT(*) n FROM transfer')['n'];
for($i=0;$i<2;$i++){$p=[];$proc=proc_open([PHP_BINARY,__FILE__,'dispatch',(string)$source['location_id'],(string)$location,(string)$request['request_id']],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$p);fclose($p[0]);$workers[]=[$proc,$p];}
$out=[];foreach($workers as [$proc,$p]){$out[]=trim(stream_get_contents($p[1]));$err=stream_get_contents($p[2]);fclose($p[1]);fclose($p[2]);if(proc_close($proc)!==0)throw new RuntimeException($err);}sort($out);
if($out!==['accepted','rejected']||(int)row('SELECT COUNT(*) n FROM transfer')['n']!==$before+1||request_totals((int)$request['request_id'])['transit']!==3000)throw new RuntimeException('Concurrent dispatch overallocated the request.');
echo "PASS: concurrent dispatches cannot allocate the same outstanding request twice.\n";
