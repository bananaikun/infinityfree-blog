<?php
/**
 * 获取歌曲播放 URL
 *
 * 调用网易云 /api/song/enhance/player/url/v1 拿到真实播放地址。
 * 带 cookie 时可解锁 VIP 歌曲。
 *
 * GET 参数:
 *   id     - 歌曲ID
 *   cookie - 网易云 cookie（可选，VIP 歌曲需要）
 *
 * 返回: { code: 200, data: [{ id, url, br, size }] }
 */

require_once __DIR__ . '/../includes/helpers.php';

setup_api_headers();

$id        = get_param('id');
$rawCookie = get_param('cookie', '');
$cookie    = fix_ncm_cookie($rawCookie);

if (!$id) {
    json_response(['code' => 400, 'message' => '缺少 id 参数'], 400);
}

// 网易云播放 URL 接口，ids 是 JSON 数组，level=exhigh（极高音质）
$result = ncm_request('https://music.163.com/api/song/enhance/player/url/v1', [
    'ids'   => json_encode([(string)$id]),
    'level' => 'exhigh',
], $cookie);

// cURL 失败（ncm_request 返回 code=500 + message，无 data）
if (($result['code'] ?? 0) === 500 && isset($result['message']) && !isset($result['data'])) {
    json_response(['code' => 500, 'message' => $result['message']], 500);
}

// 网易云正常返回（含 code + data）
json_response([
    'code' => $result['code'] ?? 500,
    'data' => $result['data'] ?? [],
]);
