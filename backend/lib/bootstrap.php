<?php
declare(strict_types=1);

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
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'path'     => '/',
    ]);
    session_start();
}

/** 输出成功 JSON 并结束请求。 */
function json_ok(array $data = []): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** 输出失败 JSON（带 HTTP 状态码）并结束请求。 */
function json_fail(string $message, int $status = 400): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}
