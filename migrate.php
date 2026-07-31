<?php
/**
 * 数据迁移脚本 migrate.php
 *
 * 从原 Next.js 博客（XHBlogs）的 JSON / Markdown 文件导入数据到 MySQL。
 *
 * 数据来源（位于 ../XHBlogs/）：
 *   - data/siteConfig.json    → config 表（站点配置，逐 key 写入）
 *   - data/announcement.json  → announcements 表（单条语义，清空后插入）
 *   - data/projects.json      → projects 表（清空后批量插入）
 *   - data/urge_server.json   → urge_server 表（从 history 数组导入每条记录）
 *   - data/friends.ts         → friends 表（解析 TS 导出的数组）
 *   - posts/*.md              → posts 表（解析 frontmatter + 正文）
 *   - chatters/*.md           → chatters 表（解析 frontmatter + 正文）
 *
 * 使用方法：浏览器访问 https://站点/migrate.php 即可执行。
 * 每步会实时输出成功/失败状态，最后显示统计。
 *
 * 注意：路径基于 __DIR__ 相对定位，兼容 InfinityFree 环境。
 */

require_once __DIR__ . '/includes/helpers.php';

$pdo = db();

/* 源数据根目录（XHBlogs 与本项目同级） */
$srcRoot = realpath(__DIR__ . '/../XHBlogs');

/* 迁移统计 */
$stats = [
    'config'        => 0,
    'announcements' => 0,
    'projects'      => 0,
    'urge_server'   => 0,
    'friends'       => 0,
    'posts'         => 0,
    'chatters'      => 0,
];

/* ============================================================
 * 辅助函数
 * ============================================================ */

/**
 * 解析 Markdown 文件的 frontmatter，返回 [元数据数组, 正文]
 * 兼容 `---\n...\n---\n` 包裹的 YAML 头
 *
 * @param string $content 文件完整内容
 * @return array [{元数据}, {正文}]
 */
function parse_frontmatter($content) {
    // 匹配开头的 --- ... ---
    if (preg_match('/^---\s*\n(.*?)\n---\s*\n?(.*)$/s', $content, $m)) {
        return [parse_yaml_simple($m[1]), ltrim($m[2])];
    }
    return [[], $content];
}

/**
 * 极简 YAML 解析器，支持文章 frontmatter 用到的子集：
 *   - key: value（字符串/数字，带或不带引号）
 *   - key: ["a", "b"]（流式数组）
 *   - key:\n- a\n- b（块式数组）
 *
 * @param string $yaml
 * @return array
 */
function parse_yaml_simple($yaml) {
    $data = [];
    $lines = preg_split('/\r?\n/', $yaml);
    $currentKey = null;

    foreach ($lines as $line) {
        // 空行或注释
        if (trim($line) === '' || preg_match('/^\s*#/', $line)) {
            continue;
        }
        // 块式数组项：  - xxx
        if (preg_match('/^\s+-\s+(.*)$/', $line, $m)) {
            if ($currentKey !== null) {
                if (!isset($data[$currentKey]) || !is_array($data[$currentKey])) {
                    $data[$currentKey] = [];
                }
                $data[$currentKey][] = parse_scalar(trim($m[1]));
            }
            continue;
        }
        // key: value
        if (preg_match('/^([a-zA-Z0-9_]+):\s*(.*)$/', $line, $m)) {
            $key = $m[1];
            $val = rtrim($m[2]);
            if ($val === '') {
                // 空值，可能是块式数组开头
                $data[$key] = [];
                $currentKey = $key;
            } else {
                $data[$key] = parse_value($val);
                $currentKey = null;
            }
        }
    }
    return $data;
}

/**
 * 解析 YAML 值（支持流式数组与标量）
 */
function parse_value($val) {
    $val = trim($val);
    // 流式数组 ["a", "b"] 或 [a, b]
    if (strlen($val) > 0 && $val[0] === '[' && substr($val, -1) === ']') {
        $inner = trim(substr($val, 1, -1));
        if ($inner === '') {
            return [];
        }
        // 用正则提取每个元素（支持单/双引号与裸值）
        preg_match_all('/"([^"]*)"|\'([^\']*)\'|([^,\s]+)/', $inner, $matches, PREG_SET_ORDER);
        $arr = [];
        foreach ($matches as $mt) {
            if ($mt[1] !== '')      $arr[] = $mt[1];
            elseif ($mt[2] !== '')  $arr[] = $mt[2];
            else                    $arr[] = trim($mt[3]);
        }
        return $arr;
    }
    return parse_scalar($val);
}

