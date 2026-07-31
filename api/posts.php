<?php
/**
 * 文章 API
 *
 * GET    : 列出所有文章（支持 ?slug=xxx 获取单篇）
 * POST   : 新建文章（接收 title/description/content/tags/cover）
 * PUT    : 更新文章（接收 slug + 新数据）
 * DELETE : 删除文章（?slug=xxx）
 *
 * tags 字段在 DB 中以 JSON 数组字符串存储，对外返回时还原为数组。
 */

require_once __DIR__ . '/../includes/helpers.php';

set_cors();

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$pdo = db();

/**
 * 把单篇文章的 tags 字段还原为数组
 */
function normalize_post(&$p) {
    if (!is_array($p)) {
        return;
    }
    $p['tags'] = (!empty($p['tags'])) ? json_decode($p['tags'], true) : [];
    if (!is_array($p['tags'])) {
        $p['tags'] = [];
    }
}

if ($method === 'GET') {
    $slug = isset($_GET['slug']) ? sanitize_slug($_GET['slug']) : '';

    if ($slug !== '') {
        // 获取单篇文章
        $stmt = $pdo->prepare('SELECT * FROM posts WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        $post = $stmt->fetch();
        if (!$post) {
            json_error('Post not found', 404);
        }
        normalize_post($post);
        json_response($post);
    } else {
        // 列出全部文章，按日期倒序
        $stmt = $pdo->query('SELECT * FROM posts ORDER BY date DESC, id DESC');
        $posts = $stmt->fetchAll();
        foreach ($posts as &$p) {
            normalize_post($p);
        }
        unset($p);
        json_response($posts);
    }
} elseif ($method === 'POST') {
    $input = get_input();

    $title = trim((string) ($input['title'] ?? ''));
    if ($title === '') {
        json_error('Title is required');
    }

    // slug：优先使用传入值，否则由 title 生成
    $slug = trim((string) ($input['slug'] ?? ''));
    if ($slug === '') {
        $slug = slugify($title);
    } else {
        $slug = sanitize_slug($slug);
    }

    // 检查 slug 是否已存在
    $check = $pdo->prepare('SELECT id FROM posts WHERE slug = ? LIMIT 1');
    $check->execute([$slug]);
    if ($check->fetch()) {
        // 已存在则追加时间戳保证唯一
        $slug = $slug . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
    }

    // tags 序列化为 JSON
    $tags = isset($input['tags']) ? $input['tags'] : [];
    if (is_array($tags)) {
        $tagsJson = json_encode(array_values($tags), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        $tagsJson = (string) $tags;
    }

    $date = !empty($input['date']) ? $input['date'] : date('Y-m-d H:i:s');
    $status = isset($input['status']) ? $input['status'] : 'published';
    if (!in_array($status, ['published', 'draft'], true)) {
        $status = 'published';
    }

    $stmt = $pdo->prepare(
        'INSERT INTO posts (slug, title, description, content, tags, cover, date, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $slug,
        $title,
        (string) ($input['description'] ?? ''),
        (string) ($input['content'] ?? ''),
        $tagsJson,
        (string) ($input['cover'] ?? ''),
        $date,
        $status,
    ]);

    json_response(['success' => true, 'slug' => $slug, 'id' => (int) $pdo->lastInsertId()], 201);
} elseif ($method === 'PUT') {
    $input = get_input();
    $slug = isset($_GET['slug']) ? sanitize_slug($_GET['slug']) : sanitize_slug((string) ($input['slug'] ?? ''));

    if ($slug === '') {
        json_error('Slug is required');
    }

    // 确认文章存在
    $check = $pdo->prepare('SELECT id FROM posts WHERE slug = ? LIMIT 1');
    $check->execute([$slug]);
    if (!$check->fetch()) {
        json_error('Post not found', 404);
    }

    // 动态构建更新字段
    $fields = [];
    $values = [];

    $map = [
        'title'       => 'title',
        'description' => 'description',
        'content'     => 'content',
        'cover'       => 'cover',
        'date'        => 'date',
        'status'      => 'status',
    ];
    foreach ($map as $inputKey => $col) {
        if (array_key_exists($inputKey, $input)) {
            $fields[] = "`$col` = ?";
            $values[] = $input[$inputKey];
        }
    }

    // tags 单独处理（JSON 序列化）
    if (array_key_exists('tags', $input)) {
        $tags = $input['tags'];
        if (is_array($tags)) {
            $tagsJson = json_encode(array_values($tags), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $tagsJson = (string) $tags;
        }
        $fields[] = "`tags` = ?";
        $values[] = $tagsJson;
    }

    // 如果同时修改了 slug，确保新 slug 唯一
    if (array_key_exists('slug', $input) && $input['slug'] !== '' && $input['slug'] !== $slug) {
        $newSlug = sanitize_slug((string) $input['slug']);
        $dup = $pdo->prepare('SELECT id FROM posts WHERE slug = ? AND slug <> ? LIMIT 1');
        $dup->execute([$newSlug, $slug]);
        if ($dup->fetch()) {
            json_error('Slug already exists', 409);
        }
        $fields[] = "`slug` = ?";
        $values[] = $newSlug;
        $slug = $newSlug;
    }

    if (empty($fields)) {
        json_error('Nothing to update');
    }

    $values[] = $slug;
    $sql = 'UPDATE posts SET ' . implode(', ', $fields) . ' WHERE slug = ?';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);

    json_response(['success' => true, 'slug' => $slug]);
} elseif ($method === 'DELETE') {
    $slug = sanitize_slug((string) ($_GET['slug'] ?? ''));
    if ($slug === '') {
        json_error('Slug is required');
    }

    $stmt = $pdo->prepare('DELETE FROM posts WHERE slug = ?');
    $stmt->execute([$slug]);

    json_response(['success' => true, 'deleted' => $stmt->rowCount()]);
} else {
    json_error('Method not allowed', 405);
}
