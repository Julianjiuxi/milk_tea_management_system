<?php
declare(strict_types=1);
require_once __DIR__ . '/business.php';
require_once __DIR__ . '/paging.php';
require_once __DIR__ . '/directory.php';

function catalog_data(bool $admin, array $input = []): array {
    $data = [
        'stores'=>rows('SELECT s.store_id AS id,s.location_id AS locationId,l.name,l.address AS location FROM store s JOIN location l ON l.location_id=s.location_id ORDER BY s.store_id'),
        'categories'=>rows('SELECT category_id AS id,name FROM category ORDER BY category_id'),
        'drinks'=>[], 'menus'=>[], 'pagination'=>[],
    ];
    if ($admin) {
        $data['locations']=rows('SELECT * FROM location ORDER BY location_id');
        $data['ingredients']=rows('SELECT ingredient_id AS id,name,unit FROM ingredient ORDER BY ingredient_id');
        $data+=['recipes'=>[],'inventory'=>[],'employees'=>[],'assignments'=>[]];
    }
    if (($input['metadata_only']??'')==='1') return $data;
    $store=$input['store_id']??($data['stores'][0]['id']??null);
    foreach ($admin?['drinks','employees','inventory']:['drinks'] as $kind) {
        if (!$admin && $store===null) continue;
        $options=$input+['kind'=>$kind];$options['kind']=$kind;
        if ($store!==null) $options['store_id']=$store;
        $page=directory_data($admin,$options);
        $data[$kind]=$page['records'];$data['pagination'][$kind]=$page['pagination'];
        foreach (['menus','recipes','assignments'] as $key) if (isset($page[$key])) $data[$key]=$page[$key];
    }
    return $data;
}
function orders_data(int $customerId, int $offset = 0, ?int $orderId = null, array $input = []): array {
    $p=page_options($input+['page'=>intdiv(max(0,$offset),50)+1]);
    $where=['o.customer_id=?']; $args=[$customerId];
    if ($orderId!==null) {$where[]='o.order_id=?';$args[]=$orderId;}
    if ($p['store_id']!==null) {$where[]='o.store_id=?';$args[]=$p['store_id'];}
    page_date_filter($where,$args,'o.ordered_at',$p);
    if ($p['q']!=='') {
        $like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$p['q']).'%';
        $where[]="(CAST(o.order_id AS CHAR)=? OR l.name LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM order_item oi JOIN drink d ON d.drink_id=oi.drink_id WHERE oi.order_id=o.order_id AND d.name LIKE ? ESCAPE '!'))";
        array_push($args,$p['q'],$like,$like);
    }
    $page=query_page('o.order_id AS id,o.ordered_at AS time,l.name AS store',
        'FROM sales_order o JOIN store s ON s.store_id=o.store_id JOIN location l ON l.location_id=s.location_id',
        $where,$args,'o.ordered_at DESC,o.order_id DESC',$p);
    $orders=$page['rows'];$items=[];$ids=array_column($orders,'id');
    if ($ids) foreach (rows('SELECT oi.order_id,oi.order_item_id,oi.quantity AS qty,oi.unit_price AS price,d.name,e.name AS maker
        FROM order_item oi JOIN drink d ON d.drink_id=oi.drink_id JOIN employee e ON e.employee_id=oi.maker_employee_id
        WHERE oi.order_id IN ('.placeholders($ids).') ORDER BY oi.order_item_id',$ids) as $item) {
        $id=$item['order_id'];unset($item['order_id']);$items[$id][]=$item;
    }
    foreach ($orders as &$order) $order['items']=$items[$order['id']]??[];
    return ['orders'=>$orders,'total'=>$page['total'],'pagination'=>page_meta($page)];
}
function transfers_data(array $input = []): array {
    $rp=page_options($input,'request_');$tp=page_options($input,'transfer_');
    $where=[];$args=[];
    page_date_filter($where,$args,'r.created_at',$rp);
    page_search($where,$args,['CAST(r.request_id AS CHAR)','l.name','i.name'],$rp['q']);
    if ($rp['status']!=='' && $rp['status']!=='all') {
        if ($rp['status']==='active') $where[]="r.status IN ('OPEN','PARTIAL')";
        elseif ($rp['status']==='closed') $where[]="r.status IN ('FULFILLED','CANCELLED')";
        elseif (in_array($rp['status'],['OPEN','PARTIAL','FULFILLED','CANCELLED'],true)) {$where[]='r.status=?';$args[]=$rp['status'];}
        else throw new BusinessError('Invalid request status.');
    }
    foreach (['location_id','ingredient_id'] as $key) if ($rp[$key]!==null) {$where[]="v.$key=?";$args[]=$rp[$key];}
    $requestsPage=query_page('r.*,v.location_id,v.ingredient_id,v.on_hand,v.capacity,v.reserve_level,l.name AS location_name,i.name AS ingredient_name,i.unit',
        'FROM replenishment_request r JOIN inventory v ON v.inventory_id=r.inventory_id JOIN location l ON l.location_id=v.location_id JOIN ingredient i ON i.ingredient_id=v.ingredient_id',
        $where,$args,'r.created_at DESC,r.request_id DESC',$rp);
    $requests=$requestsPage['rows'];$totals=[];$candidates=[];
    $ids=array_column($requests,'request_id');
    if ($ids) {
        foreach (rows("SELECT ti.request_id,COALESCE(SUM(CASE WHEN t.status='RECEIVED' THEN ti.quantity ELSE 0 END),0) received,
            COALESCE(SUM(CASE WHEN t.status='IN_TRANSIT' THEN ti.quantity ELSE 0 END),0) transit
            FROM transfer_item ti JOIN transfer t ON t.transfer_id=ti.transfer_id WHERE ti.request_id IN (".placeholders($ids).') GROUP BY ti.request_id',$ids) as $r) $totals[$r['request_id']]=$r;
        $ingredients=array_values(array_unique(array_column($requests,'ingredient_id')));
        foreach (rows('SELECT v.ingredient_id,v.location_id,l.name,GREATEST(0,v.on_hand-v.reserve_level) AS available FROM inventory v JOIN location l ON l.location_id=v.location_id WHERE v.ingredient_id IN ('.placeholders($ingredients).') AND v.on_hand>v.reserve_level ORDER BY v.location_id',$ingredients) as $r) $candidates[$r['ingredient_id']][]=$r;
    }
    foreach ($requests as &$request) {
        $sum=$totals[$request['request_id']]??['received'=>'0','transit'=>'0'];
        $request['received']=decimal_value(fixed_units($sum['received']));$request['in_transit']=decimal_value(fixed_units($sum['transit']));
        $request['remaining']=decimal_value(max(0,fixed_units($request['requested_quantity'])-fixed_units($sum['received'])-fixed_units($sum['transit'])));
        $request['candidates']=array_values(array_filter($candidates[$request['ingredient_id']]??[],fn($r)=>(int)$r['location_id']!==(int)$request['location_id']));
    }
    unset($request);$where=[];$args=[];
    if (!in_array($tp['date_field'],['','dispatched','received'],true)) throw new BusinessError('Invalid transfer date field.');
    page_date_filter($where,$args,$tp['date_field']==='received'?'t.received_at':'t.dispatched_at',$tp);
    if ($tp['status']!=='' && $tp['status']!=='all') {
        if (!in_array($tp['status'],['IN_TRANSIT','RECEIVED'],true)) throw new BusinessError('Invalid transfer status.');
        $where[]='t.status=?';$args[]=$tp['status'];
    }
    if ($tp['location_id']!==null) {$where[]='(t.source_location_id=? OR t.destination_location_id=?)';array_push($args,$tp['location_id'],$tp['location_id']);}
    if ($tp['ingredient_id']!==null) {$where[]='EXISTS (SELECT 1 FROM transfer_item x JOIN replenishment_request r ON r.request_id=x.request_id JOIN inventory v ON v.inventory_id=r.inventory_id WHERE x.transfer_id=t.transfer_id AND v.ingredient_id=?)';$args[]=$tp['ingredient_id'];}
    if ($tp['q']!=='') {
        $like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$tp['q']).'%';
        $where[]="(CAST(t.transfer_id AS CHAR)=? OR s.name LIKE ? ESCAPE '!' OR d.name LIKE ? ESCAPE '!' OR EXISTS (SELECT 1 FROM transfer_item x JOIN replenishment_request r ON r.request_id=x.request_id JOIN inventory v ON v.inventory_id=r.inventory_id JOIN ingredient i ON i.ingredient_id=v.ingredient_id WHERE x.transfer_id=t.transfer_id AND i.name LIKE ? ESCAPE '!'))";
        array_push($args,$tp['q'],$like,$like,$like);
    }
    $date=$tp['date_field']==='received'?'t.received_at':'t.dispatched_at';
    $transfersPage=query_page('t.*,s.name AS source_name,d.name AS destination_name','FROM transfer t JOIN location s ON s.location_id=t.source_location_id JOIN location d ON d.location_id=t.destination_location_id',
        $where,$args,"$date DESC,t.transfer_id DESC",$tp);
    $transfers=$transfersPage['rows'];$items=[];$ids=array_column($transfers,'transfer_id');
    if ($ids) foreach (rows('SELECT ti.*,i.name,i.unit FROM transfer_item ti JOIN replenishment_request r ON r.request_id=ti.request_id JOIN inventory v ON v.inventory_id=r.inventory_id JOIN ingredient i ON i.ingredient_id=v.ingredient_id WHERE ti.transfer_id IN ('.placeholders($ids).') ORDER BY ti.transfer_item_id',$ids) as $item) $items[$item['transfer_id']][]=$item;
    foreach ($transfers as &$transfer) $transfer['items']=$items[$transfer['transfer_id']]??[];
    return ['requests'=>$requests,'transfers'=>$transfers,'limit'=>$rp['page_size'],'request_total'=>$requestsPage['total'],'transfer_total'=>$transfersPage['total'],
        'request_pagination'=>page_meta($requestsPage),'transfer_pagination'=>page_meta($transfersPage)];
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
    $drinkLabels=[];
    foreach (array_chunk(array_values(array_unique(array_column($sales,'drink_id'))),500) as $ids) $drinkLabels=array_merge($drinkLabels,rows('SELECT drink_id AS id,name FROM drink WHERE drink_id IN ('.placeholders($ids).')',$ids));
    return [
        'drinks'=>$drinkLabels,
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
        'movements'=>rows("SELECT b.day,v.location_id,v.ingredient_id,SUM(b.delta) AS delta,
            -SUM(CASE WHEN b.movement_type='CONSUMPTION' THEN b.delta ELSE 0 END) AS consumption,
            SUM(CASE WHEN b.movement_type='RECEIPT' THEN b.delta ELSE 0 END) AS receipt,
            -SUM(CASE WHEN b.movement_type='DISPATCH' THEN b.delta ELSE 0 END) AS dispatch,
            SUM(CASE WHEN b.movement_type='OPENING' THEN b.delta ELSE 0 END) AS opening,
            SUM(CASE WHEN b.movement_type='ADJUSTMENT' THEN b.delta ELSE 0 END) AS adjustment
            FROM (SELECT DATE(m.occurred_at) AS day,m.inventory_id,m.movement_type,SUM(m.quantity_delta) AS delta
                FROM inventory_movement m
                WHERE m.occurred_at>=? AND m.occurred_at<DATE_ADD(?,INTERVAL 1 DAY)
                GROUP BY DATE(m.occurred_at),m.inventory_id,m.movement_type ORDER BY NULL) b
            JOIN inventory v ON v.inventory_id=b.inventory_id
            GROUP BY b.day,v.location_id,v.ingredient_id ORDER BY b.day", $range),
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
