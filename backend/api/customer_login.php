<?php
declare(strict_types=1);

/**
 * 顾客登录接口  POST /backend/api/customer_login.php
 * 入参：{ "phone":"...", "password":"..." }（JSON 或表单）
 * 成功：{ ok:true, user:{...}, redirect:"profile.html" }
 * 失败：{ ok:false, error:"..." }
 */

require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../config/database.php';

app_session_start();

// 只接受 POST
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_fail('Method not allowed.', 405);
}

// 兼容 JSON body 与传统表单提交
$raw  = file_get_contents('php://input');
$body = json_decode($raw ?: '', true);
if (!is_array($body)) {
    $body = $_POST;
}

// 手机号：与注册相同的归一化规则
$phone    = preg_replace('/[\s()\-]/', '', (string)($body['phone'] ?? ''));
$password = (string)($body['password'] ?? '');

if ($phone === '' || $password === '') {
    json_fail('Phone number and password are required.');
}

// 预处理语句查询，杜绝 SQL 注入
$stmt = db()->prepare(
    'SELECT customer_id, phone, full_name, password_hash
       FROM customer
      WHERE phone = :phone
      LIMIT 1'
);
$stmt->execute([':phone' => $phone]);
$user = $stmt->fetch();

// 统一提示“手机号或密码错误”，不暴露账号是否存在
if (!$user || !password_verify($password, (string)$user['password_hash'])) {
    json_fail('Invalid phone number or password.', 401);
}

// 登录成功：重置 session id，防止会话固定攻击
session_regenerate_id(true);
$_SESSION['user'] = [
    'id'    => (int)$user['customer_id'],
    'type'  => 'customer',
    'role'  => 'customer',
    'name'  => (string)$user['full_name'],
    'login' => (string)$user['phone'],
];

json_ok([
    'user'     => $_SESSION['user'],
    'redirect' => 'profile.html',
]);
