<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/scripts/cli.php';
require_once __DIR__ . '/../backend/lib/initialization.php';
$config = database_config();
if (!str_ends_with($config['name'], '_test')) throw new RuntimeException('Use a dedicated DB_NAME ending in _test.');
$server = connect_database(false);
$server->exec("DROP DATABASE IF EXISTS `{$config['name']}`");
$server->exec("CREATE DATABASE `{$config['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
install_schema(db());

function check_customers(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $message);
    echo 'PASS: ' . $message . "\n";
}
function reject_customers(callable $fn, string $message): void {
    try { $fn(); } catch (Throwable $e) { check_customers(true,$message); return; }
    throw new RuntimeException('FAIL: ' . $message);
}
function customers_fingerprint(bool $sequences = true): string {
    $hash = hash_init('sha256');
    foreach (rows('SHOW TABLES') as $table) {
        $name = array_values($table)[0];
        hash_update($hash,$name);
        $statement = db()->query("SELECT * FROM `$name` ORDER BY 1,2");
        while ($record = $statement->fetch()) hash_update($hash,json_encode($record,JSON_THROW_ON_ERROR));
    }
    if ($sequences) hash_update($hash,json_encode(rows('SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME',[database_config()['name']])));
    return hash_final($hash);
}
function start_customer_worker(array $args): array {
    $process = proc_open([PHP_BINARY,__DIR__.'/../backend/scripts/generate_data.php',...$args], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start generator process.');
    fclose($pipes[0]); return [$process,$pipes];
}
function finish_customer_worker(array $worker, bool $success = true): array {
    [$process,$pipes] = $worker;
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $code = proc_close($process);
    if (!$success) return ['exit_code'=>$code,'error'=>$error];
    if ($code !== 0) throw new RuntimeException($error);
    return json_decode($output,true,512,JSON_THROW_ON_ERROR);
}

$prepared = prepare_customer_generation([]);
check_customers(count($prepared['template']['first_names'])===60 && count($prepared['template']['surnames'])===60 && count($prepared['names'])===3600, 'Markdown supplies 60 first names, 60 surnames and 3600 combinations');
$again = prepare_customer_generation(['customer_count'=>50001,'batch_size'=>73]);
$identities = []; $phones = []; $prefixCounts = [];
for ($i=0;$i<10000;$i++) {
    $identity = generated_customer_at($prepared,$i);
    if ($identity !== generated_customer_at($again,$i)) throw new RuntimeException('Identity changed with count/batch size.');
    $identities[$identity['name']] = ($identities[$identity['name']]??0)+1;
    $phones[$identity['phone']] = true;
    $prefix = substr($identity['phone'],0,3); $prefixCounts[$prefix] = ($prefixCounts[$prefix]??0)+1;
    if (!preg_match('/^1\d{10}$/D',$identity['phone'])) throw new RuntimeException('Invalid phone format.');
}
check_customers(count($phones)===10000 && count($identities)===3600 && min($identities)===2 && max($identities)===3 && array_unique(array_values($prefixCounts))===[2000], 'ten thousand deterministic identities use unique phones and balanced repeated names');
check_customers(generated_customer_at($prepared,0)['phone']==='13200000000' && generated_customer_at($prepared,4)['phone']==='13500000000' && generated_customer_at($prepared,5)['phone']==='13200000001', 'phone prefixes rotate before the eight-digit sequence increments');
$shifted = prepare_customer_generation(['customer_count'=>5,'phone_start'=>99999999]);
check_customers(generated_customer_at($shifted,4)['phone']==='13599999999', 'the final valid phone sequence is supported');
reject_customers(fn()=>prepare_customer_generation(['customer_count'=>6,'phone_start'=>99999999]), 'phone sequence overflow is rejected');
foreach (['-1','0','1e4','1000001'] as $invalid) reject_customers(fn()=>prepare_customer_generation(['customer_count'=>$invalid]), "invalid count $invalid is rejected");
reject_customers(fn()=>prepare_customer_generation(['batch_size'=>0]), 'zero batch size is rejected');
$tmp = __DIR__.'/../tmp'; if (!is_dir($tmp)) mkdir($tmp,0700,true);
$badFile = tempnam($tmp,'user-check-'); $source = file_get_contents(__DIR__.'/../docs/user-template.md');
try {
    file_put_contents($badFile,str_replace('| William | Mike |','| William | william |',$source));
    reject_customers(fn()=>read_user_template($badFile), 'case-insensitive duplicate pool names are rejected');
    file_put_contents($badFile,str_replace('`186`','`132`',$source));
    reject_customers(fn()=>read_user_template($badFile), 'duplicate prefixes are rejected');
    file_put_contents($badFile,str_replace('英文名（60 个）','英文名（61 个）',$source));
    reject_customers(fn()=>read_user_template($badFile), 'declared pool counts must match their rows');
} finally { unlink($badFile); }

// Existing accounts, including a collision with a planned phone, must remain untouched.
$first = generated_customer_at($prepared,0); $second = generated_customer_at($prepared,1);
$existingHash = password_hash('keep-existing-password',PASSWORD_DEFAULT);
foreach ([['Existing owner',$first['phone']],[$second['name'],$second['phone']],['Outside range','18888888888']] as [$name,$phone]) {
    insert_id('INSERT INTO customer(name,phone,password_hash) VALUES(?,?,?)',[$name,$phone,$existingHash]);
}
$oldAccounts = rows('SELECT * FROM customer ORDER BY customer_id');
$before = customers_fingerprint();
$preview = finish_customer_worker(start_customer_worker(['--module=customers','--customer-count=10000','--dry-run']));
$plan = $preview['modules']['customers'];
check_customers($preview['dry_run'] && $plan['to_insert']===9998 && $plan['created']===0 && $plan['existing_in_range']===2 && $plan['existing_name_differences']===1 && $before===customers_fingerprint(), 'CLI preview preserves every row and sequence and identifies occupied target phones');
$badArgs = finish_customer_worker(start_customer_worker(['--customer-count=10']),false);
check_customers($badArgs['exit_code']!==0 && str_contains($badArgs['error'],'--module=customers') && $before===customers_fingerprint(), 'customer arguments without the module cannot accidentally reset the menu');
$start = microtime(true);
$firstRun = run_data_initialization(['customers']); $created = $firstRun['modules']['customers'];
check_customers($created['created']===9998 && $created['customers_after']===10001 && (int)row('SELECT COUNT(*) AS n FROM location')['n']===0 && count(rows('SHOW TABLES'))===17, 'customer generation works without stores and adds no ER tables');
check_customers($oldAccounts===rows('SELECT * FROM customer WHERE customer_id<=3 ORDER BY customer_id'), 'existing names, passwords and IDs are preserved even when a planned name differs');
$new = row('SELECT * FROM customer WHERE phone=?',[generated_customer_at($prepared,2)['phone']]);
check_customers($new && $new['password_hash']!=='00000000' && password_verify('00000000',$new['password_hash']) && !password_verify('wrong-password',$new['password_hash']), 'new customers use the requested password through the existing password verification contract');
check_customers(!password_verify('00000000',$oldAccounts[0]['password_hash']), 'generation does not reset an existing account to the shared password');
$before = customers_fingerprint();
$rerun = run_data_initialization(['customers'])['modules']['customers'];
check_customers($rerun['created']===0 && $rerun['to_insert']===0 && $before===customers_fingerprint(), 'identical rerun preserves all data, password hashes and auto-increment counters');
run_data_initialization(['customers'],['customer_count'=>100]);
check_customers($before===customers_fingerprint(), 'a smaller target never deletes accounts');
reject_customers(fn()=>execute_sql('INSERT INTO customer(name,phone,password_hash) VALUES(?,?,?)',['Another person',$first['phone'],$existingHash]), 'the phone unique key rejects a conflicting account');

// A late batch error must roll back earlier inserts, while the named lock is released.
$failurePhone = generated_customer_at($prepared,10150)['phone'];
$before = customers_fingerprint(false);
db()->exec("CREATE TRIGGER customer_test_fail BEFORE INSERT ON customer FOR EACH ROW BEGIN IF NEW.phone = '$failurePhone' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Injected late customer failure'; END IF; END");
try {
    reject_customers(fn()=>run_data_initialization(['customers'],['customer_count'=>10300,'batch_size'=>100]), 'failure after an earlier successful batch aborts the entire generation');
    check_customers($before===customers_fingerprint(false), 'late failure leaves no partially inserted customer batch');
} finally { db()->exec('DROP TRIGGER customer_test_fail'); }
$recovered = run_data_initialization(['customers'],['customer_count'=>10300])['modules']['customers'];
check_customers($recovered['created']===300, 'generation can retry after rollback and release of its lock');
$a = start_customer_worker(['--module=customers','--customer-count=12000','--batch-size=500']);
$b = start_customer_worker(['--module=customers','--customer-count=12000','--batch-size=300']);
$a = finish_customer_worker($a)['modules']['customers']; $b = finish_customer_worker($b)['modules']['customers'];
check_customers($a['created']+$b['created']===1700 && (int)row('SELECT COUNT(*) AS n FROM customer')['n']===12001, 'two generators with no locations fill the same range exactly once');
$expanded = finish_customer_worker(start_customer_worker(['--module=customers','--customer-count=50001']))['modules']['customers'];
check_customers($expanded['created']===38001 && $expanded['customers_after']===50002 && (int)row('SELECT COUNT(DISTINCT phone) AS n FROM customer')['n']===50002, 'CLI extension creates more than 50,000 customers with globally unique phones');
check_customers($oldAccounts===rows('SELECT * FROM customer WHERE customer_id<=3 ORDER BY customer_id') && $new===row('SELECT * FROM customer WHERE customer_id=?',[$new['customer_id']]), 'range expansion preserves existing generated and original account identities');
check_customers((int)row('SELECT COUNT(*) AS n FROM customer WHERE CHAR_LENGTH(phone)<>11 OR phone REGEXP \'[^0-9]\'')['n']===0, 'all generated phone values remain canonical digits without display spaces');
check_customers((int)row('SELECT COUNT(*) AS n FROM sales_order')['n']===0 && (int)row('SELECT COUNT(*) AS n FROM inventory')['n']===0 && (int)row('SELECT COUNT(*) AS n FROM transfer')['n']===0, 'customer-only execution leaves orders, stock and transfers alone');
echo 'Customer generation checks completed in ' . $config['name'] . '; elapsed ' . round(microtime(true)-$start,2) . " seconds.\n";