/**
 * 解析标量：去掉首尾配对引号
 */
function parse_scalar($val) {
    $val = trim($val);
    if (strlen($val) >= 2) {
        if ($val[0] === '"' && substr($val, -1) === '"') return substr($val, 1, -1);
        if ($val[0] === "'" && substr($val, -1) === "'") return substr($val, 1, -1);
    }
    return $val;
}

/**
 * 把 ISO8601 / 日期字符串 / 时间戳转换为 MySQL DATETIME（Y-m-d H:i:s）
 * 空值返回 null
 */
function to_datetime($val) {
    if ($val === null || $val === '') return null;
    $ts = is_numeric($val) ? (int) $val : strtotime($val);
    if ($ts === false) return null;
    return date('Y-m-d H:i:s', $ts);
}

/**
 * 解析 friends.ts 文件内容，提取友链数组
 * 兼容 TS 语法（export const xxx: Type[] = [ ... ]）与尾随逗号
 *
 * @param string $content
 * @return array
 */
function parse_friends_ts($content) {
    // 定位赋值 = 后的数组起始 [，跳过类型声明里的 []（如 Friend[]）
    $start = false;
    if (preg_match('/=\s*(\[)/', $content, $m, PREG_OFFSET_CAPTURE)) {
        $start = $m[1][1]; // 第一个捕获组（[）的位置
    } else {
        $start = strpos($content, '[');
    }
    $end = strrpos($content, ']');
    if ($start === false || $end === false || $end <= $start) {
        return [];
    }
    $json = substr($content, $start, $end - $start + 1);
    // 移除尾随逗号（JSON 不允许，TS 允许）
    $json = preg_replace('/,\s*([}\]])/', '$1', $json);

    $data = json_decode($json, true);
    if (is_array($data)) {
        return $data;
    }
    // 回退：用递归正则逐个提取平衡大括号对象
    preg_match_all('/\{(?:[^{}]|(?R))*\}/x', $content, $matches);
    $friends = [];
    foreach ($matches[0] as $objStr) {
        $clean = preg_replace('/,\s*([}\]])/', '$1', $objStr);
        $obj = json_decode($clean, true);
        if (is_array($obj)) {
            $friends[] = $obj;
        }
    }
    return $friends;
}

/**
 * 把数组序列化为 JSON 字符串（用于 DB 的 tags 字段）
 */
