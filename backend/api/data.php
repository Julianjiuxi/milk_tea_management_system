<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/queries.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') json_fail('Method not allowed.',405);
$user=require_user();
$view=$_GET['view']??'catalog';
session_write_close();
if (!in_array($view,['catalog','orders','transfers','statistics','movements'],true)) json_fail('Unknown data view.',404);
if ($view==='orders' && $user['role']!=='customer') json_fail('Permission denied.',403);
if (in_array($view,['transfers','statistics','movements'],true) && $user['role']!=='admin') json_fail('Permission denied.',403);
// Multi-query views share a consistent InnoDB snapshot during concurrent writes.
db()->beginTransaction();
try {
    if ($view==='catalog') $result=catalog_data($user['role']==='admin');
    elseif ($view==='orders') {
        $offset=filter_var($_GET['offset']??0,FILTER_VALIDATE_INT);
        if ($offset===false || $offset<0) throw new BusinessError('Invalid offset.');
        $result=orders_data((int)$user['id'],$offset);
    } elseif ($view==='transfers') $result=transfers_data();
    elseif ($view==='statistics') {
        foreach (['start','end'] as $key) {
            if (isset($_GET[$key]) && !is_string($_GET[$key])) throw new BusinessError('Dates must be text in YYYY-MM-DD format.');
        }
        $start=isset($_GET['start'])&&is_string($_GET['start'])?$_GET['start']:null;
        $end=isset($_GET['end'])&&is_string($_GET['end'])?$_GET['end']:null;
        $result=statistics_data($start,$end);
    }
    else {
        $id=positive_id($_GET['inventory_id']??'');
        $result=['movements'=>rows('SELECT * FROM inventory_movement WHERE inventory_id=? ORDER BY movement_id DESC LIMIT 100',[$id]),'limit'=>100];
    }
    db()->commit();
} catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
json_ok($result);
