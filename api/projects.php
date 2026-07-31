<?php
/**
 * 项目 API
 *
 * GET    : 列出项目（按 sort_order 排序）
 * POST   : 批量保存项目（接收 { projects: [...] } 或数组，全量覆盖）
 * DELETE : 删除项目（?id=xxx）
 *
 * tags 字段在 DB 中以 JSON 数组字符串存储，对外返回时还原为数组。
 */

require_once __DIR__ . '/../includes/helpers.php';

set_cors();

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$pdo = db();

/**
 * 还原单个项目的 tags 为数组
 */
function normalize_project(&$p) {
    if (!is_array($p)) {
        return;
    }
    $p['tags'] = (!empty($p['tags'])) ? json_decode($p['tags'], true) : [];
    if (!is_array($p['tags'])) {
        $p['tags'] = [];
    }
    // 对外字段名兼容原前端：githubUrl
    $p['githubUrl'] = isset($p['github_url']) ? $p['github_url'] : '';
}

if ($method === 'GET') {
    $stmt = $pdo->query('SELECT * FROM projects ORDER BY sort_order ASC, id ASC');
    $projects = $stmt->fetchAll();
    foreach ($projects as &$p) {
        normalize_project($p);
    }
    unset($p);
    json_response($projects);
} elseif ($method === 'POST') {
    $input = get_input();

    // 兼容两种输入：{ projects: [...] } 或直接 [...]
    if (isset($input['projects']) && is_array($input['projects'])) {
        $projects = $input['projects'];
    } elseif (array_keys($input) === range(0, count($input) - 1)) {
        // 纯索引数组
        $projects = $input;
    } else {
        json_error('Expected projects array');
    }

    // 全量覆盖：清空后重新插入
    $pdo->exec('TRUNCATE TABLE projects');

    $stmt = $pdo->prepare(
        'INSERT INTO projects (name, description, icon, github_url, tags, sort_order)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    $sort = 0;
    foreach ($projects as $proj) {
        $tags = isset($proj['tags']) ? $proj['tags'] : [];
        if (is_array($tags)) {
            $tagsJson = json_encode(array_values($tags), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $tagsJson = (string) $tags;
        }

        $stmt->execute([
            (string) ($proj['name'] ?? ''),
            (string) ($proj['description'] ?? ''),
            (string) ($proj['icon'] ?? ''),
            (string) ($proj['githubUrl'] ?? $proj['github_url'] ?? ''),
            $tagsJson,
            isset($proj['sortOrder']) ? (int) $proj['sortOrder'] : $sort,
        ]);
        $sort++;
    }

    // 返回保存后的完整列表
    $rows = $pdo->query('SELECT * FROM projects ORDER BY sort_order ASC, id ASC')->fetchAll();
    foreach ($rows as &$p) {
        normalize_project($p);
    }
    unset($p);
    json_response(['success' => true, 'projects' => $rows]);
} elseif ($method === 'DELETE') {
    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if ($id <= 0) {
        json_error('Valid id is required');
    }

    $stmt = $pdo->prepare('DELETE FROM projects WHERE id = ?');
    $stmt->execute([$id]);

    json_response(['success' => true, 'deleted' => $stmt->rowCount()]);
} else {
    json_error('Method not allowed', 405);
}
