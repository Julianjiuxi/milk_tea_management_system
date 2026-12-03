<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/lib/queries.php';
if(!str_contains(database_config()['name'],'_sim_')||!str_ends_with(database_config()['name'],'_test'))throw new RuntimeException('Use the performance test copy.');
// The baseline is the repository revision preceding this optimization, not SQL
// reconstructed from the optimized implementation. git is read-only here.
$pipes=[];$process=proc_open(['git','show','cf07f9b:backend/lib/queries.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));
fclose($pipes[0]);$source=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($process)!==0)throw new RuntimeException($error);
$source=str_replace("__DIR__ . '/business.php'",var_export(realpath(__DIR__.'/../backend/lib/business.php'),true),$source);
foreach(['catalog_data','orders_data','transfers_data','statistics_date','statistics_data'] as $name)$source=preg_replace('/\b'.$name.'\b/','baseline_'.$name,$source);
$path=__DIR__.'/../tmp/performance-baseline.php';file_put_contents($path,$source);require $path;
function canonical_rows(array $rows):array{$rows=array_map(function($r){ksort($r);return $r;},$rows);usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));return $rows;}
$checks=[];db()->beginTransaction();
try{
    foreach(['day'=>['2026-02-01','2026-02-01'],'week'=>['2026-02-01','2026-02-07'],'month'=>['2026-02-01','2026-02-28'],'year'=>['2026-01-01','2026-12-31'],'empty'=>['2025-01-01','2025-01-31']] as $name=>$range){
        $before=baseline_statistics_data(...$range);$after=statistics_data(...$range);unset($after['drinks']);
        foreach(['sales','inventory','movements','transfers'] as $key){$before[$key]=canonical_rows($before[$key]);$after[$key]=canonical_rows($after[$key]);}
        $checks[$name]=['identical'=>$before===$after,'sha256'=>hash('sha256',json_encode($after))];
    }
    db()->commit();
}catch(Throwable $e){db()->rollBack();throw $e;}
file_put_contents(__DIR__.'/../docs/evidence/statistics-equivalence.json',json_encode(['baseline_commit'=>'cf07f9b','database'=>database_config()['name'],'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
echo json_encode($checks,JSON_PRETTY_PRINT),"\n";
foreach($checks as $check)if(!$check['identical'])exit(1);
