<?php
declare(strict_types=1);

/**
 * 初始化管理员账号（幂等，可重复执行）。
 * 用法：php backend/scripts/seed_admin.php
 */

require_once __DIR__ . '/../config/database.php';

$loginName = 't330005063';
$fullName  = 'System Administrator';
$password  = '12345678';

$stmt = db()->prepare(
    'INSERT INTO employee (login_name, full_name, role, password_hash)
     VALUES (:login_name, :full_name, :role, :password_hash)
     ON DUPLICATE KEY UPDATE
       full_name     = VALUES(full_name),
       role          = VALUES(role),
       password_hash = VALUES(password_hash)'
);

$stmt->execute([
    ':login_name'    => $loginName,
    ':full_name'     => $fullName,
    ':role'          => 'admin',
    ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
]);

echo "Seeded administrator: {$loginName}\n";
