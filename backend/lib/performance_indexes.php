<?php
declare(strict_types=1);
require_once __DIR__.'/business.php';
function performance_indexes(): array {
    return [
        'sales_order'=>['ix_order_time_store'=>['ordered_at','store_id']],
        'order_item'=>['ix_item_order_sales'=>['order_id','drink_id','quantity','unit_price']],
        'inventory_movement'=>[
            'ix_movement_inventory_time'=>['inventory_id','occurred_at','quantity_delta'],
            'ix_movement_time_flow'=>['occurred_at','inventory_id','movement_type','quantity_delta'],
        ],
        'replenishment_request'=>['ix_request_time'=>['created_at']],
        'transfer'=>['ix_transfer_dispatched'=>['dispatched_at'],'ix_transfer_received'=>['status','received_at']],
    ];
}
function migrate_performance_indexes(bool $apply=false): array {
    if (db()->inTransaction()) throw new LogicException('Index DDL owns its commits.');
    $changes=[];
    foreach(performance_indexes() as $table=>$definitions) {
        $existing=[];
        foreach(rows("SHOW INDEX FROM `$table`") as $r)$existing[$r['Key_name']][(int)$r['Seq_in_index']]=$r['Column_name'];
        foreach($definitions as $name=>$columns) {
            $actual=isset($existing[$name])?array_values($existing[$name]):null;
            if($actual===$columns)continue;
            if($actual!==null && !($table==='inventory_movement' && $name==='ix_movement_inventory_time' && $actual===['inventory_id','occurred_at']))throw new RuntimeException("Unexpected existing index $table.$name; review before replacing.");
            $sql="ALTER TABLE `$table` ".($actual!==null?"DROP INDEX `$name`, ":'')."ADD INDEX `$name` (`".implode('`,`',$columns).'`)';
            $changes[]=$sql;
            if($apply)execute_sql($sql);
        }
        // The new covering index also supports the order FK. Drop only the exact
        // redundant single-column nonunique index created by the legacy schema.
        if($table==='order_item' && isset($existing['fk_item_order']) && array_values($existing['fk_item_order'])===['order_id']) {
            // InnoDB may automatically remove an implicit FK-support index when
            // ADD INDEX provides a replacement. A dump-restored explicit index
            // can instead remain, so inspect after DDL rather than use stale metadata.
            if(!$apply || row("SHOW INDEX FROM order_item WHERE Key_name='fk_item_order'")) {
                $sql='ALTER TABLE order_item DROP INDEX fk_item_order';$changes[]=$sql;if($apply)execute_sql($sql);
            }
        }
    }
    return ['database'=>database_config()['name'],'applied'=>$apply,'statements'=>$changes,'note'=>'DDL commits implicitly. Apply during a maintenance window after exporting a backup. No business rows are changed.'];
}
