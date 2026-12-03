<?php
declare(strict_types=1);

/**
 * 会话检查接口  GET /backend/api/session_check.php
 * 供页面登录守卫调用：已登录返回统一身份，未登录返回 401。
 * user.role ∈ {admin, staff, customer}
 */

require_once __DIR__ . '/../lib/bootstrap.php';

app_session_start();

$user = $_SESSION['user'] ?? null;

if (!is_array($user) || empty($user['role'])) {
    json_fail('Not authenticated.', 401);
}

json_ok(['user' => $user]);
