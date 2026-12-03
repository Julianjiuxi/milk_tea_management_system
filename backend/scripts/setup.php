<?php
require_once __DIR__.'/cli.php';
try {
    $config=database_config(); $server=connect_database(false);
    $server->exec("CREATE DATABASE IF NOT EXISTS `{$config['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $tables=rows('SHOW TABLES');
    if (!$tables) install_schema(db());
    elseif (!row("SHOW TABLES LIKE 'location'")) throw new RuntimeException('Legacy schema detected. Run migrate_legacy.php first.');
    if (row("SELECT employee_id FROM employee WHERE role='admin' LIMIT 1")) {
        echo "An administrator already exists. Nothing changed.\n"; exit;
    }
    $location=initial_location();
    $name=text_value(prompt_value('Administrator name'));
    $login=text_value(prompt_value('Administrator login'),64);
    $password=getenv('APP_ADMIN_PASSWORD');
    if ($password===false) {
        echo "Administrator password (input is visible in this CLI; alternatively set APP_ADMIN_PASSWORD): ";
        $password=rtrim((string)fgets(STDIN),"\r\n");
    }
    if (strlen($password)<6 || strlen($password)>72) throw new RuntimeException('Use a password of 6–72 bytes.');
    business_transaction(function() use ($location,$name,$login,$password) {
        $store=create_initial_store($location);
        execute_sql("INSERT INTO employee(store_id,name,login_name,password_hash,role) VALUES(?,?,?,?,'admin')",
            [$store,$name,$login,password_hash($password,PASSWORD_DEFAULT)]);
    });
    echo "Schema and administrator are ready. No demo customers, drinks, stock or orders were inserted.\n";
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage()."\n"); exit(1); }
