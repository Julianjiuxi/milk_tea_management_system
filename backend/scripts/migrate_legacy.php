<?php
require_once __DIR__.'/cli.php';
try {
    $pdo=db();
    $allowed=['customer','employee','store','ingredient','product','recipe','store_ingredient'];
    $tables=array_column($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM),0);
    if (!$tables || array_diff($tables,$allowed) || !in_array('employee',$tables,true)) {
        throw new RuntimeException('This migration only accepts the original legacy schema. It never resets an ER-aligned database.');
    }
    $data=[];
    foreach ($tables as $table) {
        $data[$table]=rows("SELECT * FROM `$table`");
        echo $table . ': ' . count($data[$table]) . " rows\n";
    }
    echo "Plan: preserve all customer/employee IDs and password hashes; clear legacy catalogue/stock; assign existing employees to one real store.\n";
    if (!in_array('--apply',$argv,true)) { echo "Dry run only. Re-run with --apply to execute. Stop the Web server during migration.\n"; exit; }
    $location=initial_location();
    if ($location['grid_x']===false || $location['grid_y']===false) throw new RuntimeException('Invalid grid coordinates.');
    $directory=__DIR__.'/../../tmp';
    if (!is_dir($directory)) mkdir($directory,0700,true);
    $backup=$directory.'/legacy-backup-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sql';
    $sql="-- Restore into a separate empty database; this backup contains account hashes.\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n";
    foreach ($tables as $table) {
        $ddl=$pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
        $sql.=$ddl.";\n";
        foreach ($data[$table] as $record) {
            $columns=implode(',',array_map(fn($x)=>"`$x`",array_keys($record)));
            $values=implode(',',array_map(fn($x)=>$x===null?'NULL':$pdo->quote((string)$x),array_values($record)));
            $sql.="INSERT INTO `$table` ($columns) VALUES ($values);\n";
        }
    }
    $sql.="SET FOREIGN_KEY_CHECKS=1;\n";
    if (file_put_contents($backup,$sql,LOCK_EX)!==strlen($sql)) throw new RuntimeException('Backup failed; no tables were changed.');
    echo "Backup: $backup\n";
    // DDL auto-commits in MariaDB/MySQL. The verified backup precedes any deletion.
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($tables as $table) $pdo->exec("DROP TABLE `$table`");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    install_schema($pdo);
    business_transaction(function() use ($location,$data) {
        $store=create_initial_store($location);
        foreach ($data['customer']??[] as $c) execute_sql('INSERT INTO customer(customer_id,name,phone,password_hash) VALUES(?,?,?,?)',
            [$c['customer_id'],$c['full_name']??$c['name'],$c['phone'],$c['password_hash']]);
        foreach ($data['employee'] as $e) execute_sql('INSERT INTO employee(employee_id,store_id,name,login_name,password_hash,role) VALUES(?,?,?,?,?,?)',
            [$e['employee_id'],$store,$e['full_name']??$e['name'],$e['login_name'],$e['password_hash'],$e['role']]);
    });
    echo "Migration complete. Accounts preserved; business data starts empty except your real store.\n";
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage()."\n"); exit(1); }
