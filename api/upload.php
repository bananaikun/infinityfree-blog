<?php
/**
 * 单文件上传 API
 *
 * POST : 接收单个文件上传（FormData 的 file 字段），保存到 data/uploads/，
 *        返回文件 URL（通过 api/img.php 访问）。
 *
 * 安全：
 *   - 生成随机文件名，避免覆盖与路径穿越
 *   - 限制扩展名白名单（图片/视频/文档）
 *   - move_uploaded_file 保证上传来源合法
 */

require_once __DIR__ . '/../includes/helpers.php';

set_cors();

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error('Method not allowed', 405);
}

// 确保上传目录存在
if (!is_dir(UPLOAD_DIR)) {
    @mkdir(UPLOAD_DIR, 0755, true);
}

if (empty($_FILES['file'])) {
    json_error('No file uploaded');
}

$file = $_FILES['file'];

// 处理上传错误码
if ($file['error'] !== UPLOAD_ERR_OK) {
    json_error('Upload error code: ' . $file['error']);
}

// 扩展名白名单
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$ext = preg_replace('/[^a-z0-9]/', '', $ext);
$allowed = [
    'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'ico',
    'mp4', 'webm', 'mov', 'avi', 'mkv',
    'mp3', 'wav', 'ogg', 'm4a',
    'pdf', 'txt', 'md', 'json', 'zip', 'rar', '7z',
];
if ($ext === '' || !in_array($ext, $allowed, true)) {
    json_error('File type not allowed: ' . $ext);
}

// 生成随机安全文件名
$safeName = bin2hex(random_bytes(8)) . '.' . $ext;
$dest = UPLOAD_DIR . '/' . $safeName;

// 防止文件名碰撞（极小概率）
while (file_exists($dest)) {
    $safeName = bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = UPLOAD_DIR . '/' . $safeName;
}

if (!move_uploaded_file($file['tmp_name'], $dest)) {
    json_error('Failed to save file', 500);
}

// 返回通过 api/img.php 访问的 URL
$url = '/api/img.php?name=' . $safeName;

json_response([
    'success'  => true,
    'url'      => $url,
    'filename' => $safeName,
    'size'     => (int) $file['size'],
], 201);
