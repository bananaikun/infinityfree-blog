<?php
/**
 * install.php - 一键安装脚本
 * 读取 schema.sql 并执行，创建数据库表结构
 * 安装完成后请删除此文件
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';

header('Content-Type: text/html; charset=utf-8');

echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>安装脚本</title>";
echo "<style>body{font-family:monospace;padding:2rem;max-width:800px;margin:0 auto;line-height:1.6;} .ok{color:green;} .err{color:red;} .info{color:blue;} h1,h2{color:#333;}</style>";
echo "</head><body>";

echo "<h1>🔧 博客安装脚本</h1>";
echo "<p class='info'>开始执行: " . date('Y-m-d H:i:s') . "</p>";

// 1. 测试数据库连接
echo "<h2>步骤 1: 测试数据库连接</h2>";
try {
    $db = db();
    $version = $db->getAttribute(PDO::ATTR_SERVER_VERSION);
    echo "<p class='ok'>✅ 数据库连接成功！MySQL 版本: " . htmlspecialchars($version) . "</p>";
} catch (Exception $e) {
    echo "<p class='err'>❌ 数据库连接失败: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p class='err'>请检查 includes/config.php 中的数据库配置是否正确。</p>";
    echo "</body></html>";
    exit;
}

// 2. 读取 schema.sql
echo "<h2>步骤 2: 读取 schema.sql</h2>";
$schemaFile = __DIR__ . '/schema.sql';
if (!file_exists($schemaFile)) {
    echo "<p class='err'>❌ schema.sql 文件不存在: $schemaFile</p>";
    echo "</body></html>";
    exit;
}
$sql = file_get_contents($schemaFile);
echo "<p class='ok'>✅ 读取成功，文件大小: " . number_format(strlen($sql)) . " 字节</p>";

// 3. 执行 SQL 语句
echo "<h2>步骤 3: 创建数据库表</h2>";

// 分割 SQL 语句（按分号分割，忽略注释行）
$lines = explode("\n", $sql);
$statements = [];
$currentStmt = "";
$inComment = false;

foreach ($lines as $line) {
    $trimmed = trim($line);

    // 跳过空行
    if ($trimmed === '') {
        continue;
    }

    // 跳行注释
    if (strpos($trimmed, '--') === 0 || strpos($trimmed, '#') === 0) {
        continue;
    }

    // 跳过块注释开始/结束
    if (strpos($trimmed, '/*') === 0) {
        $inComment = true;
        continue;
    }
    if ($inComment && strpos($trimmed, '*/') !== false) {
        $inComment = false;
        continue;
    }
    if ($inComment) {
        continue;
    }

    $currentStmt .= $line . "\n";

    // 如果行以分号结尾，说明语句结束
    if (substr(rtrim($trimmed), -1) === ';') {
        $statements[] = $currentStmt;
        $currentStmt = "";
    }
}

// 添加最后一条语句（如果有）
if (trim($currentStmt) !== '') {
    $statements[] = $currentStmt;
}

echo "<p class='info'>共发现 " . count($statements) . " 条 SQL 语句</p>";

$successCount = 0;
$errorCount = 0;

foreach ($statements as $i => $stmt) {
    $stmt = trim($stmt);
    if ($stmt === '') {
        continue;
    }

    // 提取表名用于显示
    $tableName = '';
    if (preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(\w+)/i', $stmt, $m)) {
        $tableName = $m[1];
    } elseif (preg_match('/CREATE\s+INDEX\s+(\w+)\s+ON\s+(\w+)/i', $stmt, $m)) {
        $tableName = "index {$m[1]} on {$m[2]}";
    }

    try {
        $db->exec($stmt);
        if ($tableName) {
            echo "<p class='ok'>✅ 创建: " . htmlspecialchars($tableName) . "</p>";
        }
        $successCount++;
    } catch (PDOException $e) {
        $errMsg = $e->getMessage();
        // 如果是"已存在"错误，标记为警告
        if (strpos($errMsg, 'already exists') !== false || strpos($errMsg, 'Duplicate') !== false) {
            echo "<p class='info'>⚠️ 已存在: " . htmlspecialchars($tableName) . " (跳过)</p>";
            $successCount++;
        } else {
            echo "<p class='err'>❌ 失败: " . htmlspecialchars($tableName ?: "语句 #" . ($i + 1)) . " - " . htmlspecialchars($errMsg) . "</p>";
            echo "<pre style='background:#f0f0f0;padding:0.5rem;overflow-x:auto;'>" . htmlspecialchars($stmt) . "</pre>";
            $errorCount++;
        }
    }
}

echo "<h2>安装结果</h2>";
echo "<p class='ok'>✅ 成功: $successCount 条</p>";
if ($errorCount > 0) {
    echo "<p class='err'>❌ 失败: $errorCount 条</p>";
} else {
    echo "<p class='ok'>🎉 全部成功！数据库表结构已创建完毕。</p>";
}

// 4. 验证表是否创建成功
echo "<h2>步骤 4: 验证表结构</h2>";
try {
    $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    echo "<p class='info'>数据库中的表:</p>";
    echo "<ul>";
    foreach ($tables as $table) {
        $count = $db->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        echo "<li>" . htmlspecialchars($table) . " ($count 条记录)</li>";
    }
    echo "</ul>";
} catch (Exception $e) {
    echo "<p class='err'>验证失败: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<hr>";
echo "<p class='info'>完成时间: " . date('Y-m-d H:i:s') . "</p>";
echo "<p style='color:red;font-weight:bold;'>⚠️ 安全提醒: 请立即删除 install.php 文件！</p>";
echo "<p><a href='/migrate.php'>下一步: 执行数据迁移 →</a></p>";
echo "</body></html>";
