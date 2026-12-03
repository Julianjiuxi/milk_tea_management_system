<?php
declare(strict_types=1);
require_once __DIR__.'/../backend/scripts/cli.php';
$config=database_config();
if (!str_ends_with($config['name'],'_test')) throw new RuntimeException('Use an isolated _test database.');
$server=connect_database(false);$server->exec("DROP DATABASE IF EXISTS `{$config['name']}`");
$server->exec("CREATE DATABASE `{$config['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
db()->exec('CREATE TABLE employee(employee_id INT UNSIGNED PRIMARY KEY,full_name VARCHAR(64),login_name VARCHAR(64),password_hash VARCHAR(255),role VARCHAR(16))');
db()->exec('CREATE TABLE customer(customer_id INT UNSIGNED PRIMARY KEY,full_name VARCHAR(64),phone VARCHAR(24),password_hash VARCHAR(255))');
db()->exec('CREATE TABLE store(store_id INT PRIMARY KEY,name VARCHAR(100))');
db()->exec('CREATE TABLE ingredient(ingredient_id INT PRIMARY KEY,name VARCHAR(100))');
db()->exec('CREATE TABLE product(product_id INT PRIMARY KEY,name VARCHAR(100))');
db()->exec('CREATE TABLE recipe(recipe_id INT PRIMARY KEY,product_id INT,ingredient_id INT,qty_per_cup DECIMAL(10,2))');
db()->exec('CREATE TABLE store_ingredient(store_ingredient_id INT PRIMARY KEY,store_id INT,ingredient_id INT,on_hand DECIMAL(10,2))');
$hash=password_hash('test-password',PASSWORD_DEFAULT);
execute_sql("INSERT INTO employee VALUES(42,'Preserved admin','preserved-admin',?,'admin')",[$hash]);
execute_sql("INSERT INTO customer VALUES(75,'Preserved customer','12345678901',?)",[$hash]);
execute_sql("INSERT INTO store VALUES(1,'Legacy demo')");
execute_sql("INSERT INTO ingredient VALUES(1,'Demo ingredient')");
execute_sql("INSERT INTO product VALUES(1,'Demo drink')");
function migrate(array $args,string $input=''): array {
    $pipes=[];$process=proc_open(array_merge([PHP_BINARY,__DIR__.'/../backend/scripts/migrate_legacy.php'],$args),
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fwrite($pipes[0],$input);fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);return [proc_close($process),$stdout,$stderr];
}
[$exit]=migrate([]);
if ($exit!==0 || !row("SHOW TABLES LIKE 'product'")) throw new RuntimeException('Dry run changed the schema.');
[$exit,$out,$err]=migrate(['--apply'],"Actual store\nActual address\n4\n5\n");
if ($exit!==0) throw new RuntimeException($err.$out);
if (count(rows('SHOW TABLES'))!==17 || (int)row('SELECT COUNT(*) n FROM ingredient')['n']!==0) throw new RuntimeException('Legacy demo data not removed.');
if (row('SELECT password_hash FROM employee WHERE employee_id=42')['password_hash']!==$hash ||
    row('SELECT password_hash FROM customer WHERE customer_id=75')['password_hash']!==$hash) throw new RuntimeException('Accounts not preserved.');
if (row('SELECT name FROM location')['name']!=='Actual store') throw new RuntimeException('Initial store missing.');
if (!preg_match('/Backup: (.+)\n/',$out,$m) || !is_file(trim($m[1]))) throw new RuntimeException('Migration backup missing.');
[$exit]=migrate(['--apply']);
if ($exit===0 || count(rows('SHOW TABLES'))!==17) throw new RuntimeException('Aligned schema must reject legacy reset.');
echo "PASS: migration dry run, backup, account preservation, demo removal and repeated-run protection.\n";
