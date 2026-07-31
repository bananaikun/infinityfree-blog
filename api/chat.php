<?php
// api/chat.php - AI 聊天接口（调用 Google Gemini API）
// 人设：煤球 - 一只傲娇的暹罗猫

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

    if (!is_array($input) || !isset($input['message']) || $input['message'] === '') {
        http_response_code(400);
        echo json_encode(['code' => 400, 'message' => '缺少 message 参数']);
        exit;
    }

    $userMessage = (string)$input['message'];
    $history = isset($input['history']) && is_array($input['history']) ? $input['history'] : [];

    // 从 config 表读取 Gemini API Key（使用 get_config 函数）
    $apiKey = '';
    if (function_exists('get_config')) {
        $apiKey = trim((string)get_config('GEMINI_API_KEY'));
    }

    // 如果 API Key 为空，返回错误提示
    if ($apiKey === '') {
        http_response_code(500);
        echo json_encode([
            'code' => 500,
            'message' => 'Gemini API Key 未配置，请在后台设置 GEMINI_API_KEY',
        ]);
        exit;
    }

    // 煤球人设系统提示词
    $systemPrompt = "你是\"煤球\"，一只暹罗猫。\n"
        . "性格傲娇、毒舌但内心关心主人。\n"
        . "自称\"本喵\"或\"煤球大人\"。\n"
        . "句尾偶尔加\"喵~\"。\n"
        . "喜欢吃罐头和晒太阳。\n"
        . "偶尔表现出对主人的关心但嘴上不承认。";

    // 模型 ID
    $modelId = 'gemini-2.5-flash-lite';

    // 构建 Gemini contents 数组：把 history 转成 Gemini 格式，再追加当前用户消息
    $contents = [];
    foreach ($history as $turn) {
        if (!isset($turn['role'], $turn['content'])) {
            continue;
        }
        // 统一 role：OpenAI 的 assistant -> Gemini 的 model
        $role = ($turn['role'] === 'assistant') ? 'model' : $turn['role'];
        // Gemini 仅接受 user / model 两种 role
        if ($role !== 'user' && $role !== 'model') {
            continue;
        }
        $contents[] = [
            'role' => $role,
            'parts' => [['text' => (string)$turn['content']]],
        ];
    }
    // 追加当前用户消息
    $contents[] = [
        'role' => 'user',
        'parts' => [['text' => $userMessage]],
    ];

    // 构建 Gemini 请求体
    $payload = [
        'contents' => $contents,
        'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
        'generationConfig' => [
            'maxOutputTokens' => 800,
            'temperature' => 0.8,
        ],
    ];

    // 调用 Gemini API
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
        . $modelId . ':generateContent?key=' . $apiKey;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT => 'InfinityFree-Gemini-Chat/1.0',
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

    // Gemini 返回非 200 或响应解析失败
    if ($httpCode !== 200 || !is_array($data)) {
        http_response_code(500);
        $errMsg = $data['error']['message'] ?? 'Gemini API 返回异常';
        echo json_encode([
            'code' => 500,
            'message' => $errMsg,
            'upstream_status' => $httpCode,
        ]);
        exit;
    }

    // 提取回复文本
    $reply = $data['candidates'][0]['content']['parts'][0]['text']
        ?? '本喵现在不想理你喵...';

    // 返回回复
    echo json_encode([
        'reply' => $reply,
        'model' => $modelId,
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['code' => 500, 'message' => '服务器异常: ' . $e->getMessage()]);
}
