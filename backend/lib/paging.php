<?php
declare(strict_types=1);
require_once __DIR__.'/business.php';

function page_options(array $input, string $prefix = ''): array {
    $out=[];
    foreach (['page'=>1,'page_size'=>50] as $key=>$default) {
        $value=$input[$prefix.$key]??$default;
        if (!is_scalar($value) || filter_var($value,FILTER_VALIDATE_INT)===false || (int)$value<1 || (int)$value>($key==='page_size'?100:1000000000)) throw new BusinessError('Invalid '.$prefix.$key.'.');
        $out[$key]=(int)$value;
    }
    foreach (['q','start','end','status','date_field'] as $key) {
        $value=$input[$prefix.$key]??'';
        if (!is_string($value) || mb_strlen($value)>100) throw new BusinessError('Invalid '.$prefix.$key.'.');
        $out[$key]=trim($value);
    }
    foreach (['location_id','store_id','ingredient_id','category_id','id','order_item_id','transfer_item_id'] as $key) {
        $value=$input[$prefix.$key]??'';
        $out[$key]=$value===''?null:positive_id($value);
    }
    return $out;
}
function page_date_filter(array &$where, array &$args, string $column, array $options): void {
    $start=statistics_date($options['start']??null); $end=statistics_date($options['end']??null);
    if ($start!==null && $end!==null && $start>$end) throw new BusinessError('Start date must not be after end date.');
    if ($start!==null) {$where[]="$column>=?";$args[]=$start;}
    if ($end!==null) {$where[]="$column<DATE_ADD(?,INTERVAL 1 DAY)";$args[]=$end;}
}
function page_search(array &$where,array &$args,array $columns,string $query): void {
    if ($query==='') return;
    // Treat % and _ as literal search text; never allow identifiers from the URL.
    $like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$query).'%';
    $where[]='('.implode(' OR ',array_map(fn($c)=>"$c LIKE ? ESCAPE '!'",$columns)).')';
    foreach ($columns as $_) $args[]=$like;
}
function query_page(string $select,string $from,array $where,array $args,string $order,array $options): array {
    $condition=$where?' WHERE '.implode(' AND ',$where):'';
    $total=(int)row("SELECT COUNT(*) AS n $from$condition",$args)['n'];
    $size=$options['page_size']; $pages=max(1,(int)ceil($total/$size));
    $page=min($options['page'],$pages); $offset=($page-1)*$size;
    return ['rows'=>rows("SELECT $select $from$condition ORDER BY $order LIMIT $size OFFSET $offset",$args),
        'page'=>$page,'page_size'=>$size,'total'=>$total,'pages'=>$pages];
}
function page_meta(array $page): array {unset($page['rows']);return $page;}
function placeholders(array $values): string {return implode(',',array_fill(0,count($values),'?'));}

function movements_data(array $input): array {
    $p=page_options($input); $id=positive_id($input['inventory_id']??'');
    $where=['inventory_id=?'];$args=[$id];
    page_date_filter($where,$args,'occurred_at',$p);
    if ($p['status']!=='') {
        if (!in_array($p['status'],['OPENING','ADJUSTMENT','CONSUMPTION','DISPATCH','RECEIPT'],true)) throw new BusinessError('Invalid movement type.');
        $where[]='movement_type=?';$args[]=$p['status'];
    }
    foreach (['order_item_id','transfer_item_id'] as $key) if ($p[$key]!==null) {$where[]="$key=?";$args[]=$p[$key];}
    $page=query_page('*','FROM inventory_movement',$where,$args,'occurred_at DESC,movement_id DESC',$p);
    return ['movements'=>$page['rows'],'pagination'=>page_meta($page),'limit'=>$p['page_size']];
}
