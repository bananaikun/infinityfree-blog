<?php
/**
 * 扫码登录 - 生成二维码
 *
 * 用 qr-key.php 拿到的 unikey 生成网易云登录二维码。
 *
 * GET 参数:
 *   key - qr-key.php 返回的 unikey
 *
 * 返回: { code: 200, data: { qrurl, qrimg } }
 */

require_once __DIR__ . '/../includes/helpers.php';

setup_api_headers();

$key = get_param('key');
if (!$key) {
    json_response(['code' => 400, 'message' => '缺少 key 参数'], 400);
}

// 调用网易云二维码生成接口（type=1 客户端二维码）
$result = ncm_request('https://music.163.com/api/login/qrcode/client/login', [
    'key'  => $key,
    'type' => 1,
]);

// cURL 失败
if (isset($result['code']) && $result['code'] === 500 && isset($result['message'])) {
    json_response([
        'code'    => 500,
        'message' => $result['message'],
    ], 500);
}

$code = $result['code'] ?? 500;
$data = $result['data'] ?? null;

json_response([
    'code' => $code,
    'data' => $data,
], $code === 200 ? 200 : 500);
