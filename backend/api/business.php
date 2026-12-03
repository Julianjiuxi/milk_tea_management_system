<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/queries.php';
$body=json_body();
require_writable_application();
$action=$body['action']??'';
$user=require_user($action==='checkout'?'customer':'admin');
session_write_close();
if ($action==='checkout') {
    $result=place_order((int)$user['id'],$body);
    json_ok($result+['order'=>orders_data((int)$user['id'],0,$result['order_id'])['orders'][0]]);
}
if ($action==='maintenance') json_ok(save_maintenance($body,(int)$user['id']));
if ($action==='dispatch') json_ok(dispatch_transfer($body));
if ($action==='receive') json_ok(receive_transfer(positive_id($body['transfer_id']??'')));
if ($action==='cancel_request') json_ok(cancel_request(positive_id($body['request_id']??'')));
json_fail('Unknown business operation.',404);
