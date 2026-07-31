<?php
/**
 * 环境配置示例文件 - 复制为 config.php 后填入真实值
 *
 *   cp includes/config.example.php includes/config.php
 *
 * 真实 config.php 已在 .gitignore 中忽略，切勿提交真实密钥。
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
date_default_timezone_set('Asia/Shanghai');

// 网站根路径常量（includes/ 的上一级目录）
define('SITE_ROOT', dirname(__DIR__));
define('DATA_DIR', SITE_ROOT . '/data');
define('UPLOAD_DIR', DATA_DIR . '/uploads');

// ===== MySQL 数据库连接信息（InfinityFree 格式）=====
// 控制台 → MySQL Databases 查看，host 形如 sqlxxx.epizy.com
define('DB_HOST', 'sqlxxx.epizy.com');
define('DB_NAME', 'epiz_xxxx');
define('DB_USER', 'epiz_xxxx');
define('DB_PASS', 'your_password_here');
define('DB_CHARSET', 'utf8mb4');

// ===== API Key 配置（请填入你自己的密钥）=====
define('GEMINI_API_KEY', 'YOUR_GEMINI_API_KEY');
define('QWEATHER_KEY', 'YOUR_QWEATHER_KEY');
define('GITHUB_CLIENT_ID', 'YOUR_GITHUB_CLIENT_ID');
define('GITHUB_CLIENT_SECRET', 'YOUR_GITHUB_CLIENT_SECRET');
