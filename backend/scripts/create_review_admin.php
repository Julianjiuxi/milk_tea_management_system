<?php
declare(strict_types=1);
require_once __DIR__ . '/cli.php';

// This handover helper only adds a new account to an explicitly named review copy.
// It never changes an existing account, an order, or inventory.
try {
    $options = ['store-id' => '1', 'login' => 'course_reviewer', 'name' => 'Course Reviewer'];
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--help') {
            echo "Usage: php backend/scripts/create_review_admin.php [--store-id=1] [--login=course_reviewer] [--name=NAME]\n";
            echo "Requires DB_NAME ending in _review and APP_REVIEW_PASSWORD (6-72 bytes).\n";
            echo "Adds one administrator to an imported review copy; existing logins are never overwritten.\n";
            exit;
        }
        if (!preg_match('/^--(store-id|login|name)=(.+)$/sD', $arg, $m)) {
            throw new RuntimeException('Unknown argument. Use --help.');
        }
        $options[$m[1]] = $m[2];
    }
    $database = database_config()['name'];
    if (!str_ends_with($database, '_review')) {
        throw new RuntimeException('Use an imported review copy: DB_NAME must end in _review.');
    }
    $password = getenv('APP_REVIEW_PASSWORD');
    if ($password === false || strlen($password) < 6 || strlen($password) > 72) {
        throw new RuntimeException('Set APP_REVIEW_PASSWORD to 6-72 bytes; do not pass it as a command argument.');
    }
    $store = positive_id($options['store-id']);
    $login = text_value($options['login'], 64);
    $name = text_value($options['name']);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if (!row('SELECT store_id FROM store WHERE store_id=?', [$store])) {
            throw new RuntimeException('The selected store does not exist. Import the submission SQL first.');
        }
        if (row('SELECT employee_id FROM employee WHERE login_name=?', [$login])) {
            throw new RuntimeException('This login already exists. No account was changed; choose another login.');
        }
        $id = insert_id("INSERT INTO employee(store_id,name,login_name,password_hash,role) VALUES(?,?,?,?,'admin')",
            [$store, $name, $login, password_hash($password, PASSWORD_DEFAULT)]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    echo "Created reviewer administrator #$id in $database (login: $login).\n";
    echo "The imported baseline now has one additional employee. Verify baseline fingerprints before this step.\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
