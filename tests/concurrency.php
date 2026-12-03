<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/lib/business.php';
$config=database_config();
if (!str_ends_with($config['name'],'_test')) throw new RuntimeException('Use an isolated _test database.');
if (($argv[1]??'')==='worker') {
    try {
        place_order((int)$argv[2],['store_id'=>(int)$argv[3],'items'=>[['drink_id'=>(int)$argv[4],'quantity'=>1]]]);
        echo 'accepted'; exit(0);
    } catch (BusinessError $e) { echo 'rejected'; exit(0); }
}
$store=row('SELECT store_id,location_id FROM store ORDER BY store_id LIMIT 1');
$drink=row('SELECT drink_id FROM drink ORDER BY drink_id LIMIT 1');
$customer=row('SELECT customer_id FROM customer ORDER BY customer_id LIMIT 1');
$inv=row('SELECT * FROM inventory WHERE location_id=? ORDER BY inventory_id LIMIT 1',[$store['location_id']]);
$amount=row('SELECT amount FROM recipe WHERE drink_id=? LIMIT 1',[$drink['drink_id']])['amount'];
$delta=fixed_units($amount)-fixed_units($inv['on_hand']);
save_maintenance(['kind'=>'inventory','location_id'=>$inv['location_id'],'ingredient_id'=>$inv['ingredient_id'],
    'capacity'=>$inv['capacity'],'reorder_point'=>$inv['reorder_point'],'reserve_level'=>$inv['reserve_level'],
    'adjustment'=>decimal_value($delta)],1);
$before=(int)row('SELECT COUNT(*) n FROM sales_order')['n'];
$workers=[];
for ($i=0;$i<2;$i++) {
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'worker',(string)$customer['customer_id'],(string)$store['store_id'],(string)$drink['drink_id']],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start concurrency worker.');
    fclose($pipes[0]);$workers[]=[$process,$pipes];
}
$out=[];
foreach ($workers as [$process,$pipes]) {
    $out[]=trim(stream_get_contents($pipes[1]));$error=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);
    if (proc_close($process)!==0) throw new RuntimeException($error);
}
sort($out);
if ($out!==['accepted','rejected']) throw new RuntimeException('Expected exactly one successful concurrent order: '.json_encode($out));
if (fixed_units(row('SELECT on_hand FROM inventory WHERE inventory_id=?',[$inv['inventory_id']])['on_hand'])!==0) throw new RuntimeException('Unexpected remaining stock.');
if ((int)row('SELECT COUNT(*) n FROM sales_order')['n']!==$before+1) throw new RuntimeException('Unexpected order count.');
echo "PASS: two concurrent PHP processes contend for the last cup; exactly one order commits, no negative stock.\n";
