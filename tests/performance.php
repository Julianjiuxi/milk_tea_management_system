<?php
declare(strict_types=1);
// Read-only, reproducible query benchmark. Writes only its JSON artifact.
require_once __DIR__.'/../backend/lib/queries.php';
date_default_timezone_set('Asia/Shanghai');
$options=getopt('', ['output:','samples:','phase:']);
$samples=(int)($options['samples']??10);
if ($samples<3 || $samples>100 || !isset($options['output'])) throw new RuntimeException('Usage: php tests/performance.php --output=FILE --phase=before|after --samples=10');
if (!str_contains(database_config()['name'],'_sim_')) throw new RuntimeException('Use a generated _sim_ dataset, preferably its isolated test copy.');
function perf_summary(array $values): array {
    $sorted=$values; sort($sorted); $n=count($sorted);
    return ['samples_ms'=>$values,'median_ms'=>($sorted[intdiv($n-1,2)]+$sorted[intdiv($n,2)])/2,'p95_ms'=>$sorted[(int)ceil($n*.95)-1],'max_ms'=>max($sorted)];
}
function perf_hash(array $data): string {
    // SQL has historically only ordered grouped rows by day. Compare sets, not tie order.
    $normalize=function($value) use (&$normalize) {
        if (!is_array($value)) return $value;
        if (array_is_list($value)) { $value=array_map($normalize,$value); usort($value,fn($a,$b)=>strcmp(json_encode($a),json_encode($b))); }
        else { ksort($value); foreach ($value as &$v) $v=$normalize($v); unset($v); }
        return $value;
    };
    return hash('sha256',json_encode($normalize($data),JSON_THROW_ON_ERROR));
}
$report=['phase'=>$options['phase']??'unspecified','database'=>database_config()['name'],'server'=>row('SELECT VERSION() version')['version'],'php'=>PHP_VERSION,'timestamp'=>date(DATE_ATOM),'samples'=>$samples,'counts'=>[],'cases'=>[]];
foreach (rows('SHOW TABLES') as $table) { $name=array_values($table)[0]; $report['counts'][$name]=(int)row("SELECT COUNT(*) n FROM `$name`")['n']; }
$cases=[];
foreach (['day'=>['2026-02-01','2026-02-01'],'week'=>['2026-02-01','2026-02-07'],'month'=>['2026-02-01','2026-02-28'],'year'=>['2026-01-01','2026-12-31'],'empty'=>['2025-01-01','2025-01-31']] as $name=>$range) $cases['statistics_'.$name]=fn()=>statistics_data(...$range);
$customer=(int)row('SELECT customer_id FROM sales_order GROUP BY customer_id ORDER BY COUNT(*) DESC LIMIT 1')['customer_id'];
$cases['customer_orders']=fn()=>orders_data($customer);
$cases['catalog']=fn()=>catalog_data(true);
$cases['transfers']=fn()=>transfers_data();
foreach ($cases as $name=>$work) {
    $times=[]; $sqlTimes=[]; $hash=null;
    for ($n=0;$n<=$samples;$n++) {
        $GLOBALS['query_ms']=0;
        if ($n===0) $GLOBALS['sql_trace']=[];
        $start=microtime(true); db()->beginTransaction();
        try {$data=$work(); db()->commit();} catch(Throwable $e){db()->rollBack();throw $e;}
        $json=json_encode($data,JSON_THROW_ON_ERROR);
        $elapsed=(microtime(true)-$start)*1000;
        $current=perf_hash($data);
        if ($hash!==null && $hash!==$current) throw new RuntimeException('Unstable results: '.$name);
        $hash=$current;
        if ($n===0) {
            $first=$elapsed; $trace=$GLOBALS['sql_trace'];unset($GLOBALS['sql_trace']);
            $plans=[];
            foreach ($trace as $q) {
                if ($q['ms']<20) continue;
                $plans[]=$q+['explain'=>rows('EXPLAIN '.$q['sql'],$q['args'])];
            }
        } else {$times[]=$elapsed;$sqlTimes[]=$GLOBALS['query_ms'];}
    }
    $report['cases'][$name]=perf_summary($times)+['first_ms'=>$first,'sql'=>perf_summary($sqlTimes),'payload_bytes'=>strlen($json),'result_sha256'=>$hash,'query_count'=>count($trace),'slow_query_plans'=>$plans];
    file_put_contents($options['output'],json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
    echo $name.': '.round($report['cases'][$name]['median_ms'],2)." ms median\n";
}
