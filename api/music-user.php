<?php
/**
 * 获取登录用户的歌单列表
 *
 * 关键：cookie 里的 MUSIC_U 是登录 token，不是用户 ID。
 * 必须先用 cookie 调 /api/w/nuser/account 换取真实 userId，再查歌单。
 *
 * GET 参数:
 *   cookie - 前端保存的网易云 cookie 字符串
 *
 * 返回: { code: 200, total: N, playlists: [{ id, name, cover, trackCount }] }
 */

require_once __DIR__ . '/../includes/helpers.php';

setup_api_headers();

$rawCookie = get_param('cookie', '');
$cookie    = fix_ncm_cookie($rawCookie);
$uidParam  = get_param('uid', '');

if ($cookie === '') {
    json_response(['code' => 401, 'message' => '未登录，无法获取我的歌单'], 401);
}

// 1. 先用 cookie 获取真实 userId（MUSIC_U 不是 userId！）
$userId = $uidParam;
if (!$userId) {
    $acct = ncm_request('https://music.163.com/api/w/nuser/account', [], $cookie);

    // cURL 失败
    if (($acct['code'] ?? 0) === 500 && isset($acct['message']) && !isset($acct['account']) && !isset($acct['profile'])) {
        json_response(['code' => 500, 'message' => $acct['message']], 500);
    }

    $userId = $acct['account']['id'] ?? ($acct['profile']['userId'] ?? '');
}

if (!$userId) {
    json_response(['code' => 400, 'message' => '无法识别用户ID，请重新登录'], 400);
}

// 2. 用真实 userId 查询歌单
$result = ncm_request('https://music.163.com/api/user/playlist', [
    'uid'    => $userId,
    'limit'  => 100,
    'offset' => 0,
], $cookie);

// cURL 失败
if (($result['code'] ?? 0) === 500 && isset($result['message']) && !isset($result['playlist']) && !isset($result['playlists'])) {
    json_response(['code' => 500, 'message' => $result['message']], 500);
}

// 网易云 /api/user/playlist 返回字段名为 playlist（单数），兼容 playlists
$playlistData = $result['playlist'] ?? ($result['playlists'] ?? []);

if (!is_array($playlistData)) {
    json_response(['code' => 500, 'message' => $result['msg'] ?? '获取歌单列表失败'], 500);
}

// 组装标准化输出
$playlists = [];
foreach ($playlistData as $p) {
    $playlists[] = [
        'id'         => (string)($p['id'] ?? ''),
        'name'       => $p['name'] ?? '',
        'cover'      => $p['coverImgUrl'] ?? ($p['picUrl'] ?? ''),
        'trackCount' => $p['trackCount'] ?? 0,
    ];
}

json_response([
    'code'      => 200,
    'total'     => count($playlists),
    'playlists' => $playlists,
]);
