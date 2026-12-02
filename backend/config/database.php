<?php
declare(strict_types=1);

/**
 * 数据库连接配置与 PDO 单例。
 * 目标环境：XAMPP 本地默认（MySQL/MariaDB，root 无密码）。
 * 若你的环境不同，改下面的常量即可；生产环境建议改用环境变量。
 */

const DB_HOST    = '127.0.0.1';
const DB_PORT    = 3306;
const DB_NAME    = 'milk_tea_ms';
const DB_USER    = 'root';
const DB_PASS    = '';
const DB_CHARSET = 'utf8mb4';

/**
 * 返回进程内全局唯一的 PDO 连接（惰性初始化）。
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
    );

    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // 出错抛异常，便于定位
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // 默认关联数组
        PDO::ATTR_EMULATE_PREPARES   => false,                  // 使用真正的预处理，杜绝注入
    ]);

    return $pdo;
}
