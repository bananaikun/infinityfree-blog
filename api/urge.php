<?php
/**
 * 催更计数 API
 *
 * GET  : 返回总催更次数和最近 50 条历史
 * POST : 新增一次催更（接收 userFingerprint）
 */

require_once __DIR__ . '/../includes/helpers.php';

set_cors();

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$pdo = db();

if ($method === 'GET') {
    // 总催更次数
    $count = (int) $pdo->query('SELECT COUNT(*) FROM urge_server')->fetchColumn();

    // 最近 50 条历史，按时间倒序
    $stmt = $pdo->query(
        'SELECT user_fingerprint, created_at FROM urge_server
         ORDER BY created_at DESC, id DESC LIMIT 50'
    );
    $rows = $stmt->fetchAll();

    $history = [];
    $lastUrgedAt = null;
    foreach ($rows as $row) {
        $history[] = [
            'at'              => $row['created_at'],
            'userFingerprint' => (string) $row['user_fingerprint'],
        ];
        if ($lastUrgedAt === null) {
            $lastUrgedAt = $row['created_at'];
        }
    }

    json_response([
        'count'       => $count,
        'history'     => $history,
        'lastUrgedAt' => $lastUrgedAt,
    ]);
} elseif ($method === 'POST') {
    $input = get_input();
    $fp = (string) ($input['userFingerprint'] ?? $input['user_fingerprint'] ?? '');
    // fingerprint 仅保留字母数字，截断长度
    $fp = preg_replace('/[^a-zA-Z0-9]/', '', $fp);
    $fp = substr($fp, 0, 255);

    $now = date('Y-m-d H:i:s');
    $stmt = $pdo->prepare(
        'INSERT INTO urge_server (user_fingerprint, created_at) VALUES (?, ?)'
    );
    $stmt->execute([$fp, $now]);

    $count = (int) $pdo->query('SELECT COUNT(*) FROM urge_server')->fetchColumn();

    json_response([
        'success'     => true,
        'count'       => $count,
        'lastUrgedAt' => $now,
    ], 201);
} else {
    json_error('Method not allowed', 405);
}
