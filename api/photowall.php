<?php
/**
 * 照片墙 API
 *
 * GET    : 列出 data/uploads/ 下所有图片和视频
 * POST   : 批量上传（多文件，字段名 files[]）
 * DELETE : 删除指定文件（?filename=xxx）
 */

require_once __DIR__ . '/../includes/helpers.php';

set_cors();

// 图片/视频扩展名
$media_exts = [
    'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'ico',
    'mp4', 'webm', 'mov', 'avi', 'mkv',
];

/**
 * 根据扩展名判断类型
 */
function detect_type($ext) {
    global $media_exts;
    $video_exts = ['mp4', 'webm', 'mov', 'avi', 'mkv'];
    if (in_array($ext, $video_exts, true)) {
        return 'video';
    }
    return 'image';
}

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';

// 确保上传目录存在
if (!is_dir(UPLOAD_DIR)) {
    @mkdir(UPLOAD_DIR, 0755, true);
}

if ($method === 'GET') {
    // 扫描 uploads 目录，列出图片/视频
    $result = [];
    $files = is_dir(UPLOAD_DIR) ? scandir(UPLOAD_DIR) : [];
    foreach ($files as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $path = UPLOAD_DIR . '/' . $name;
        if (!is_file($path)) {
            continue;
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $ext = preg_replace('/[^a-z0-9]/', '', $ext);
        if (!in_array($ext, $media_exts, true)) {
            continue;
        }
        $result[] = [
            'filename'   => $name,
            'url'        => '/api/img.php?name=' . $name,
            'type'       => detect_type($ext),
            'size'       => filesize($path),
            'createdAt'  => date('Y-m-d H:i:s', filemtime($path) ?: time()),
        ];
    }

    // 按修改时间倒序
    usort($result, function ($a, $b) {
        return strcmp($b['createdAt'], $a['createdAt']);
    });

    json_response($result);
} elseif ($method === 'POST') {
    // 批量上传：字段名 files[]（也兼容 file 字段单文件）
    $inputs = [];
    if (isset($_FILES['files'])) {
        $inputs = $_FILES['files'];
    } elseif (isset($_FILES['file'])) {
        // 兼容单文件
        foreach ($_FILES['file'] as $key => $val) {
            $inputs[$key] = [$val];
        }
    } else {
        json_error('No files uploaded');
    }

    // 将多文件结构重组为逐个文件
    $count = is_array($inputs['name']) ? count($inputs['name']) : 1;
    $uploaded = [];
    $errors = [];

    for ($i = 0; $i < $count; $i++) {
        $entry = [
            'name'     => is_array($inputs['name']) ? $inputs['name'][$i] : $inputs['name'],
            'type'     => is_array($inputs['type']) ? $inputs['type'][$i] : $inputs['type'],
            'tmp_name' => is_array($inputs['tmp_name']) ? $inputs['tmp_name'][$i] : $inputs['tmp_name'],
            'error'    => is_array($inputs['error']) ? $inputs['error'][$i] : $inputs['error'],
            'size'     => is_array($inputs['size']) ? $inputs['size'][$i] : $inputs['size'],
        ];

        if ($entry['error'] !== UPLOAD_ERR_OK) {
            $errors[] = ['name' => $entry['name'], 'error' => $entry['error']];
            continue;
        }

        $ext = strtolower(pathinfo($entry['name'], PATHINFO_EXTENSION));
        $ext = preg_replace('/[^a-z0-9]/', '', $ext);
        if ($ext === '' || !in_array($ext, $media_exts, true)) {
            $errors[] = ['name' => $entry['name'], 'error' => 'type_not_allowed'];
            continue;
        }

        $safeName = bin2hex(random_bytes(8)) . '.' . $ext;
        $dest = UPLOAD_DIR . '/' . $safeName;
        while (file_exists($dest)) {
            $safeName = bin2hex(random_bytes(8)) . '.' . $ext;
            $dest = UPLOAD_DIR . '/' . $safeName;
        }

        if (move_uploaded_file($entry['tmp_name'], $dest)) {
            $uploaded[] = [
                'filename' => $safeName,
                'url'      => '/api/img.php?name=' . $safeName,
                'type'     => detect_type($ext),
            ];
        } else {
            $errors[] = ['name' => $entry['name'], 'error' => 'move_failed'];
        }
    }

    json_response(['success' => true, 'uploaded' => $uploaded, 'errors' => $errors], 201);
} elseif ($method === 'DELETE') {
    $name = sanitize_filename((string) ($_GET['filename'] ?? ''));
    if ($name === '') {
        json_error('Filename is required');
    }

    $path = UPLOAD_DIR . '/' . $name;

    // 防路径穿越：真实路径必须在 UPLOAD_DIR 内
    $realPath = realpath($path);
    $realUpload = realpath(UPLOAD_DIR);
    if ($realPath === false || $realUpload === false
        || strpos($realPath, $realUpload) !== 0 || !is_file($realPath)) {
        json_error('File not found', 404);
    }

    if (!unlink($realPath)) {
        json_error('Failed to delete file', 500);
    }

    json_response(['success' => true, 'deleted' => $name]);
} else {
    json_error('Method not allowed', 405);
}
