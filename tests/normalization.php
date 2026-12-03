<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/lib/queries.php';
// Instance checks support the logical/physical mapping; they do not prove FDs
// for all possible instances. The proof and its assumptions are in BCNF-rec.md.
$sql=[
    'same_order_drink_price'=>"SELECT COUNT(*) n FROM (SELECT order_id,drink_id FROM order_item GROUP BY order_id,drink_id HAVING COUNT(DISTINCT unit_price)>1) x",
    'consumption_event_time'=>"SELECT COUNT(*) n FROM inventory_movement m JOIN order_item oi ON oi.order_item_id=m.order_item_id JOIN sales_order o ON o.order_id=oi.order_id WHERE m.movement_type='CONSUMPTION' AND m.occurred_at<>o.ordered_at",
    'consumption_store'=>"SELECT COUNT(*) n FROM inventory_movement m JOIN order_item oi ON oi.order_item_id=m.order_item_id JOIN sales_order o ON o.order_id=oi.order_id JOIN store s ON s.store_id=o.store_id JOIN inventory v ON v.inventory_id=m.inventory_id WHERE m.movement_type='CONSUMPTION' AND v.location_id<>s.location_id",
    'transfer_effect_reconstruction'=>"SELECT COUNT(*) n FROM inventory_movement m JOIN transfer_item ti ON ti.transfer_item_id=m.transfer_item_id JOIN transfer t ON t.transfer_id=ti.transfer_id JOIN replenishment_request r ON r.request_id=ti.request_id JOIN inventory dest ON dest.inventory_id=r.inventory_id JOIN inventory actual ON actual.inventory_id=m.inventory_id WHERE actual.ingredient_id<>dest.ingredient_id OR (m.movement_type='DISPATCH' AND (m.quantity_delta<>-ti.quantity OR m.occurred_at<>t.dispatched_at OR actual.location_id<>t.source_location_id)) OR (m.movement_type='RECEIPT' AND (m.quantity_delta<>ti.quantity OR NOT(m.occurred_at<=>t.received_at) OR m.inventory_id<>r.inventory_id))",
    'active_request_uniqueness'=>"SELECT COUNT(*) n FROM (SELECT inventory_id FROM replenishment_request WHERE status IN ('OPEN','PARTIAL') GROUP BY inventory_id HAVING COUNT(*)>1) x",
    'transfer_status_reconstruction'=>"SELECT COUNT(*) n FROM transfer WHERE status<>CASE WHEN received_at IS NULL THEN 'IN_TRANSIT' ELSE 'RECEIVED' END",
];
$checks=[];db()->beginTransaction();
try{foreach($sql as $name=>$query)$checks[$name]=(int)row($query)['n'];db()->commit();}catch(Throwable $e){db()->rollBack();throw $e;}
$result=['database'=>database_config()['name'],'violations'=>$checks,'passed'=>array_sum($checks)===0,'scope'=>'Current data supports the documented reconstruction assumptions; this is not a proof that all 17 physical tables are in BCNF.'];
file_put_contents(__DIR__.'/../docs/evidence/normalization.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");echo json_encode($result,JSON_PRETTY_PRINT),"\n";if(!$result['passed'])exit(1);
