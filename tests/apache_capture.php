<?php
declare(strict_types=1);
// CLI-only, local deployment acceptance. No account/password or business-row edits.
if(PHP_SAPI!=='cli')exit(1);
require_once __DIR__.'/../backend/lib/bootstrap.php';
require_once __DIR__.'/../sim/database.php';
$args=getopt('',['capture','verify']);
$file=__DIR__.'/../tmp/apache/state-'.database_config()['name'].'.json';
if(isset($args['verify'])){
    $before=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    $same=sim_fingerprints()===$before['fingerprints'];
    echo json_encode(['database'=>database_config()['name'],'business_rows_unchanged'=>$same],JSON_THROW_ON_ERROR),"\n";
    exit($same?0:1);
}
if(!isset($args['capture']))throw new RuntimeException('Use --capture or --verify.');
$data=['database'=>database_config()['name'],'fingerprints'=>sim_fingerprints(),
    'orders'=>(int)row('SELECT COUNT(*) n FROM sales_order')['n']];
$admin=row("SELECT employee_id AS id,name,login_name AS login,role FROM employee WHERE role='admin' ORDER BY employee_id LIMIT 1");
if(!$admin)throw new RuntimeException('An existing administrator is required.');
// A short-lived local test session exercises authenticated read APIs without
// changing or asking for an administrator password. HTTP tests log it out.
app_session_start();
$_SESSION['user']=$admin+['type'=>'employee'];
$data['admin_cookie']=session_name().'='.session_id();
session_write_close();
foreach(rows('SELECT phone,password_hash FROM customer ORDER BY customer_id LIMIT 30') as $customer){
    // The user-specified generated-customer password, not password guessing.
    if(password_verify('00000000',$customer['password_hash'])){$data['customer_phone']=$customer['phone'];break;}
}
if(!isset($data['customer_phone']))throw new RuntimeException('No generated customer found for the documented login check.');
if(file_put_contents($file,json_encode($data,JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Cannot save acceptance state; run the Apache installer preview to create tmp/apache first.');
echo json_encode(['database'=>$data['database'],'orders'=>$data['orders'],'temporary_read_session_created'=>true]),"\n";
