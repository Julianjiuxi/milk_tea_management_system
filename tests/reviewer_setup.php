<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/scripts/cli.php';

// Acceptance test on an expendable imported _review copy. Adds one test admin.
// It never resets the database or changes an existing login.
if (!str_ends_with(database_config()['name'], '_review')) {
    throw new RuntimeException('Run only on an imported, expendable _review database.');
}
$login = 'review_test_' . bin2hex(random_bytes(5));
$secret = bin2hex(random_bytes(12));
$checks = [];
function run_review_helper(array $environment, array $args = []): array {
    $command = [PHP_BINARY, __DIR__ . '/../backend/scripts/create_review_admin.php', ...$args];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null,
        array_merge(getenv(), $environment), ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Could not start reviewer helper.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($process), $output];
}
[$code] = run_review_helper(['DB_NAME' => 'milk_tea_ms', 'APP_REVIEW_PASSWORD' => $secret]);
$checks['normal_database_rejected_before_connecting'] = $code !== 0;
[$code] = run_review_helper(['APP_REVIEW_PASSWORD' => ''], ['--login=' . $login]);
$checks['missing_password_rejected'] = $code !== 0;
$before = (int)row('SELECT COUNT(*) n FROM employee')['n'];
[$code, $output] = run_review_helper(['APP_REVIEW_PASSWORD' => $secret], ['--login=' . $login]);
$record = row('SELECT role,password_hash FROM employee WHERE login_name=?', [$login]);
$checks['one_administrator_created'] = $code === 0 && $record !== null && $record['role'] === 'admin'
    && (int)row('SELECT COUNT(*) n FROM employee')['n'] === $before + 1;
$checks['chosen_password_verifies'] = $record !== null && password_verify($secret, $record['password_hash']);
$checks['password_not_in_output'] = !str_contains($output, $secret);
[$code] = run_review_helper(['APP_REVIEW_PASSWORD' => 'different_password'], ['--login=' . $login]);
$after = row('SELECT password_hash FROM employee WHERE login_name=?', [$login]);
$checks['existing_login_and_password_unchanged'] = $code !== 0 && $after !== null
    && $after['password_hash'] === $record['password_hash']
    && (int)row('SELECT COUNT(*) n FROM employee')['n'] === $before + 1;
$result = ['checks' => $checks, 'passed' => !in_array(false, $checks, true),
    'scope' => 'One new test administrator was added only to the imported review copy.'];
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
if (!$result['passed']) exit(1);
