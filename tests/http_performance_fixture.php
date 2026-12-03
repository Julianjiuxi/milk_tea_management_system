<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/lib/business.php';
if(!str_contains(database_config()['name'],'_sim_')||!str_ends_with(database_config()['name'],'_test'))throw new RuntimeException('Use an isolated generated _sim_*_test copy.');
$login='performance-test-admin';$existing=row('SELECT employee_id FROM employee WHERE login_name=?',[$login]);
if(($argv[1]??'')==='--create'){
    if($existing)throw new RuntimeException('Fixture already exists; remove it before recreating.');
    $store=(int)row('SELECT store_id FROM store ORDER BY store_id LIMIT 1')['store_id'];
    $id=save_maintenance(['kind'=>'employee','store_id'=>$store,'name'=>'Performance test only','login_name'=>$login,'password'=>'performance-test-password','role'=>'admin','category_ids'=>[]],0)['id'];
    echo "Created isolated test administrator #$id\n";
}elseif(($argv[1]??'')==='--remove'){
    if($existing)execute_sql('DELETE FROM employee WHERE employee_id=? AND login_name=?',[$existing['employee_id'],$login]);echo "Removed isolated test administrator.\n";
}else throw new RuntimeException('Use --create or --remove.');
