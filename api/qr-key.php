<?php
/**
 * 扫码登录 - 生成 unikey
 *
 * 调用网易云 /api/login/qrcode/unikey 拿到一个唯一 key，
 * 前端再用这个 key 调 qr-create.php 生成二维码、qr-check.php 轮询扫码状态。
 *
 * 返回: { code: 200, data: { unikey: "xxx" } }
 */

require_once __DIR__ . '/../includes/helpers.php';

setup_api_headers();

// 网易云 unikey 接口（type=1 表示客户端二维码）
$result = ncm_request('https://music.163.com/api/login/qrcode/unikey', [
    'type' => 1,
]);

// cURL 失败 / 返回非 JSON
if (isset($result['code']) && $result['code'] === 500 && isset($result['message'])) {
    json_response([
        'code'    => 500,
        'message' => $result['message'],
    ], 500);
}

$code = $result['code'] ?? 500;
$data = $result['data'] ?? null;

// 标准化输出给前端
json_response([
    'code' => $code,
    'data' => $data,
], $code === 200 ? 200 : 500);
