<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/lib/queries.php';
if(!str_contains(database_config()['name'],'_sim_'))throw new RuntimeException('Use the generated performance dataset.');
$GLOBALS['sql_trace']=[];statistics_data('2026-01-01','2026-12-31');$trace=$GLOBALS['sql_trace'];unset($GLOBALS['sql_trace']);
$result=['database'=>database_config()['name'],'server'=>row('SELECT VERSION() version')['version'],'plans'=>[]];
foreach($trace as $query){
    if(!str_starts_with(ltrim($query['sql']),'SELECT'))continue;
    $plan=row('ANALYZE FORMAT=JSON '.$query['sql'],$query['args']);
    $result['plans'][]=['sql'=>$query['sql'],'args'=>$query['args'],'actual_plan'=>json_decode(array_values($plan)[0],true,512,JSON_THROW_ON_ERROR)];
}
$result['allocated_table_bytes']=rows('SELECT TABLE_NAME,DATA_LENGTH,INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME',[database_config()['name']]);
$baseline=getenv('BASELINE_DB');
if($baseline!==false)$result['baseline_allocated_table_bytes']=rows('SELECT TABLE_NAME,DATA_LENGTH,INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME',[$baseline]);
file_put_contents(__DIR__.'/../docs/evidence/query-plans.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");echo count($result['plans'])." MariaDB ANALYZE FORMAT=JSON plans saved.\n";