function tags_to_json($tags) {
    if (!is_array($tags)) $tags = [];
    return json_encode(array_values($tags), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/* ============================================================
 * 输出 HTML 头部
 * ============================================================ */
@ini_set('zlib.output_compression', '0');
@ini_set('implicit_flush', '1');
ob_implicit_flush(true);

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>数据迁移 · InfinityFree 博客</title>
<style>
    body {
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        min-height: 100vh; margin: 0; padding: 2rem 1rem; color: #2d2d2d;
    }
    .wrap { max-width: 820px; margin: 0 auto; background: rgba(255,255,255,.96);
            border-radius: 18px; box-shadow: 0 20px 60px rgba(0,0,0,.25); padding: 2rem 1.75rem; }
    h1 { margin: 0 0 .25rem; font-size: 1.6rem; background: linear-gradient(135deg,#6366f1,#a855f7);
         -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
    .sub { color: #888; font-size: .85rem; margin-bottom: 1.5rem; }
    .step { margin-bottom: 1.25rem; padding: 1rem 1.1rem; border: 1px solid #eee;
            border-radius: 12px; background: #fafbff; }
    .step h2 { margin: 0 0 .6rem; font-size: 1.05rem; color: #333; }
    .step p { margin: .3rem 0; font-size: .9rem; line-height: 1.5; }
    .ok { color: #16a34a; }
    .fail { color: #dc2626; }
    .info { color: #6366f1; }
    .warn { color: #d97706; }
    .stat-table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
    .stat-table th, .stat-table td { padding: .6rem .8rem; text-align: left; border-bottom: 1px solid #eee; font-size: .9rem; }
    .stat-table th { background: #f3f4ff; color: #555; }
    .stat-num { font-weight: 700; color: #6366f1; }
    .done { text-align: center; padding: 1.5rem; font-size: 1.1rem; font-weight: 600; color: #16a34a; }
    code { background: #f1f5f9; padding: .1em .4em; border-radius: 4px; font-size: .85em; color: #be185d; }
    a.btn { display: inline-block; margin-top: 1rem; padding: .55rem 1.2rem; background: linear-gradient(135deg,#6366f1,#a855f7);
            color: #fff; text-decoration: none; border-radius: 10px; font-size: .9rem; }
</style>
</head>
<body>
<div class="wrap">
    <h1>📦 数据迁移工具</h1>
    <div class="sub">从 Next.js 博客（XHBlogs）导入数据到 InfinityFree · MySQL</div>

    <?php if ($srcRoot === false): ?>
        <div class="step">
            <h2>⚠ 源目录未找到</h2>
            <p class="fail">未在上级目录找到 <code>XHBlogs</code>，请确认该目录与本站点同级存在。</p>
            <p class="info">期望路径：<code><?= htmlspecialchars(__DIR__ . '/../XHBlogs') ?></code></p>
        </div>
        </div></body></html>
        <?php exit; endif; ?>

    <p class="info">源数据目录：<code><?= htmlspecialchars($srcRoot) ?></code></p>

<?php
/* ============================================================
 * 步骤 1：siteConfig.json → config 表
 * ============================================================ */
echo '<div class="step"><h2>1. 导入站点配置 siteConfig.json → config 表</h2>';

try {
    $file = $srcRoot . '/data/siteConfig.json';
    if (!is_file($file)) {
        throw new Exception('文件不存在：data/siteConfig.json');
    }
    $json = file_get_contents($file);
    $cfg = json_decode($json, true);
    if (!is_array($cfg)) {
        throw new Exception('JSON 解析失败');
    }
    // 清空 config 表后逐 key 写入
    $pdo->exec('TRUNCATE TABLE config');
    $count = 0;
    foreach ($cfg as $k => $v) {
        set_config($k, $v);
        $count++;
    }
    $stats['config'] = $count;
    echo '<p class="ok">✓ 导入 ' . $count . ' 项配置</p>';
} catch (Exception $e) {
    echo '<p class="fail">✗ 失败：' . htmlspecialchars($e->getMessage()) . '</p>';
}
echo '</div>';

/* ============================================================
 * 步骤 2：announcement.json → announcements 表
 * ============================================================ */
echo '<div class="step"><h2>2. 导入公告 announcement.json → announcements 表</h2>';

try {
    $file = $srcRoot . '/data/announcement.json';
    if (!is_file($file)) {
        throw new Exception('文件不存在：data/announcement.json');
    }
    $ann = json_decode(file_get_contents($file), true);
    if (!is_array($ann)) {
        throw new Exception('JSON 解析失败');
    }
    // 单条语义：清空后插入一条
    $pdo->exec('TRUNCATE TABLE announcements');

    $scheduledAt = null;
    if (!empty($ann['scheduledEnabled']) && !empty($ann['scheduledAt'])) {
        $scheduledAt = to_datetime($ann['scheduledAt']);
    }
    $stmt = $pdo->prepare(
        'INSERT INTO announcements
            (content, link, style, color_from, color_to, scheduled_at, enabled, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        (string) ($ann['content'] ?? ''),
        (string) ($ann['link'] ?? ''),
        (string) ($ann['style'] ?? 'plain'),
        (string) ($ann['colorFrom'] ?? '#a78bfa'),
        (string) ($ann['colorTo'] ?? '#ec4899'),
        $scheduledAt,
        !empty($ann['enabled']) ? 1 : 0,
        to_datetime($ann['updatedAt'] ?? null) ?: date('Y-m-d H:i:s'),
    ]);
    $stats['announcements'] = 1;
    echo '<p class="ok">✓ 导入 1 条公告</p>';
} catch (Exception $e) {
    echo '<p class="fail">✗ 失败：' . htmlspecialchars($e->getMessage()) . '</p>';
}
echo '</div>';

/* ============================================================
 * 步骤 3：projects.json → projects 表
 * ============================================================ */
echo '<div class="step"><h2>3. 导入项目 projects.json → projects 表</h2>';

try {
    $file = $srcRoot . '/data/projects.json';
    if (!is_file($file)) {
        throw new Exception('文件不存在：data/projects.json');
    }
    $projects = json_decode(file_get_contents($file), true);
    if (!is_array($projects)) {
        throw new Exception('JSON 解析失败');
    }
    $pdo->exec('TRUNCATE TABLE projects');

    $stmt = $pdo->prepare(
        'INSERT INTO projects (name, description, icon, github_url, tags, sort_order)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $sort = 0;
    foreach ($projects as $proj) {
        $stmt->execute([
            (string) ($proj['name'] ?? ''),
            (string) ($proj['description'] ?? ''),
            (string) ($proj['icon'] ?? ''),
            (string) ($proj['githubUrl'] ?? $proj['github_url'] ?? ''),
            tags_to_json($proj['tags'] ?? []),
            $sort,
        ]);
        $sort++;
    }
    $stats['projects'] = $sort;
    echo '<p class="ok">✓ 导入 ' . $sort . ' 个项目</p>';
} catch (Exception $e) {
    echo '<p class="fail">✗ 失败：' . htmlspecialchars($e->getMessage()) . '</p>';
}
echo '</div>';

/* ============================================================
 * 步骤 4：urge_server.json → urge_server 表
 * ============================================================ */
echo '<div class="step"><h2>4. 导入催更记录 urge_server.json → urge_server 表</h2>';

try {
    $file = $srcRoot . '/data/urge_server.json';
    if (!is_file($file)) {
        echo '<p class="warn">⚠ 文件不存在：data/urge_server.json，跳过</p>';
    } else {
        $data = json_decode(file_get_contents($file), true);
        if (!is_array($data)) {
            throw new Exception('JSON 解析失败');
        }
        $pdo->exec('TRUNCATE TABLE urge_server');

        $history = $data['history'] ?? [];
        $stmt = $pdo->prepare(
            'INSERT INTO urge_server (user_fingerprint, created_at) VALUES (?, ?)'
        );
        $count = 0;
        foreach ($history as $h) {
            $stmt->execute([
                (string) ($h['userFingerprint'] ?? ''),
                to_datetime($h['at'] ?? null),
            ]);
            $count++;
        }
        $stats['urge_server'] = $count;
        echo '<p class="ok">✓ 导入 ' . $count . ' 条催更记录</p>';
    }
} catch (Exception $e) {
    echo '<p class="fail">✗ 失败：' . htmlspecialchars($e->getMessage()) . '</p>';
}
echo '</div>';

/* ============================================================
 * 步骤 5：posts/*.md → posts 表
 * ============================================================ */
echo '<div class="step"><h2>5. 导入文章 posts/*.md → posts 表</h2>';

try {
    $dir = $srcRoot . '/posts';
    if (!is_dir($dir)) {
        echo '<p class="warn">⚠ 目录不存在：posts/，跳过</p>';
    } else {
        $pdo->exec('TRUNCATE TABLE posts');
        $stmt = $pdo->prepare(
            'INSERT INTO posts (slug, title, description, content, tags, cover, date, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $files = glob($dir . '/*.md') ?: [];
        $count = 0;
        foreach ($files as $f) {
            $slug = pathinfo($f, PATHINFO_FILENAME);
            $raw = file_get_contents($f);
            list($meta, $body) = parse_frontmatter($raw);

            $stmt->execute([
                $slug,
                (string) ($meta['title'] ?? $slug),
                (string) ($meta['description'] ?? ''),
                $body,
                tags_to_json($meta['tags'] ?? []),
                (string) ($meta['cover'] ?? ''),
                to_datetime($meta['date'] ?? null),
                'published',
            ]);
            $count++;
        }
        $stats['posts'] = $count;
        echo '<p class="ok">✓ 导入 ' . $count . ' 篇文章</p>';
    }
} catch (Exception $e) {
    echo '<p class="fail">✗ 失败：' . htmlspecialchars($e->getMessage()) . '</p>';
}
echo '</div>';

/* ============================================================
 * 步骤 6：chatters/*.md → chatters 表
 * ============================================================ */
echo '<div class="step"><h2>6. 导入杂谈 chatters/*.md → chatters 表</h2>';

try {
    $dir = $srcRoot . '/chatters';
    if (!is_dir($dir)) {
        echo '<p class="warn">⚠ 目录不存在：chatters/，跳过</p>';
    } else {
        $pdo->exec('TRUNCATE TABLE chatters');
        $stmt = $pdo->prepare(
            'INSERT INTO chatters (slug, title, content, tags, mood, cover, date)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        $files = glob($dir . '/*.md') ?: [];
        $count = 0;
        foreach ($files as $f) {
            $slug = pathinfo($f, PATHINFO_FILENAME);
            $raw = file_get_contents($f);
            list($meta, $body) = parse_frontmatter($raw);

            $stmt->execute([
                $slug,
                (string) ($meta['title'] ?? $slug),
                $body,
                tags_to_json($meta['tags'] ?? []),
                (string) ($meta['mood'] ?? ''),
                (string) ($meta['cover'] ?? ''),
                to_datetime($meta['date'] ?? null),
            ]);
            $count++;
        }
        $stats['chatters'] = $count;
        echo '<p class="ok">✓ 导入 ' . $count . ' 篇杂谈</p>';
    }
} catch (Exception $e) {
    echo '<p class="fail">✗ 失败：' . htmlspecialchars($e->getMessage()) . '</p>';
}
echo '</div>';

/* ============================================================
 * 步骤 7：friends.ts → friends 表
 * ============================================================ */
echo '<div class="step"><h2>7. 导入友链 data/friends.ts → friends 表</h2>';

try {
    $file = $srcRoot . '/data/friends.ts';
    if (!is_file($file)) {
        echo '<p class="warn">⚠ 文件不存在：data/friends.ts，跳过</p>';
    } else {
        $content = file_get_contents($file);
        $friends = parse_friends_ts($content);
        $pdo->exec('TRUNCATE TABLE friends');

        $stmt = $pdo->prepare(
            'INSERT INTO friends (name, url, avatar, description, sort_order)
             VALUES (?, ?, ?, ?, ?)'
        );
        $sort = 0;
        foreach ($friends as $fr) {
            $stmt->execute([
                (string) ($fr['name'] ?? ''),
                (string) ($fr['url'] ?? ''),
                (string) ($fr['avatar'] ?? ''),
                (string) ($fr['description'] ?? ''),
                $sort,
            ]);
            $sort++;
        }
        $stats['friends'] = $sort;
        echo '<p class="ok">✓ 导入 ' . $sort . ' 个友链</p>';
    }
} catch (Exception $e) {
    echo '<p class="fail">✗ 失败：' . htmlspecialchars($e->getMessage()) . '</p>';
}
echo '</div>';

/* ============================================================
 * 最终统计
 * ============================================================ */
$total = array_sum($stats);
?>
    <div class="step">
        <h2>📊 迁移统计</h2>
        <table class="stat-table">
            <thead>
                <tr><th>数据类型</th><th>目标表</th><th style="text-align:right">记录数</th></tr>
            </thead>
            <tbody>
                <tr><td>站点配置</td><td><code>config</code></td><td class="stat-num" style="text-align:right"><?= $stats['config'] ?></td></tr>
                <tr><td>公告</td><td><code>announcements</code></td><td class="stat-num" style="text-align:right"><?= $stats['announcements'] ?></td></tr>
                <tr><td>项目</td><td><code>projects</code></td><td class="stat-num" style="text-align:right"><?= $stats['projects'] ?></td></tr>
                <tr><td>催更记录</td><td><code>urge_server</code></td><td class="stat-num" style="text-align:right"><?= $stats['urge_server'] ?></td></tr>
                <tr><td>文章</td><td><code>posts</code></td><td class="stat-num" style="text-align:right"><?= $stats['posts'] ?></td></tr>
                <tr><td>杂谈</td><td><code>chatters</code></td><td class="stat-num" style="text-align:right"><?= $stats['chatters'] ?></td></tr>
                <tr><td>友链</td><td><code>friends</code></td><td class="stat-num" style="text-align:right"><?= $stats['friends'] ?></td></tr>
                <tr style="border-top:2px solid #6366f1;"><td colspan="2" style="font-weight:700">合计</td><td class="stat-num" style="text-align:right"><?= $total ?></td></tr>
            </tbody>
        </table>
    </div>

    <div class="done">✅ 迁移完成喵~ 共导入 <?= $total ?> 条记录</div>
    <p style="text-align:center;">
        <a class="btn" href="/settings/">前往管理后台</a>
        <a class="btn" href="/" style="margin-left:.5rem;">返回首页</a>
    </p>
    <p class="sub" style="margin-top:1rem;text-align:center;">
        提示：迁移脚本可重复执行，每次会先清空目标表再导入。
    </p>

</div>
</body>
</html>
