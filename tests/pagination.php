<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/lib/queries.php';
if(!str_contains(database_config()['name'],'_sim_'))throw new RuntimeException('Use a generated dataset; this test is read-only.');
$checks=[];
function page_check(bool $pass,string $label):void{global $checks;if(!$pass)throw new RuntimeException('FAIL: '.$label);$checks[$label]=true;echo 'PASS: '.$label."\n";}
db()->beginTransaction();
try{
    $all=[];$page=1;
    do{$data=directory_data(true,['kind'=>'drinks','page'=>$page,'page_size'=>7]);foreach($data['records'] as $r)$all[]=(int)$r['id'];$page++;}while($page<=$data['pagination']['pages']);
    page_check(count($all)===(int)row('SELECT COUNT(*) n FROM drink')['n'] && count($all)===count(array_unique($all)),'all drink pages have no gaps or duplicate IDs');
    $last=directory_data(true,['kind'=>'customers','page'=>1000000000,'page_size'=>37]);
    page_check($last['pagination']['total']>10000 && $last['pagination']['page']===$last['pagination']['pages'] && count($last['records'])<=37,'10k customer directory clamps last page and remains bounded');
    page_check(!str_contains(json_encode($last),'password_hash'),'customer directory does not expose password hashes');
    $phone=$last['records'][0]['phone'];$found=directory_data(true,['kind'=>'customers','q'=>$phone]);
    page_check(count($found['records'])===1 && $found['records'][0]['phone']===$phone,'directory search reaches records beyond the first page');
    $history=transfers_data(['request_page'=>1000000000,'transfer_page'=>1000000000]);
    page_check($history['request_total']>200 && $history['transfer_total']>200 && (int)end($history['requests'])['request_id']===1 && (int)end($history['transfers'])['transfer_id']===1,'old requests and transfers remain reachable beyond 200 rows');
    $date=substr(end($history['requests'])['created_at'],0,10);
    $filtered=transfers_data(['request_start'=>$date,'request_end'=>$date,'request_status'=>'FULFILLED','transfer_q'=>'1']);
    page_check($filtered['request_total']===(int)row("SELECT COUNT(*) n FROM replenishment_request WHERE created_at>=? AND created_at<DATE_ADD(?,INTERVAL 1 DAY) AND status='FULFILLED'",[$date,$date])['n'],'history count applies the same full date/status filter as the page');
    $v=row('SELECT inventory_id FROM inventory_movement GROUP BY inventory_id ORDER BY COUNT(*) DESC LIMIT 1');
    $ledger=movements_data(['inventory_id'=>$v['inventory_id'],'page'=>1000000000,'page_size'=>17]);
    page_check($ledger['pagination']['total']>100 && count($ledger['movements'])<=17 && end($ledger['movements'])['movement_type']==='OPENING','full stock ledger includes its oldest opening entry');
    $customer=(int)row('SELECT customer_id FROM sales_order ORDER BY order_id LIMIT 1')['customer_id'];
    $orders=orders_data($customer,0,null,['start'=>'2026-01-01','end'=>'2026-01-31','page_size'=>2]);
    page_check($orders['total']===(int)row("SELECT COUNT(*) n FROM sales_order WHERE customer_id=? AND ordered_at>='2026-01-01' AND ordered_at<'2026-02-01'",[$customer])['n'],'customer order count respects complete historical filters');
    foreach($orders['orders'] as $order)page_check((int)row('SELECT customer_id FROM sales_order WHERE order_id=?',[$order['id']])['customer_id']===$customer,'order ownership '.$order['id']);
    foreach([fn()=>directory_data(false,['kind'=>'customers']),fn()=>directory_data(true,['page_size'=>1000]),fn()=>directory_data(true,['q'=>[]]),fn()=>movements_data(['inventory_id'=>1,'start'=>'2026-02-30']),fn()=>transfers_data(['transfer_status'=>'invalid'])] as $index=>$work){$rejected=false;try{$work();}catch(BusinessError $e){$rejected=true;}page_check($rejected,'invalid/unauthorized filter rejected '.$index);}
    db()->commit();
}catch(Throwable $e){db()->rollBack();throw $e;}
file_put_contents(__DIR__.'/../docs/evidence/pagination.json',json_encode(['database'=>database_config()['name'],'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
