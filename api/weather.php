<?php
// api/weather.php - 天气接口（调用和风天气 QWeather API）
// 获取北京实时天气（locationId=101010100）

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

// 仅允许 GET 请求
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['code' => 405, 'message' => '仅支持 GET 请求']);
    exit;
}

// 北京 locationId
$locationId = '101010100';

// 从 config 表读取和风天气 Key（使用 get_config 函数）
$qweatherKey = '';
if (function_exists('get_config')) {
    $qweatherKey = trim((string)get_config('QWEATHER_KEY'));
}

// 如果 API Key 为空，返回模拟数据
if ($qweatherKey === '') {
    echo json_encode([
        'code' => 200,
        'data' => [
            'temp' => '22',
            'text' => '晴',
            'windDir' => '北',
            'windScale' => '2',
            'humidity' => '45',
            'feelsLike' => '21',
        ],
        'mock' => true,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 两个 API Host，依次尝试（商业版 api.qweather.com 失败则回退到开发版 devapi.qweather.com）
$apiHosts = [
    'https://api.qweather.com/v7/weather/now',
    'https://devapi.qweather.com/v7/weather/now',
];

$lastError = '';

foreach ($apiHosts as $host) {
    $url = $host . '?location=' . $locationId . '&key=' . $qweatherKey;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT => 'InfinityFree-Weather-Proxy/1.0',
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    // cURL 请求失败，尝试下一个 Host
    if ($response === false) {
        $lastError = 'cURL 请求失败: ' . $curlError;
        continue;
    }

    $data = json_decode($response, true);

    // 响应解析失败，尝试下一个 Host
    if (!is_array($data)) {
        $lastError = '和风天气响应解析失败';
        continue;
    }

    // 和风天气成功时 code 为字符串 "200"，否则尝试下一个 Host
    if (($data['code'] ?? '') !== '200') {
        $lastError = '和风天气返回错误码: ' . ($data['code'] ?? 'unknown');
        continue;
    }

    // 从 now 节点提取需要的字段并返回
    $now = $data['now'] ?? [];
    echo json_encode([
        'code' => 200,
        'data' => [
            'temp' => $now['temp'] ?? '',
            'text' => $now['text'] ?? '',
            'windDir' => $now['windDir'] ?? '',
            'windScale' => $now['windScale'] ?? '',
            'humidity' => $now['humidity'] ?? '',
            'feelsLike' => $now['feelsLike'] ?? '',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 两个 Host 都失败
http_response_code(500);
echo json_encode([
    'code' => 500,
    'message' => $lastError !== '' ? $lastError : '和风天气 API 请求失败',
]);
