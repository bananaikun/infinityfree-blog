<?php
/**
 * MySQL PDO 连接（单例模式）
 *
 * 使用方式：
 *   require_once __DIR__ . '/includes/db.php';
 *   $pdo = db();
 *   $stmt = $pdo->prepare('SELECT * FROM posts WHERE slug = ?');
 *   $stmt->execute([$slug]);
 */

require_once __DIR__ . '/config.php';

/**
 * 返回全局唯一的 PDO 实例
 *
 * @return PDO
 */
function db() {
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            // 异常模式：出错抛 PDOException，便于统一捕获
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            // 默认返回关联数组
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // 关闭预处理模拟，使用原生 prepared statement，更安全
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            // 显式设置 utf8mb4，保证中文与 emoji 正常
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (PDOException $e) {
            // 连接失败时返回 500，避免泄露细节
            http_response_code(500);
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['error' => 'Database connection failed']);
            exit;
        }
    }

    return $pdo;
}
