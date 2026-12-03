<?php
declare(strict_types=1);

/**
 * 顾客注册接口  POST /backend/api/customer_signup.php
 * 入参：{ "name":"...", "phone":"...", "password":"...", "password_confirmation":"..." }
 * 成功：{ ok:true, customer:{...}, redirect:"login.html" }
 * 失败：{ ok:false, error:"..." }
 *
 * 说明：本接口在运行时按用户输入执行“参数化 INSERT”，向 customer 表新增一行；
 *      并非调用预写好的 SQL 脚本（脚本只负责建表与初始数据）。
 */

require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../config/database.php';

app_session_start();

// 只接受 POST
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_fail('Method not allowed.', 405);
}
require_writable_application();

// 兼容 JSON body 与传统表单提交
$raw  = file_get_contents('php://input');
$body = json_decode($raw ?: '', true);
if (!is_array($body)) {
    $body = $_POST;
}

// 手机号：去除空格、括号、连字符后保存（与前端归一化规则一致）
$name    = trim((string)($body['name'] ?? ''));
$phone   = preg_replace('/[\s()\-]/', '', (string)($body['phone'] ?? ''));
$password = (string)($body['password'] ?? '');
$confirm  = (string)($body['password_confirmation'] ?? '');

if ($name === '' || mb_strlen($name) > 100) {
    json_fail('Name must contain 1–100 characters.');
}
if (!preg_match('/^\+?\d{7,15}$/', $phone)) {
    json_fail('Please enter a valid phone number.');
}
if (strlen($password) < 6 || strlen($password) > 72) {
    json_fail('Password must contain 6–72 bytes.');
}
if ($password !== $confirm) {
    json_fail('The two passwords do not match.');
}

// 手机号唯一性预检查（数据库层另有 UNIQUE 兜底）
$exists = db()->prepare('SELECT customer_id FROM customer WHERE phone = :phone LIMIT 1');
$exists->execute([':phone' => $phone]);
if ($exists->fetch()) {
    json_fail('This phone number is already registered.', 409);
}

// 参数化 INSERT：SQL 文本固定，值以参数绑定，杜绝注入
$stmt = db()->prepare(
    'INSERT INTO customer (phone, name, password_hash)
     VALUES (:phone, :name, :password_hash)'
);

try {
    $stmt->execute([
        ':phone'         => $phone,
        ':name'     => $name,
        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);
} catch (PDOException $e) {
    // 23000 = 唯一键冲突（并发下预检查可能漏网，这里兜底）
    if ($e->getCode() === '23000') {
        json_fail('This phone number is already registered.', 409);
    }
    throw $e;
}

json_ok([
    'customer' => [
        'customer_id' => (int)db()->lastInsertId(),
        'phone'       => $phone,
        'name'   => $name,
    ],
    'redirect' => 'login.html',
]);
