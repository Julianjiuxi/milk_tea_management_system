<?php
declare(strict_types=1);
require_once __DIR__ . '/business.php';

function database_native_program(string $name): string {
    $env = getenv($name === 'mysqldump' ? 'MYSQLDUMP_BIN' : 'MYSQL_BIN');
    $path = $env !== false ? $env : dirname(PHP_BINARY,2) . '/mysql/bin/' . $name . (PHP_OS_FAMILY==='Windows' ? '.exe' : '');
    if (!is_file($path)) throw new RuntimeException("Cannot find $name; set " . ($name==='mysqldump' ? 'MYSQLDUMP_BIN' : 'MYSQL_BIN') . '.');
    return $path;
}

/** Native clients use separate file descriptors, never shell interpolation or password arguments. */
function database_file_process(string $program, array $flags, ?string $input, ?string $output): void {
    $c = database_config();
    $args = [database_native_program($program),'--host='.$c['host'],'--port='.$c['port'],'--user='.$c['user'],'--default-character-set=utf8mb4',...$flags,$c['name']];
    $descriptors = [0=>$input===null ? ['pipe','r'] : ['file',$input,'rb'],
        1=>$output===null ? ['pipe','w'] : ['file',$output,'wb'], 2=>['pipe','w']];
    $environment = getenv(); $environment['MYSQL_PWD'] = $c['pass'];
    $process = proc_open($args,$descriptors,$pipes,null,$environment,['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException("Cannot start $program.");
    if (isset($pipes[0])) fclose($pipes[0]);
    if (isset($pipes[1])) { stream_get_contents($pipes[1]); fclose($pipes[1]); }
    $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process)!==0) throw new RuntimeException("$program failed: " . trim($error));
}

/** One complete, portable SQL file, without CREATE DATABASE or USE of the source database. */
function export_database_file(string $destination): array {
    if (db()->inTransaction()) throw new LogicException('Export only after committed business operations.');
    $dir = dirname($destination);
    if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new RuntimeException('Cannot create export directory.');
    $path = realpath($dir) . DIRECTORY_SEPARATOR . basename($destination);
    if (file_exists($path)) throw new RuntimeException('Export file already exists; choose another path.');
    $temp = $path . '.partial-' . bin2hex(random_bytes(4));
    try {
        database_file_process('mysqldump',['--single-transaction','--quick','--skip-lock-tables','--skip-add-locks',
            '--complete-insert','--hex-blob','--order-by-primary','--skip-comments','--skip-dump-date'],null,$temp);
        if (!is_file($temp) || filesize($temp)===0) throw new RuntimeException('Database export is empty.');
        if (!rename($temp,$path)) throw new RuntimeException('Cannot finalize export.');
    } finally { if (is_file($temp)) unlink($temp); }
    return ['path'=>$path,'bytes'=>filesize($path),'sha256'=>hash_file('sha256',$path)];
}

/** Import into a new, empty target only; supplied dumps may not select another database. */
function import_database_file(string $path): void {
    if (!is_file($path) || rows('SHOW TABLES')) throw new RuntimeException('SQL import needs an existing file and an empty target database.');
    $stream = fopen($path,'rb');
    try {
        while (($line=fgets($stream))!==false) {
            if (preg_match('/^\s*(?:USE\b|(?:CREATE|DROP|ALTER)\s+DATABASE\b)/i',$line)) throw new RuntimeException('Use a portable single-database dump without USE/CREATE/DROP DATABASE statements.');
        }
    } finally { fclose($stream); }
    database_file_process('mysql',['--binary-mode=1'],$path,null);
}
