<?php
declare(strict_types=1);

/**
 * 初始化顾客账号（幂等，可重复执行）。
 * 用法：php backend/scripts/seed_customer.php
 */

require_once __DIR__ . '/../config/database.php';

$phone    = '18888888888';
$fullName = 'Demo Customer';
$password = '88888888';

$stmt = db()->prepare(
    'INSERT INTO customer (phone, full_name, password_hash)
     VALUES (:phone, :full_name, :password_hash)
     ON DUPLICATE KEY UPDATE
       full_name     = VALUES(full_name),
       password_hash = VALUES(password_hash)'
);

$stmt->execute([
    ':phone'         => $phone,
    ':full_name'     => $fullName,
    ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
]);

echo "Seeded customer: {$phone}\n";
