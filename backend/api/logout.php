<?php
declare(strict_types=1);

/**
 * 退出登录接口  POST /backend/api/logout.php
 * 销毁服务端会话并让浏览器立即失效会话 cookie。
 * 成功：{ ok:true, redirect:"index.html" }
 */

require_once __DIR__ . '/../lib/bootstrap.php';

app_session_start();

// 只接受 POST：避免用 GET（如浏览器预取、图片标签）误触发登出
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_fail('Method not allowed.', 405);
}

// 1) 清空会话里的所有数据（$_SESSION 数组本身不会因为 session_destroy 被清）
$_SESSION = [];

// 2) 让浏览器立即过期会话 cookie（否则该 cookie 还会继续发回服务器）
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,          // 设为过去时间 = 立刻失效
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?: 'Lax',
    ]);
}

// 3) 销毁服务端保存的会话数据（删除服务器上的 session 文件/记录）
session_destroy();

json_ok(['redirect' => 'index.html']);
