<?php
declare(strict_types=1);
require_once __DIR__ . '/engine.php';

function sim_write_report(string $path,array $report): void {
    $temp=$path.'.tmp';
    if (file_put_contents($temp,json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n")===false || !rename($temp,$path)) throw new RuntimeException('Cannot save simulation report.');
}

$reportPath=null; $report=[]; $started=microtime(true);
try {
    $config=require __DIR__.'/config.php';
    $options=['source'=>database_config()['name'],'database'=>null,'baseline'=>null,'center'=>null,'dry-run'=>false,'no-export'=>false];
    foreach (array_slice($argv,1) as $arg) {
        if ($arg==='--help' || $arg==='-h') {
            echo "Usage: php sim/run.php --database=NEW_sim_DATABASE [--source=milk_tea_ms | --baseline=PATH.sql]\n";
            echo "  [--orders=50000] [--seed=42] [--start=\"2026-01-01 00:00:00\"] [--center=ID]\n";
            echo "  [--dry-run] [--no-export] [--progress-every=1000]\n";
            echo "Creates a NEW isolated database; never clears or writes the source.\n";
            echo "Default: 50,000 successful orders, drain transfers, validate, export all 17 tables.\n";
            echo "Replay with the saved baseline.sql, the same seed and configuration in another NEW database.\n";
            exit;
        }
        if (in_array($arg,['--dry-run','--no-export'],true)) { $options[substr($arg,2)]=true; continue; }
        if (!preg_match('/^--(database|source|baseline|center|orders|seed|start|progress-every)=(.+)$/sD',$arg,$m)) throw new RuntimeException('Unknown argument: '.$arg);
        [$all,$key,$value]=$m;
        if (in_array($key,['orders','seed','progress-every'],true)) {
            if (!ctype_digit($value) || strlen($value)>10) throw new RuntimeException("Invalid $key.");
            $config[$key==='progress-every' ? 'progress_every' : $key]=(int)$value;
        } elseif ($key==='start') $config['start_time']=business_time($value);
        elseif ($key==='center') $options[$key]=positive_id($value);
        else $options[$key]=$value;
    }
    $target=$options['database'];
    if (!$target || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$target) || !str_contains($target,'_sim') || $target===$options['source']) throw new RuntimeException('Choose a new --database containing _sim, different from the source.');
    if ($config['orders']<1 || $config['orders']>1000000 || $config['seed']<0 || $config['seed']>2147483647 || $config['progress_every']<1) throw new RuntimeException('Orders must be 1–1,000,000; seed 0–2,147,483,647; progress interval positive.');
    $config['start_time']=business_time($config['start_time']);
    foreach (['rate_per_minute','speed_grid_per_minute','dispatch_interval_minutes','max_virtual_days','max_attempts_per_order'] as $key) if ($config[$key]<=0) throw new RuntimeException("$key must be positive.");
    if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D',$config['open']) || !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D',$config['close']) || $config['open']>=$config['close']) throw new RuntimeException('Use a valid same-day business window.');
    if (fixed_units($config['center_low'],3,true)>=fixed_units($config['center_reset'],3,true)) throw new RuntimeException('Center reset must exceed its low-water mark.');
    $source=$options['baseline']===null ? $options['source'] : null;
    if ($source!==null && !preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$source)) throw new RuntimeException('Invalid source database.');
    if ($options['baseline']!==null && !is_file($options['baseline'])) throw new RuntimeException('Baseline SQL file does not exist.');
    database_native_program('mysqldump'); database_native_program('mysql');
    putenv('DB_NAME='.$target);
    if ($options['dry-run']) {
        $server=connect_database(false); $q=$server->prepare('SELECT COUNT(*) AS n FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?'); $q->execute([$target]);
        if ((int)$q->fetch()['n']!==0) throw new RuntimeException('Target already exists.');
        $preview=['dry_run'=>true,'database'=>$target,'source'=>$source,'baseline'=>$options['baseline'],'configuration'=>$config];
        if ($source!==null) foreach (['customer','store','employee','inventory'] as $table) $preview['source_counts'][$table]=(int)$server->query("SELECT COUNT(*) AS n FROM `$source`.`$table`")->fetch()['n'];
        echo json_encode($preview,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),"\n"; exit;
    }
    $directory=__DIR__.'/runs/'.$target;
    if (file_exists($directory)) throw new RuntimeException('Run directory already exists; choose a new target database.');
    // No DROP, TRUNCATE or history deletion is offered by this runner.
    sim_create_database($target);
    if (!mkdir($directory,0700,true)) throw new RuntimeException('Cannot create run directory.');
    $directory=realpath($directory); $reportPath=$directory.'/report.json';
    $report=['status'=>'preparing','database'=>$target,'source_database'=>$source,'configuration'=>$config,
        'wall_started_at'=>date(DATE_ATOM),'php_version'=>PHP_VERSION,'server_version'=>row('SELECT VERSION() AS version')['version'],
        'code_sha256'=>[]];
    foreach (['engine.php','random.php','database.php','config.php','../backend/lib/business.php','../sql/01_schema.sql'] as $file) $report['code_sha256'][$file]=hash_file('sha256',__DIR__.'/'.$file);
    sim_write_report($reportPath,$report);
    if ($options['baseline']!==null) {
        import_database_file($options['baseline']);
        $report['replayed_baseline']=['path'=>realpath($options['baseline']),'sha256'=>hash_file('sha256',$options['baseline'])];
    } else $report['copied_rows']=sim_copy_baseline($source,$config['start_time']);
    $context=sim_preflight($config,$options['center']);
    $report['configuration']['center_id']=(int)$context['center']['location_id'];
    $report['baseline']=export_database_file($directory.'/baseline.sql');
    $report['baseline_fingerprints']=sim_fingerprints();
    $report['status']='running'; sim_write_report($reportPath,$report);
    $simulation=new OfflineSimulation($config,$context,$directory.'/rejected-orders.jsonl');
    $report['simulation']=$simulation->run(function(array $progress) use (&$report,$reportPath,$started): void {
        $progress['elapsed_seconds']=round(microtime(true)-$started,3);
        $report['progress']=$progress; sim_write_report($reportPath,$report);
        fwrite(STDERR,json_encode($progress,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n");
    });
    $report['status']='validating'; sim_write_report($reportPath,$report);
    $report['validation']=sim_validate($config);
    if (!$report['validation']['passed']) throw new RuntimeException('Final invariants failed: '.json_encode($report['validation']['checks']));
    $report['fingerprints']=sim_fingerprints();
    if (!$options['no-export']) $report['export']=export_database_file($directory.'/dataset.sql');
    $report['status']='completed'; $report['elapsed_seconds']=round(microtime(true)-$started,3); $report['wall_finished_at']=date(DATE_ATOM);
    sim_write_report($reportPath,$report);
    echo json_encode(['status'=>$report['status'],'database'=>$target,'report'=>$reportPath,'simulation'=>$report['simulation'],
        'validation'=>$report['validation'],'export'=>$report['export']??null,'elapsed_seconds'=>$report['elapsed_seconds']],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),"\n";
} catch (Throwable $e) {
    if ($reportPath!==null) {
        $report['status']='failed'; $report['error']=$e->getMessage(); $report['elapsed_seconds']=round(microtime(true)-$started,3);
        try { sim_write_report($reportPath,$report); } catch (Throwable $ignored) {}
    }
    fwrite(STDERR,'Simulation failed: '.$e->getMessage()."\n"); exit(1);
}
