<?php
declare(strict_types=1);
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/random.php';

function sim_preflight(array $config,?int $centerId=null): array {
    foreach (['sales_order','order_item','transfer','transfer_item'] as $table) if ((int)row("SELECT COUNT(*) AS n FROM `$table`")['n']!==0) throw new RuntimeException('Start from a baseline without sales or transport history.');
    if (row("SELECT movement_id FROM inventory_movement WHERE movement_type<>'OPENING' LIMIT 1")) throw new RuntimeException('Baseline movements must contain only opening balances.');
    if (row('SELECT movement_id FROM inventory_movement WHERE occurred_at<>? LIMIT 1',[$config['start_time']])) throw new RuntimeException('Baseline opening balances must use the configured virtual start time.');
    $baseline=sim_validate($config,false); if (!$baseline['passed']) throw new RuntimeException('Baseline validation failed: '.json_encode($baseline['checks']));
    $customers=array_map('intval',array_column(rows('SELECT customer_id FROM customer ORDER BY customer_id'),'customer_id'));
    if (!$customers) throw new RuntimeException('Generate customers before preparing the simulation.');
    $centers=rows("SELECT * FROM location WHERE location_type='CENTER' ORDER BY location_id");
    $center=$centerId===null ? ($centers[0]??null) : null;
    if ($centerId!==null) foreach ($centers as $c) if ((int)$c['location_id']===$centerId) $center=$c;
    if (!$center) throw new RuntimeException('Select an existing transfer center.');
    $stores=rows('SELECT s.store_id,l.* FROM store s JOIN location l ON l.location_id=s.location_id ORDER BY s.store_id');
    if (!$stores) throw new RuntimeException('At least one store is required.');
    $menus=[]; $used=[]; $excluded=[];
    foreach ($stores as $store) {
        if ($store['location_type']!=='STORE') throw new RuntimeException('Store/location type mismatch.');
        $id=(int)$store['store_id'];
        $menus[$id]=array_map('intval',array_column(rows('SELECT d.drink_id FROM store_menu sm JOIN drink d ON d.drink_id=sm.drink_id
            WHERE sm.store_id=? AND sm.is_available=1 AND EXISTS(SELECT 1 FROM recipe r WHERE r.drink_id=d.drink_id)
            AND EXISTS(SELECT 1 FROM employee e JOIN employee_category ec ON ec.employee_id=e.employee_id WHERE e.store_id=sm.store_id AND ec.category_id=d.category_id)
            ORDER BY d.drink_id',[$id]),'drink_id'));
        if (!$menus[$id]) throw new RuntimeException("Store $id has no eligible drinks; configure recipes and staff coverage first.");
        $excluded[$id]=(int)row('SELECT COUNT(*) AS n FROM store_menu WHERE store_id=? AND is_available=1',[$id])['n']-count($menus[$id]);
        $marks=implode(',',array_fill(0,count($menus[$id]),'?'));
        foreach (rows("SELECT DISTINCT ingredient_id FROM recipe WHERE drink_id IN ($marks) ORDER BY ingredient_id",$menus[$id]) as $r) {
            $ingredient=(int)$r['ingredient_id']; $used[$ingredient]=true;
            $inv=row('SELECT * FROM inventory WHERE location_id=? AND ingredient_id=?',[$store['location_id'],$ingredient]);
            if (!$inv || $inv['capacity']===null || fixed_units($inv['reorder_point'])<=0 || fixed_units($inv['reserve_level'])<=fixed_units($inv['reorder_point'])) throw new RuntimeException("Store $id needs finite capacity and positive reorder < reserve levels for ingredient $ingredient.");
        }
    }
    foreach (array_keys($used) as $ingredient) {
        $inv=row('SELECT * FROM inventory WHERE location_id=? AND ingredient_id=?',[$center['location_id'],$ingredient]);
        if (!$inv || $inv['capacity']!==null || fixed_units($inv['reserve_level'])!==0 || fixed_units($inv['reorder_point'])!==0) throw new RuntimeException("The selected source center needs unlimited capacity and zero reorder/reserve levels for ingredient $ingredient.");
    }
    if (row("SELECT r.request_id FROM replenishment_request r JOIN inventory v ON v.inventory_id=r.inventory_id JOIN location l ON l.location_id=v.location_id WHERE l.location_type<>'STORE' AND r.status IN ('OPEN','PARTIAL') LIMIT 1")) throw new RuntimeException('Baseline has a center replenishment request outside this direct-to-store scenario.');
    return ['customers'=>$customers,'stores'=>$stores,'center'=>$center,'menus'=>$menus,'excluded_drinks'=>$excluded];
}

final class OfflineSimulation {
    private SimQueue $queue;
    private SimRandom $random;
    private int $sequence=0;
    private int $now;
    private int $start;
    private int $customerIndex=0;
    private bool $draining=false;
    private array $storeMap=[];
    private array $counts=['attempted_orders'=>0,'successful_orders'=>0,'rejected_orders'=>0,'dispatched_transfers'=>0,'received_transfers'=>0,'center_adjustments'=>0,'events'=>0];
    private $rejectLog;
    public function __construct(private readonly array $config,private readonly array $context,string $rejectPath) {
        $this->random=new SimRandom($config['seed']);
        $this->queue=new SimQueue(); $this->queue->setExtractFlags(SplPriorityQueue::EXTR_DATA);
        $this->now=$this->start=sim_milliseconds($config['start_time']);
        $this->rejectLog=fopen($rejectPath,'xb'); if (!$this->rejectLog) throw new RuntimeException('Cannot create rejection log.');
        foreach ($context['stores'] as $store) $this->storeMap[(int)$store['store_id']]=$store;
    }
    public function __destruct() { if (is_resource($this->rejectLog)) fclose($this->rejectLog); }
    private function push(string $type,int $time,array $payload=[]): void {
        $priority=['receipt'=>0,'dispatch'=>1,'arrival'=>2][$type];
        $this->queue->insert(['type'=>$type,'time'=>$time,'payload'=>$payload],[$time,$priority,$this->sequence++]);
    }
    private function cart(int $storeId): array {
        $cups=max(1,min(10,(int)round($this->random->normal($this->config['mean_cups'],$this->config['stddev_cups']))));
        $lineCount=$this->random->integer(1,min($cups,count($this->context['menus'][$storeId])));
        $drinks=$this->random->take($this->context['menus'][$storeId],$lineCount);
        $quantities=array_fill(0,$lineCount,1);
        for ($left=$cups-$lineCount;$left>0;$left--) $quantities[$this->random->integer(0,$lineCount-1)]++;
        $items=[]; foreach ($drinks as $i=>$drink) $items[]=['drink_id'=>$drink,'quantity'=>$quantities[$i]];
        return ['store_id'=>$storeId,'items'=>$items];
    }
    private function arrival(int $storeId): void {
        $this->counts['attempted_orders']++;
        $customer=$this->context['customers'][$this->customerIndex++%count($this->context['customers'])];
        $cart=$this->cart($storeId); $time=sim_timestamp($this->now);
        try {
            place_order($customer,$cart,$time);
            $this->counts['successful_orders']++;
        } catch (BusinessError $e) {
            // Shortages are expected rejected demand. Configuration and database errors abort.
            if (!isset($e->details['shortages'])) throw $e;
            $this->counts['rejected_orders']++;
            fwrite($this->rejectLog,json_encode(['time'=>$time,'customer_id'=>$customer,'cart'=>$cart,'shortages'=>$e->details['shortages']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n");
        }
        if ($this->counts['successful_orders'] >= $this->config['orders']) $this->draining=true;
        else $this->push('arrival',sim_next_arrival($this->now,$this->random,$this->config),['store_id'=>$storeId]);
        if ($this->counts['attempted_orders']>$this->config['orders']*$this->config['max_attempts_per_order']) throw new RuntimeException('Attempt limit reached; inspect rejected-orders.jsonl and store inventory configuration.');
    }
    private function refillCenter(): void {
        $items=[];
        foreach (rows('SELECT * FROM inventory WHERE location_id=? AND on_hand<? ORDER BY ingredient_id',[$this->context['center']['location_id'],$this->config['center_low']]) as $inv) {
            $items[]=['ingredient_id'=>(int)$inv['ingredient_id'],'on_hand'=>$this->config['center_reset'],
                'reorder_point'=>$inv['reorder_point'],'reserve_level'=>$inv['reserve_level'],
                'expected'=>array_intersect_key($inv,array_flip(['on_hand','reorder_point','reserve_level']))];
        }
        if ($items) {
            $result=save_center_inventory(['location_id'=>(int)$this->context['center']['location_id'],'items'=>$items],sim_timestamp($this->now));
            $this->counts['center_adjustments']+=$result['updated'];
        }
    }
    private function dispatch(): void {
        $before=$this->counts['dispatched_transfers'];
        $requests=rows("SELECT r.*,v.location_id,v.ingredient_id,v.on_hand,v.capacity FROM replenishment_request r
            JOIN inventory v ON v.inventory_id=r.inventory_id WHERE r.status IN ('OPEN','PARTIAL') ORDER BY v.location_id,r.request_id");
        $groups=[];
        foreach ($requests as $r) {
            $totals=request_totals((int)$r['request_id']);
            $remaining=fixed_units($r['requested_quantity'])-$totals['received']-$totals['transit'];
            if ($remaining>0) $groups[(int)$r['location_id']][]=$r;
        }
        if ($groups) $this->refillCenter();
        foreach ($groups as $destination=>$group) foreach (array_chunk($group,100) as $chunk) {
            // Read current balances again for each dispatch; a previous destination may have consumed source stock.
            $items=[];
            foreach ($chunk as $r) {
                $totals=request_totals((int)$r['request_id']);
                $need=fixed_units($r['requested_quantity'])-$totals['received']-$totals['transit'];
                $src=row('SELECT * FROM inventory WHERE location_id=? AND ingredient_id=?',[$this->context['center']['location_id'],$r['ingredient_id']]);
                if (!$src) throw new RuntimeException('Center is missing inventory for a pending request.');
                $dest=require_record('inventory','inventory_id',(int)$r['inventory_id']);
                $capacity=$dest['capacity']===null ? 999999999999 : fixed_units($dest['capacity']);
                $free=$capacity-fixed_units($dest['on_hand'])-incoming_units((int)$r['inventory_id']);
                $quantity=min($need,max(0,fixed_units($src['on_hand'])-fixed_units($src['reserve_level'])),max(0,$free));
                if ($quantity>0) $items[]=['request_id'=>(int)$r['request_id'],'quantity'=>decimal_value($quantity)];
            }
            if (!$items) continue;
            $location=require_record('location','location_id',$destination); $center=$this->context['center'];
            $distance=abs((int)$center['grid_x']-(int)$location['grid_x'])+abs((int)$center['grid_y']-(int)$location['grid_y']);
            $arrival=$this->now+(int)round($distance*60000/$this->config['speed_grid_per_minute']);
            $result=dispatch_transfer(['source_location_id'=>(int)$center['location_id'],'destination_location_id'=>$destination,
                'expected_arrival_at'=>sim_timestamp($arrival),'items'=>$items],sim_timestamp($this->now));
            $this->counts['dispatched_transfers']++;
            $this->push('receipt',$arrival,['transfer_id'=>$result['transfer_id']]);
        }
        // Polling is finite: after arrivals stop, continue only while business work remains.
        $pending=row("SELECT request_id FROM replenishment_request WHERE status IN ('OPEN','PARTIAL') LIMIT 1");
        if ($this->draining && $pending && $before===$this->counts['dispatched_transfers'] && !row("SELECT transfer_id FROM transfer WHERE status='IN_TRANSIT' LIMIT 1")) throw new RuntimeException('Draining cannot make progress: pending demand has no dispatchable stock/capacity and no arriving transfers.');
        if (!$this->draining || $pending) {
            $this->push('dispatch',$this->now+$this->config['dispatch_interval_minutes']*60000);
        }
    }
    public function run(?callable $progress=null): array {
        foreach ($this->context['stores'] as $store) $this->push('arrival',sim_next_arrival($this->now,$this->random,$this->config),['store_id'=>(int)$store['store_id']]);
        $this->push('dispatch',$this->now);
        $lastReported=0;
        while (!$this->queue->isEmpty()) {
            $event=$this->queue->extract();
            if ($this->draining && $event['type']==='arrival') continue;
            if ($event['time']<$this->now) throw new LogicException('The virtual clock cannot move backwards.');
            $this->now=$event['time']; $this->counts['events']++;
            if ($this->now-$this->start>$this->config['max_virtual_days']*86400000) throw new RuntimeException('Virtual-time limit reached; the run did not converge.');
            if ($event['type']==='arrival') $this->arrival((int)$event['payload']['store_id']);
            elseif ($event['type']==='dispatch') $this->dispatch();
            else { receive_transfer((int)$event['payload']['transfer_id'],sim_timestamp($this->now)); $this->counts['received_transfers']++; }
            if ($progress && $this->counts['successful_orders']-$lastReported >= $this->config['progress_every']) {
                $lastReported=$this->counts['successful_orders']; $progress($this->counts+['virtual_time'=>sim_timestamp($this->now),'queued_events'=>$this->queue->count()]);
            }
        }
        if (!$this->draining) throw new RuntimeException('The event queue emptied before the successful-order target.');
        fflush($this->rejectLog);
        return $this->counts+['virtual_start'=>$this->config['start_time'],'virtual_end'=>sim_timestamp($this->now),
            'customer_rotation'=>'Advance once for every attempted order, including rejected demand.','center_id'=>(int)$this->context['center']['location_id'],
            'eligible_drinks'=>array_map('count',$this->context['menus']),'excluded_drinks'=>$this->context['excluded_drinks']];
    }
}
