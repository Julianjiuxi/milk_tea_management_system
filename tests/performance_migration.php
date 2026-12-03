<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/scripts/cli.php';
require_once __DIR__.'/../backend/lib/performance_indexes.php';
$name=database_config()['name'];if(!str_ends_with($name,'_test'))throw new RuntimeException('Use a disposable _test database.');
$server=connect_database(false);$server->exec("DROP DATABASE IF EXISTS `$name`");$server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$p=[];$proc=proc_open(['git','show','cf07f9b:sql/01_schema.sql'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$p,dirname(__DIR__));fclose($p[0]);$schema=stream_get_contents($p[1]);$error=stream_get_contents($p[2]);fclose($p[1]);fclose($p[2]);if(proc_close($proc)!==0)throw new RuntimeException($error);
$schema=preg_replace('/^CREATE DATABASE[^;]+;\s*|^USE milk_tea_ms;\s*/m','',$schema);$schema=preg_replace('/^[ \t]*--.*$/m','',$schema);
foreach(explode(';',$schema) as $statement)if(trim($statement)!=='')db()->exec($statement);
execute_sql('INSERT INTO customer(name,phone,password_hash) VALUES(?,?,?)',['Retained customer','12345678901','test']);
$before=rows('SELECT * FROM customer');$first=migrate_performance_indexes(true);$second=migrate_performance_indexes(true);
if(!$first['statements']||$second['statements']||rows('SELECT * FROM customer')!==$before)throw new RuntimeException('Upgrade/idempotence/preservation failed.');
foreach(performance_indexes() as $table=>$indexes)foreach($indexes as $index=>$columns){$actual=array_column(rows("SHOW INDEX FROM `$table` WHERE Key_name=?",[$index]),'Column_name');if($actual!==$columns)throw new RuntimeException('Wrong index definition.');}
echo "PASS: old implicit FK indexes, idempotent upgrade, exact index definitions and preserved business data.\n";
