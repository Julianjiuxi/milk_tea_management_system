<?php
declare(strict_types=1);
require_once __DIR__ . '/business.php';

function catalog_data(bool $admin): array {
    $data = [
        'stores'=>rows('SELECT s.store_id AS id,s.location_id AS locationId,l.name,l.address AS location FROM store s JOIN location l ON l.location_id=s.location_id ORDER BY s.store_id'),
        'categories'=>rows('SELECT category_id AS id,name FROM category ORDER BY category_id'),
        'drinks'=>rows('SELECT d.drink_id AS id,d.name,d.description,d.category_id AS categoryId,c.name AS cat FROM drink d JOIN category c ON c.category_id=d.category_id ORDER BY d.drink_id'),
        'menus'=>rows('SELECT store_id,drink_id,current_price,is_available FROM store_menu'),
    ];
    if ($admin) {
        $data['locations']=rows('SELECT * FROM location ORDER BY location_id');
        $data['ingredients']=rows('SELECT ingredient_id AS id,name,unit FROM ingredient ORDER BY ingredient_id');
        $data['recipes']=rows('SELECT drink_id,ingredient_id,amount FROM recipe ORDER BY drink_id,ingredient_id');
        $data['inventory']=rows("SELECT v.*,i.name,i.unit,
            COALESCE((SELECT SUM(ti.quantity) FROM transfer_item ti JOIN transfer t ON t.transfer_id=ti.transfer_id
                JOIN replenishment_request r ON r.request_id=ti.request_id
                WHERE r.inventory_id=v.inventory_id AND t.status='IN_TRANSIT'),0) AS in_transit
            FROM inventory v JOIN ingredient i ON i.ingredient_id=v.ingredient_id ORDER BY v.inventory_id");
        $data['employees']=rows('SELECT employee_id AS id,store_id AS storeId,name,login_name AS loginName,role FROM employee ORDER BY employee_id');
        $data['assignments']=rows('SELECT employee_id,category_id FROM employee_category');
    }
    return $data;
}
function orders_data(int $customerId, int $offset = 0, ?int $orderId = null): array {
    $where='o.customer_id=?'; $args=[$customerId];
    if ($orderId!==null) { $where.=' AND o.order_id=?'; $args[]=$orderId; }
    $offset=max(0,$offset);
    $orders=rows("SELECT o.order_id AS id,o.ordered_at AS time,l.name AS store
        FROM sales_order o JOIN store s ON s.store_id=o.store_id JOIN location l ON l.location_id=s.location_id
        WHERE $where ORDER BY o.order_id DESC LIMIT 50 OFFSET $offset",$args);
    foreach ($orders as &$order) {
        $order['items']=rows('SELECT oi.order_item_id,oi.quantity AS qty,oi.unit_price AS price,d.name,e.name AS maker
            FROM order_item oi JOIN drink d ON d.drink_id=oi.drink_id JOIN employee e ON e.employee_id=oi.maker_employee_id
            WHERE oi.order_id=? ORDER BY oi.order_item_id',[$order['id']]);
    }
    return ['orders'=>$orders,'total'=>(int)row('SELECT COUNT(*) AS n FROM sales_order WHERE customer_id=?',[$customerId])['n']];
}
function transfers_data(): array {
    $requests=rows("SELECT r.*,v.location_id,v.ingredient_id,v.on_hand,v.capacity,v.reserve_level,l.name AS location_name,i.name AS ingredient_name,i.unit
        FROM replenishment_request r JOIN inventory v ON v.inventory_id=r.inventory_id
        JOIN location l ON l.location_id=v.location_id JOIN ingredient i ON i.ingredient_id=v.ingredient_id
        ORDER BY (r.status IN ('OPEN','PARTIAL')) DESC,r.request_id DESC LIMIT 200");
    foreach ($requests as &$request) {
        $totals=request_totals((int)$request['request_id']);
        $request['received']=decimal_value($totals['received']); $request['in_transit']=decimal_value($totals['transit']);
        $request['remaining']=decimal_value(max(0,fixed_units($request['requested_quantity'])-$totals['received']-$totals['transit']));
        $request['candidates']=rows('SELECT v.location_id,l.name,GREATEST(0,v.on_hand-v.reserve_level) AS available FROM inventory v JOIN location l ON l.location_id=v.location_id WHERE v.ingredient_id=? AND v.location_id<>? AND v.on_hand>v.reserve_level ORDER BY v.location_id',[$request['ingredient_id'],$request['location_id']]);
    }
    $transfers=rows("SELECT t.*,s.name AS source_name,d.name AS destination_name
        FROM transfer t JOIN location s ON s.location_id=t.source_location_id JOIN location d ON d.location_id=t.destination_location_id
        ORDER BY (t.status='IN_TRANSIT') DESC,t.transfer_id DESC LIMIT 200");
    foreach ($transfers as &$transfer) $transfer['items']=rows('SELECT ti.*,i.name,i.unit
        FROM transfer_item ti JOIN replenishment_request r ON r.request_id=ti.request_id
        JOIN inventory v ON v.inventory_id=r.inventory_id JOIN ingredient i ON i.ingredient_id=v.ingredient_id WHERE ti.transfer_id=?',[$transfer['transfer_id']]);
    return ['requests'=>$requests,'transfers'=>$transfers,'limit'=>200,
        'request_total'=>(int)row('SELECT COUNT(*) AS n FROM replenishment_request')['n'],
        'transfer_total'=>(int)row('SELECT COUNT(*) AS n FROM transfer')['n']];
}
function statistics_date(?string $value): ?string {
    if ($value === null || $value === '') return null;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) throw new BusinessError('Dates must use the YYYY-MM-DD format.');
    [$year, $month, $day] = array_map('intval', explode('-', $value));
    if (!checkdate($month, $day, $year)) throw new BusinessError('Invalid calendar date.');
    return $value;
}
function statistics_data(?string $start = null, ?string $end = null): array {
    // Default window is the last year; the admin page overrides it through the date selectors.
    $defaults = row('SELECT DATE(CURRENT_DATE - INTERVAL 1 YEAR) AS start_date,CURRENT_DATE AS end_date');
    $start = statistics_date($start) ?? $defaults['start_date'];
    $end = statistics_date($end) ?? $defaults['end_date'];
    if ($start > $end) [$start, $end] = [$end, $start];
    $range = [$start, $end];
    $sales=rows("SELECT DATE(o.ordered_at) AS day,o.store_id,d.drink_id,d.category_id,
            SUM(oi.quantity) AS cups,SUM(oi.quantity*oi.unit_price) AS revenue
            FROM sales_order o JOIN order_item oi ON oi.order_id=o.order_id JOIN drink d ON d.drink_id=oi.drink_id
            WHERE o.ordered_at>=? AND o.ordered_at<DATE_ADD(?,INTERVAL 1 DAY)
            GROUP BY DATE(o.ordered_at),o.store_id,d.drink_id,d.category_id ORDER BY day", $range);
    // Count orders before joining their lines; a multi-drink order is still one order.
    $orders=row('SELECT COUNT(*) AS orders,MIN(DATE(ordered_at)) AS first_order_date,
        MAX(DATE(ordered_at)) AS last_order_date FROM sales_order
        WHERE ordered_at>=? AND ordered_at<DATE_ADD(?,INTERVAL 1 DAY)', $range);
    $cents=array_sum(array_map(fn($s)=>fixed_units($s['revenue'],2),$sales));
    return [
        'period'=>['start_date'=>$start,'end_date'=>$end],
        'summary'=>[
            'orders'=>(int)$orders['orders'],'cups'=>(int)array_sum(array_column($sales,'cups')),
            'revenue'=>decimal_value($cents,2),
            'average_order_value'=>$orders['orders'] ? number_format($cents/100/(int)$orders['orders'],2,'.','') : null,
            'first_order_date'=>$orders['first_order_date'],'last_order_date'=>$orders['last_order_date'],
        ],
        'sales'=>$sales,
        // Historical opening balance is separate from the current physical stock.
        'inventory'=>rows("SELECT v.*,i.name,i.unit,
            COALESCE((SELECT SUM(m.quantity_delta) FROM inventory_movement m
                WHERE m.inventory_id=v.inventory_id AND m.occurred_at<?),0) AS opening_balance,
            COALESCE((SELECT SUM(ti.quantity) FROM transfer_item ti JOIN transfer t ON t.transfer_id=ti.transfer_id
                JOIN replenishment_request r ON r.request_id=ti.request_id
                WHERE r.inventory_id=v.inventory_id AND t.status='IN_TRANSIT'),0) AS in_transit
            FROM inventory v JOIN ingredient i ON i.ingredient_id=v.ingredient_id ORDER BY v.inventory_id",[$start]),
        'movements'=>rows("SELECT DATE(m.occurred_at) AS day,v.location_id,v.ingredient_id,
            SUM(m.quantity_delta) AS delta,
            -SUM(CASE WHEN m.movement_type='CONSUMPTION' THEN m.quantity_delta ELSE 0 END) AS consumption,
            SUM(CASE WHEN m.movement_type='RECEIPT' THEN m.quantity_delta ELSE 0 END) AS receipt,
            -SUM(CASE WHEN m.movement_type='DISPATCH' THEN m.quantity_delta ELSE 0 END) AS dispatch,
            SUM(CASE WHEN m.movement_type='OPENING' THEN m.quantity_delta ELSE 0 END) AS opening,
            SUM(CASE WHEN m.movement_type='ADJUSTMENT' THEN m.quantity_delta ELSE 0 END) AS adjustment
            FROM inventory_movement m JOIN inventory v ON v.inventory_id=m.inventory_id
            WHERE m.occurred_at>=? AND m.occurred_at<DATE_ADD(?,INTERVAL 1 DAY)
            GROUP BY DATE(m.occurred_at),v.location_id,v.ingredient_id ORDER BY day", $range),
        // A batch can contain multiple lines for the same ingredient. Count its time once.
        // Preserve numerator and denominator so week/month means are weighted correctly.
        'transfers'=>rows("SELECT b.day,b.destination_location_id,b.ingredient_id,SUM(b.quantity) AS quantity,
            COUNT(*) AS transfer_count,SUM(b.minutes) AS total_minutes,AVG(b.minutes) AS minutes
            FROM (SELECT DATE(t.received_at) AS day,t.destination_location_id,v.ingredient_id,t.transfer_id,
                SUM(ti.quantity) AS quantity,
                TIMESTAMPDIFF(MICROSECOND,t.dispatched_at,t.received_at)/60000000.0 AS minutes
                FROM transfer t JOIN transfer_item ti ON ti.transfer_id=t.transfer_id
                JOIN replenishment_request r ON r.request_id=ti.request_id JOIN inventory v ON v.inventory_id=r.inventory_id
                WHERE t.status='RECEIVED' AND t.received_at>=? AND t.received_at<DATE_ADD(?,INTERVAL 1 DAY)
                GROUP BY t.transfer_id,DATE(t.received_at),t.destination_location_id,v.ingredient_id,
                    t.dispatched_at,t.received_at) b
            GROUP BY b.day,b.destination_location_id,b.ingredient_id ORDER BY b.day", $range)
    ];
}
