<?php
/**
 * 公告 API
 *
 * GET    : 获取公告（检查 scheduled_at，未到时间返回空公告）
 * POST   : 保存公告（接收完整公告对象）
 * DELETE : 清空公告
 *
 * 公告表为单条记录语义：POST 时先清空再插入最新一条。
 */

require_once __DIR__ . '/../includes/helpers.php';

set_cors();

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$pdo = db();

// 默认空公告结构（与原 Next.js 版前端字段保持一致）
$empty_announcement = [
    'enabled'          => false,
    'content'          => '',
    'link'             => '',
    'style'            => 'plain',
    'colorFrom'        => '#a78bfa',
    'colorTo'          => '#ec4899',
    'scheduledEnabled' => false,
    'scheduledAt'      => null,
    'updatedAt'        => null,
];

if ($method === 'GET') {
    $stmt = $pdo->query('SELECT * FROM announcements ORDER BY id DESC LIMIT 1');
    $ann = $stmt->fetch();

    if (!$ann) {
        json_response($empty_announcement);
    }

    $scheduledAt = $ann['scheduled_at'];
    $scheduledEnabled = !empty($scheduledAt);

    // 检查定时：未到时间则不返回实际内容
    if ($scheduledEnabled) {
        $ts = strtotime($scheduledAt);
        if ($ts !== false && $ts > time()) {
            json_response(array_merge($empty_announcement, [
                'scheduledEnabled' => true,
                'scheduledAt'      => $scheduledAt,
                'updatedAt'        => $ann['updated_at'],
            ]));
        }
    }

    json_response([
        'id'               => (int) $ann['id'],
        'enabled'          => (bool) $ann['enabled'],
        'content'          => (string) $ann['content'],
        'link'             => (string) $ann['link'],
        'style'            => (string) $ann['style'],
        'colorFrom'        => (string) $ann['color_from'],
        'colorTo'          => (string) $ann['color_to'],
        'scheduledEnabled' => $scheduledEnabled,
        'scheduledAt'      => $scheduledAt,
        'updatedAt'        => $ann['updated_at'],
    ]);
} elseif ($method === 'POST') {
    $input = get_input();

    // 公告为单条语义：清空后插入最新一条
    $pdo->exec('TRUNCATE TABLE announcements');

    // 处理定时：scheduledEnabled 关闭时不存 scheduled_at
    $scheduledEnabled = !empty($input['scheduledEnabled']);
    $scheduledAt = null;
    if ($scheduledEnabled && !empty($input['scheduledAt'])) {
        $scheduledAt = $input['scheduledAt'];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO announcements
            (content, link, style, color_from, color_to, scheduled_at, enabled, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $now = date('Y-m-d H:i:s');
    $stmt->execute([
        (string) ($input['content'] ?? ''),
        (string) ($input['link'] ?? ''),
        (string) ($input['style'] ?? 'plain'),
        (string) ($input['colorFrom'] ?? '#a78bfa'),
        (string) ($input['colorTo'] ?? '#ec4899'),
        $scheduledAt,
        !empty($input['enabled']) ? 1 : 0,
        $now,
    ]);

    json_response(['success' => true, 'updatedAt' => $now]);
} elseif ($method === 'DELETE') {
    $pdo->exec('TRUNCATE TABLE announcements');
    json_response(['success' => true]);
} else {
    json_error('Method not allowed', 405);
}
