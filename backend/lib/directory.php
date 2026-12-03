<?php
declare(strict_types=1);
require_once __DIR__.'/paging.php';

function directory_data(bool $admin,array $input): array {
    $kind=$input['kind']??'drinks';$p=page_options($input);$where=[];$args=[];$extra=[];
    if (!is_string($kind) || !in_array($kind,$admin?['stores','drinks','employees','inventory','locations','ingredients','categories','customers']:['stores','drinks'],true)) throw new BusinessError('Unknown or inaccessible directory.',[],403);
    switch ($kind) {
        case 'stores':
            $select='s.store_id AS id,s.location_id AS locationId,l.name,l.address AS location';$from='FROM store s JOIN location l ON l.location_id=s.location_id';$order='s.store_id';$pk='s.store_id';$search=['l.name','l.address'];break;
        case 'drinks':
            $select='d.drink_id AS id,d.name,d.description,d.category_id AS categoryId,c.name AS cat';$from='FROM drink d JOIN category c ON c.category_id=d.category_id';$order=$pk='d.drink_id';$search=['d.name','c.name'];
            if ($p['category_id']!==null) {$where[]='d.category_id=?';$args[]=$p['category_id'];}
            if (!$admin || ($input['offered_only']??'')==='1') {
                $store=positive_id($input['store_id']??'');
                $where[]='EXISTS (SELECT 1 FROM store_menu sm WHERE sm.drink_id=d.drink_id AND sm.store_id=?)';$args[]=$store;
            }
            break;
        case 'employees':
            $select='employee_id AS id,store_id AS storeId,name,login_name AS loginName,role';$from='FROM employee';$order=$pk='employee_id';$search=['name','login_name'];
            if ($p['store_id']!==null) {$where[]='store_id=?';$args[]=$p['store_id'];}break;
        case 'inventory':
            $select="v.*,i.name,i.unit,COALESCE((SELECT SUM(ti.quantity) FROM transfer_item ti JOIN transfer t ON t.transfer_id=ti.transfer_id JOIN replenishment_request r ON r.request_id=ti.request_id WHERE r.inventory_id=v.inventory_id AND t.status='IN_TRANSIT'),0) AS in_transit";
            $from='FROM inventory v JOIN ingredient i ON i.ingredient_id=v.ingredient_id JOIN location l ON l.location_id=v.location_id';$order=$pk='v.inventory_id';$search=['i.name','l.name'];
            foreach (['location_id','ingredient_id'] as $key) if ($p[$key]!==null) {$where[]="v.$key=?";$args[]=$p[$key];}break;
        case 'locations':
            $select='*';$from='FROM location';$order=$pk='location_id';$search=['name','address'];break;
        case 'ingredients':
            $select='ingredient_id AS id,name,unit';$from='FROM ingredient';$order=$pk='ingredient_id';$search=['name'];break;
        case 'categories':
            $select='category_id AS id,name';$from='FROM category';$order=$pk='category_id';$search=['name'];break;
        case 'customers':
            $select='customer_id AS id,name,phone';$from='FROM customer';$order=$pk='customer_id';$search=['name','phone'];break;
    }
    if ($p['id']!==null) {$where[]="$pk=?";$args[]=$p['id'];}
    page_search($where,$args,$search,$p['q']);
    $page=query_page($select,$from,$where,$args,$order,$p);$ids=array_column($page['rows'],'id');
    if ($kind==='drinks') {
        $extra=['menus'=>[],'recipes'=>[]];
        if ($ids) {
            if ($p['store_id']!==null) $extra['menus']=rows('SELECT store_id,drink_id,current_price,is_available FROM store_menu WHERE drink_id IN ('.placeholders($ids).') AND store_id=?',[...$ids,$p['store_id']]);
            if ($admin) $extra['recipes']=rows('SELECT drink_id,ingredient_id,amount FROM recipe WHERE drink_id IN ('.placeholders($ids).') ORDER BY drink_id,ingredient_id',$ids);
        }
    }
    if ($kind==='employees') $extra['assignments']=$ids?rows('SELECT employee_id,category_id FROM employee_category WHERE employee_id IN ('.placeholders($ids).')',$ids):[];
    return ['records'=>$page['rows'],'pagination'=>page_meta($page)]+$extra;
}
