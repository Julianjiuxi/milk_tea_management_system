<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Shanghai');
require_once __DIR__ . '/business.php';
require_once __DIR__ . '/deployment.php';
$GLOBALS['request_started_at'] = microtime(true);
if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    set_exception_handler(function (Throwable $e): void {
        if ($e instanceof BusinessError) json_fail($e->getMessage(), $e->getCode() ?: 400, $e->details);
        if ($e instanceof PDOException && $e->getCode() === '23000') json_fail('A unique value or relationship conflicts with an existing record.', 409);
        error_log((string)$e);
        json_fail('Database operation failed. Check the database service, schema and server log.', 503);
    });
}

function require_user(?string $role = null): array {
    app_session_start();
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) json_fail('Please log in.', 401);
    if (($user['type'] ?? '') === 'employee') {
        $fresh = row('SELECT employee_id AS id,name,role,login_name AS login FROM employee WHERE employee_id=?', [$user['id']]);
        if ($fresh) $fresh['type'] = 'employee';
    } else {
        $fresh = row('SELECT customer_id AS id,name,phone AS login FROM customer WHERE customer_id=?', [$user['id']]);
        if ($fresh) { $fresh['type'] = 'customer'; $fresh['role'] = 'customer'; }
    }
    if (!$fresh) { unset($_SESSION['user']); json_fail('Please log in again.', 401); }
    $_SESSION['user'] = $fresh;
    if ($role !== null && $fresh['role'] !== $role) json_fail('Permission denied.', 403);
    return $fresh;
}
function json_body(): array {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_fail('Method not allowed.', 405);
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) json_fail('Send application/json.', 415);
    $input = file_get_contents('php://input', false, null, 0, 1048577);
    if (strlen($input) > 1048576) json_fail('Request too large.', 413);
    $body = json_decode($input, true);
    if (!is_array($body)) json_fail('Invalid JSON.');
    return $body;
}

/**
 * 后端公共引导：会话、JSON 响应。
 * 所有 API 入口应先 require 本文件。
 */

/** 启动会话（幂等）。cookie 设 HttpOnly 与 SameSite，降低劫持风险。 */
function app_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // 会话文件落在项目 tmp/sessions/ 下：php.ini 默认的 "\xampp\tmp" 在受限环境下可能不可写，
    // 会导致 session 无法持久化（登录成功但下一请求读不到会话，被守卫弹回登录页）。
    $sessionDir = __DIR__ . '/../../tmp/sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0700, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }
    // Isolate sessions between this project and its independent test databases.
    $config = database_config();
    $scope = __DIR__ . '|' . $config['host'] . '|' . $config['port'] . '|' . $config['name'];
    session_name('milk_tea_' . substr(hash('sha256', $scope), 0, 16));
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'path'     => '/',
    ]);
    session_start();
    $scopeHash = hash('sha256', $scope);
    if (($_SESSION['app_scope'] ?? null) !== $scopeHash) {
        $_SESSION = ['app_scope' => $scopeHash];
        session_regenerate_id(true);
    }
}

/** 输出成功 JSON 并结束请求。 */
function json_ok(array $data = []): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => true, 'query_ms'=>round($GLOBALS['query_ms']??0,2), 'elapsed_ms'=>round((microtime(true)-$GLOBALS['request_started_at'])*1000,2)] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** 输出失败 JSON（带 HTTP 状态码）并结束请求。 */
function json_fail(string $message, int $status = 400, array $details = []): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => false, 'error' => $message] + $details, JSON_UNESCAPED_UNICODE);
    exit;
}
