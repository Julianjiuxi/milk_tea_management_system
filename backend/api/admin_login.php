<?php
declare(strict_types=1);

/**
 * 管理员登录接口  POST /backend/api/admin_login.php
 * 入参：{ "login_name": "...", "password": "..." }（JSON 或表单）
 * 成功：{ ok:true, employee:{...}, redirect:"admin.html" }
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

$loginName = trim((string)($body['login_name'] ?? ''));
$password  = (string)($body['password'] ?? '');

if ($loginName === '' || $password === '') {
    json_fail('Employee login name and password are required.');
}

// 预处理语句查询，杜绝 SQL 注入
$stmt = db()->prepare(
    'SELECT employee_id, login_name, full_name, role, password_hash
       FROM employee
      WHERE login_name = :login_name
      LIMIT 1'
);
$stmt->execute([':login_name' => $loginName]);
$user = $stmt->fetch();

// 统一提示“登录名或密码错误”，不暴露账号是否存在
if (!$user || !password_verify($password, (string)$user['password_hash'])) {
    json_fail('Invalid login name or password.', 401);
}

if ($user['role'] !== 'admin') {
    json_fail('This account has no administrator access.', 403);
}

// 登录成功：重置 session id，防止会话固定攻击
session_regenerate_id(true);
$_SESSION['employee_id'] = (int)$user['employee_id'];
$_SESSION['login_name']  = (string)$user['login_name'];
$_SESSION['role']        = (string)$user['role'];

json_ok([
    'employee' => [
        'employee_id' => (int)$user['employee_id'],
        'login_name'  => $user['login_name'],
        'full_name'   => $user['full_name'],
        'role'        => $user['role'],
    ],
    'redirect' => 'admin.html',
]);
