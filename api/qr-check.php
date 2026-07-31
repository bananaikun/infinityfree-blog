<?php
/**
 * 扫码登录 - 检查扫码状态
 *
 * 用 unikey 轮询网易云扫码状态。
 *
 * GET 参数:
 *   key - qr-key.php 返回的 unikey
 *
 * 返回状态码:
 *   800 - 二维码过期
 *   801 - 等待扫码
 *   802 - 已扫码，等待确认
 *   803 - 授权成功，返回 cookie 字段供前端保存
 */

require_once __DIR__ . '/../includes/helpers.php';

setup_api_headers();

$key = get_param('key');
if (!$key) {
    json_response(['code' => 400, 'message' => '缺少 key 参数'], 400);
}

// 扫码状态接口与二维码生成接口是同一个，区别在网易云根据当前状态返回不同 code
// 803 授权成功时响应头里会带 Set-Cookie，必须用 ncm_request_with_header 捕获
$resp = ncm_request_with_header('https://music.163.com/api/login/qrcode/client/login', [
    'key'  => $key,
    'type' => 1,
]);

$body = $resp['body'];
$setCookie = $resp['setCookie'];

// cURL 完全失败（body 为空）
if (empty($body)) {
    json_response([
        'code'    => 881,
        'message' => '请求网易云失败',
    ], 500);
}

$code = $body['code'] ?? 881;
$message = $body['message'] ?? '';

// 803 授权成功：把响应头里的 cookie 一并返回给前端，前端存入 localStorage
if ($code == 803 && $setCookie !== '') {
    json_response([
        'code'    => 803,
        'message' => $message,
        'cookie'  => $setCookie,
    ]);
}

json_response([
    'code'    => $code,
    'message' => $message,
    'cookie'  => '',
]);
