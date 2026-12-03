<?php
declare(strict_types=1);
require_once __DIR__.'/cli.php';
require_once __DIR__.'/../lib/performance_indexes.php';
require_once __DIR__.'/../lib/database_files.php';
try {
    $args=array_slice($argv,1);
    if (array_diff($args,['--apply'])) throw new RuntimeException('Usage: php backend/scripts/migrate_performance.php [--apply]');
    $apply=in_array('--apply',$args,true);$preview=migrate_performance_indexes(false);$backup=null;
    if($apply && $preview['statements'])$backup=export_database_file(__DIR__.'/../../tmp/backups/indexes-'.database_config()['name'].'-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sql');
    echo json_encode(($apply?migrate_performance_indexes(true):$preview)+['backup'=>$backup],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
