<?php
declare(strict_types=1);
require_once __DIR__ . '/database.php';
try {
    $options=[];
    foreach (array_slice($argv,1) as $arg) {
        if ($arg==='--help') { echo "Usage: php sim/verify.php --database=TARGET --report=ORIGINAL_REPORT.json [--import=DATASET.sql]\nWith --import, target must be a NEW database containing _sim. Without it, only SELECTs are run.\n"; exit; }
        if (!preg_match('/^--(database|report|import)=(.+)$/sD',$arg,$m)) throw new RuntimeException('Invalid verifier argument.');
        $options[$m[1]]=$m[2];
    }
    if (!isset($options['database'],$options['report']) || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$options['database'])) throw new RuntimeException('Specify --database and --report.');
    $original=json_decode(file_get_contents($options['report']),true,512,JSON_THROW_ON_ERROR);
    if (($original['status']??'')!=='completed') throw new RuntimeException('Use a completed simulation report.');
    putenv('DB_NAME='.$options['database']);
    if (isset($options['import'])) {
        if (!is_file($options['import']) || hash_file('sha256',$options['import'])!==($original['export']['sha256']??null)) throw new RuntimeException('SQL file does not match the completed report.');
        sim_create_database($options['database']); import_database_file($options['import']);
    }
    $validation=sim_validate($original['configuration']);
    $fingerprints=sim_fingerprints(); $same=$fingerprints===$original['fingerprints'];
    $result=['database'=>$options['database'],'imported'=>isset($options['import']),'validation'=>$validation,'all_table_fingerprints_match'=>$same,'passed'=>$validation['passed']&&$same];
    $path=dirname(realpath($options['report'])).'/verification-'.$options['database'].'.json';
    file_put_contents($path,json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
    echo json_encode($result+['verification_report'=>$path],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),"\n";
    if (!$result['passed']) exit(1);
} catch (Throwable $e) { fwrite(STDERR,'Verification failed: '.$e->getMessage()."\n"); exit(1); }
