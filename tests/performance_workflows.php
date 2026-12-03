<?php
declare(strict_types=1);
require_once __DIR__.'/../sim/database.php';
if(!str_contains(database_config()['name'],'_sim_')||!str_ends_with(database_config()['name'],'_test'))throw new RuntimeException('Use a disposable generated _sim_*_test database.');
if(row("SELECT request_id FROM replenishment_request WHERE status IN ('OPEN','PARTIAL') LIMIT 1")||row("SELECT transfer_id FROM transfer WHERE status='IN_TRANSIT' LIMIT 1"))throw new RuntimeException('The isolated starting dataset must have no active request or transfer.');
$before=sim_fingerprints();$stock=rows('SELECT inventory_id,on_hand FROM inventory');$bounds=[];
foreach(['inventory_movement'=>'movement_id','transfer_item'=>'transfer_item_id','transfer'=>'transfer_id','replenishment_request'=>'request_id','order_item'=>'order_item_id','sales_order'=>'order_id'] as $table=>$pk)$bounds[$table]=[$pk,(int)row("SELECT COALESCE(MAX($pk),0) n FROM $table")['n']];
$store=row('SELECT * FROM store ORDER BY store_id LIMIT 1');$customer=(int)row('SELECT customer_id FROM customer LIMIT 1')['customer_id'];
$drink=(int)row('SELECT drink_id FROM store_menu WHERE store_id=? AND is_available=1 ORDER BY drink_id LIMIT 1',[$store['store_id']])['drink_id'];
$source=(int)row("SELECT location_id FROM location WHERE location_type='CENTER' ORDER BY location_id LIMIT 1")['location_id'];
$values=['checkout'=>[],'dispatch'=>[],'receive'=>[]];
$record=function($name,$work)use(&$values){$start=microtime(true);$result=$work();$values[$name][]=(microtime(true)-$start)*1000;return $result;};
try{
    for($n=0;$n<20;$n++){
        // Deterministic setup outside timed sections. Business functions write all
        // stock changes to the ledger; the measured workflow includes COMMIT.
        foreach(rows('SELECT v.*,r.amount FROM recipe r JOIN inventory v ON v.ingredient_id=r.ingredient_id WHERE r.drink_id=? AND v.location_id=?',[$drink,$store['location_id']]) as $v){
            save_maintenance(['kind'=>'inventory','location_id'=>$v['location_id'],'ingredient_id'=>$v['ingredient_id'],'capacity'=>$v['capacity'],'reserve_level'=>$v['reserve_level'],'reorder_point'=>$v['reorder_point'],'adjustment'=>decimal_value(fixed_units($v['amount'])-fixed_units($v['on_hand']))],1);
        }
        $record('checkout',fn()=>place_order($customer,['store_id'=>$store['store_id'],'items'=>[['drink_id'=>$drink,'quantity'=>1]]]));
        $r=row("SELECT r.*,v.ingredient_id FROM replenishment_request r JOIN inventory v ON v.inventory_id=r.inventory_id WHERE v.location_id=? AND r.status='OPEN' ORDER BY r.request_id LIMIT 1",[$store['location_id']]);
        if(!$r)throw new RuntimeException('Expected a real low-stock request.');
        $origin=row('SELECT * FROM inventory WHERE location_id=? AND ingredient_id=?',[$source,$r['ingredient_id']]);
        $needed=fixed_units($r['requested_quantity'])+fixed_units($origin['reserve_level']);
        if(fixed_units($origin['on_hand'])<$needed)save_maintenance(['kind'=>'inventory','location_id'=>$source,'ingredient_id'=>$r['ingredient_id'],'reserve_level'=>$origin['reserve_level'],'reorder_point'=>$origin['reorder_point'],'adjustment'=>decimal_value($needed-fixed_units($origin['on_hand']))],1);
        $transfer=$record('dispatch',fn()=>dispatch_transfer(['source_location_id'=>$source,'destination_location_id'=>$store['location_id'],'items'=>[['request_id'=>$r['request_id'],'quantity'=>$r['requested_quantity']]]]))['transfer_id'];
        $record('receive',fn()=>receive_transfer($transfer));
    }
}finally{
    // Only this disposable copy is allowed. Boundaries were captured before any
    // writes; no original history is deleted. Restore original current balances.
    business_transaction(function()use($bounds,$stock){foreach($bounds as $table=>[$pk,$max])execute_sql("DELETE FROM $table WHERE $pk>?",[$max]);foreach($stock as $v)execute_sql('UPDATE inventory SET on_hand=? WHERE inventory_id=?',[$v['on_hand'],$v['inventory_id']]);});
}
$report=['database'=>database_config()['name'],'samples'=>20,'includes_commit'=>true,'all_business_rows_unchanged'=>sim_fingerprints()===$before,'cases'=>[]];
foreach($values as $name=>$v){$s=$v;sort($s);$report['cases'][$name]=['samples_ms'=>$v,'median_ms'=>($s[9]+$s[10])/2,'p95_ms'=>$s[18],'max_ms'=>max($s)];}
file_put_contents(__DIR__.'/../docs/evidence/workflows.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");echo json_encode($report,JSON_PRETTY_PRINT),"\n";if(!$report['all_business_rows_unchanged'])exit(1);
