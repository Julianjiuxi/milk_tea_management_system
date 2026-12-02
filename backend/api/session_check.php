<?php
declare(strict_types=1);

/**
 * 会话检查接口  GET /backend/api/session_check.php
 * 供管理页登录守卫调用：已登录返回身份，未登录返回 401。
 */

require_once __DIR__ . '/../lib/bootstrap.php';

app_session_start();

$employeeId = $_SESSION['employee_id'] ?? null;
$role       = $_SESSION['role'] ?? null;

if ($employeeId === null || $role === null) {
    json_fail('Not authenticated.', 401);
}

json_ok([
    'employee' => [
        'employee_id' => (int)$employeeId,
        'login_name'  => (string)($_SESSION['login_name'] ?? ''),
        'role'        => (string)$role,
    ],
]);
