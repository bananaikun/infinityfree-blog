<?php
/**
 * 图片/文件代理 API
 *
 * GET ?name=xxx : 读取 data/uploads/ 下指定文件并输出，设置正确 Content-Type
 *
 * 说明：data/ 目录被 .htaccess 禁止直接访问，所有上传文件
 *       统一通过本端点输出，便于权限与类型控制。
 */

require_once __DIR__ . '/../includes/helpers.php';

$name = sanitize_filename((string) ($_GET['name'] ?? ''));

if ($name === '') {
    http_response_code(404);
    exit('Not found');
}

$path = UPLOAD_DIR . '/' . $name;

// 确保上传目录存在且路径合法
if (!is_dir(UPLOAD_DIR)) {
    http_response_code(404);
    exit('Not found');
}

// 防路径穿越：真实路径必须位于 UPLOAD_DIR 之内
$realPath = realpath($path);
$realUpload = realpath(UPLOAD_DIR);
if ($realPath === false || $realUpload === false
    || strpos($realPath, $realUpload) !== 0 || !is_file($realPath)) {
    http_response_code(404);
    exit('Not found');
}

// 根据扩展名决定 Content-Type
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$ext = preg_replace('/[^a-z0-9]/', '', $ext);

$mime_map = [
    // 图片
    'jpg'   => 'image/jpeg',
    'jpeg'  => 'image/jpeg',
    'png'   => 'image/png',
    'gif'   => 'image/gif',
    'webp'  => 'image/webp',
    'bmp'   => 'image/bmp',
    'svg'   => 'image/svg+xml',
    'ico'   => 'image/x-icon',
    // 视频
    'mp4'   => 'video/mp4',
    'webm'  => 'video/webm',
    'mov'   => 'video/quicktime',
    'avi'   => 'video/x-msvideo',
    'mkv'   => 'video/x-matroska',
    // 音频
    'mp3'   => 'audio/mpeg',
    'wav'   => 'audio/wav',
    'ogg'   => 'audio/ogg',
    'm4a'   => 'audio/mp4',
    // 文档
    'pdf'   => 'application/pdf',
    'txt'   => 'text/plain; charset=utf-8',
    'md'    => 'text/plain; charset=utf-8',
    'json'  => 'application/json; charset=utf-8',
    'zip'   => 'application/zip',
    'rar'   => 'application/vnd.rar',
    '7z'    => 'application/x-7z-compressed',
];

$mime = isset($mime_map[$ext]) ? $mime_map[$ext] : 'application/octet-stream';

// 输出
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($realPath));
// 缓存 1 天，减少重复请求
header('Cache-Control: public, max-age=86400');

readfile($realPath);
exit;
