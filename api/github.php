<?php
// api/github.php - GitHub OAuth 代理（为 Gitalk 评论系统绕过 CORS）
// 接收前端授权码，由服务器向 GitHub 换取 access_token 后透传回前端

// 设置 CORS 头
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

// 引入公共配置和工具函数
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/helpers.php';

// 处理 OPTIONS 预检请求
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// 仅允许 POST 请求
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['code' => 405, 'message' => '仅支持 POST 请求']);
    exit;
}

try {
    // 读取并解析 JSON 请求体
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);

    if (!is_array($input) || empty($input['code'])) {
        http_response_code(400);
        echo json_encode(['code' => 400, 'message' => '缺少 code 参数']);
        exit;
    }

    // 从 config 表读取 GitHub OAuth 凭证（使用 get_config 函数）
    $clientId = '';
    $clientSecret = '';
    if (function_exists('get_config')) {
        $clientId = trim((string)get_config('GITHUB_CLIENT_ID'));
        $clientSecret = trim((string)get_config('GITHUB_CLIENT_SECRET'));
    }

    // 凭证未配置则报错
    if ($clientId === '' || $clientSecret === '') {
        http_response_code(500);
        echo json_encode([
            'code' => 500,
            'message' => 'GitHub OAuth 凭证未配置，请在后台设置 GITHUB_CLIENT_ID 和 GITHUB_CLIENT_SECRET',
        ]);
        exit;
    }

    // 构建发给 GitHub 的请求体
    $payload = http_build_query([
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'code' => (string)$input['code'],
    ]);

    // 调用 GitHub OAuth 接口
    $ch = curl_init('https://github.com/login/oauth/access_token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
        ],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT => 'InfinityFree-Gitalk-Proxy/1.0',
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    // cURL 请求失败
    if ($response === false) {
        http_response_code(500);
        echo json_encode(['code' => 500, 'message' => 'cURL 请求失败: ' . $curlError]);
        exit;
    }

    $data = json_decode($response, true);

    // GitHub 响应解析失败
    if (!is_array($data)) {
        http_response_code(500);
        echo json_encode(['code' => 500, 'message' => 'GitHub 响应解析失败']);
        exit;
    }

    // 透传 GitHub 的响应（成功时含 access_token / token_type / scope）
    http_response_code($httpCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['code' => 500, 'message' => '服务器异常: ' . $e->getMessage()]);
}
