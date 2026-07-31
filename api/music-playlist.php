<?php
/**
 * 歌单详情接口
 *
 * 获取歌单基本信息 + 歌单内所有歌曲的播放 URL。
 * 歌词不在此接口获取，由前端播放时调 music.php 懒加载（参考原 Next.js 实现）。
 *
 * GET 参数:
 *   id     - 歌单ID
 *   cookie - 网易云 cookie（可选，VIP 歌曲需要）
 *
 * 返回: { id, name, cover, tracks: [{ id, name, artist, cover, url, lrc }] }
 */

require_once __DIR__ . '/../includes/helpers.php';

setup_api_headers();

$playlistId = get_param('id');
$rawCookie  = get_param('cookie', '');
$cookie     = fix_ncm_cookie($rawCookie);

if (!$playlistId) {
    json_response(['code' => 400, 'message' => '缺少 id 参数'], 400);
}

// 1. 获取歌单详情（含全部 trackIds + 前 100 首完整详情）
$detail = ncm_request('https://music.163.com/api/v3/playlist/detail', [
    'id' => $playlistId,
], $cookie);

// cURL 失败
if (($detail['code'] ?? 0) === 500 && isset($detail['message']) && !isset($detail['playlist'])) {
    json_response(['code' => 500, 'message' => $detail['message']], 500);
}

$playlist = $detail['playlist'] ?? null;
if (!$playlist) {
    json_response(['code' => 404, 'message' => '歌单不存在或无权限访问'], 404);
}

// 全部歌曲ID（trackIds 不受 limit 限制）
$trackIds = array_column($playlist['trackIds'] ?? [], 'id');
// 前 100 首完整详情
$tracks   = $playlist['tracks'] ?? [];

// 如果 trackIds 为空，退化用 tracks 里的 id
if (empty($trackIds)) {
    $trackIds = array_column($tracks, 'id');
}
if (empty($trackIds)) {
    json_response(['code' => 404, 'message' => '歌单为空'], 404);
}

// 2. 批量获取播放 URL（每批最多 20 首，避免单次请求过大）
$urlMap = [];
$batches = array_chunk($trackIds, 20);
foreach ($batches as $batch) {
    // ids 参数是 JSON 数组：["123","456"]
    $idsJson   = json_encode(array_map('strval', $batch));
    $urlResult = ncm_request('https://music.163.com/api/song/enhance/player/url/v1', [
        'ids'   => $idsJson,
        'level' => 'exhigh',
    ], $cookie);

    // 解析播放地址（URL 为空表示 VIP/下架，跳过）
    if (!empty($urlResult['data'])) {
        foreach ($urlResult['data'] as $item) {
            if (!empty($item['url'])) {
                $urlMap[$item['id']] = $item['url'];
            }
        }
    }
}

// 3. 组装歌曲详情 map（前 100 首已有完整详情）
$detailMap = [];
foreach ($tracks as $t) {
    $detailMap[$t['id']] = $t;
}

// 4. 组装最终结果
$outTracks = [];
foreach ($trackIds as $tid) {
    $t      = $detailMap[$tid] ?? null;
    $artist = $t['ar'][0]['name']
        ?? ($t['artists'][0]['name']
        ?? '未知歌手');
    $cover  = $t['al']['picUrl']
        ?? ($t['album']['picUrl']
        ?? '');
    $outTracks[] = [
        'id'     => (string)$tid,
        'name'   => $t['name'] ?? ('歌曲 ' . $tid),
        'artist' => $artist,
        'cover'  => $cover,
        'url'    => $urlMap[$tid] ?? '',
        // 歌词懒加载：前端播放时调 music.php?ids=xxx 单独获取
        'lrc'    => '',
    ];
}

json_response([
    'id'     => (string)$playlistId,
    'name'   => $playlist['name'] ?? '未知歌单',
    'cover'  => $playlist['coverImgUrl'] ?? ($playlist['picUrl'] ?? ''),
    'tracks' => $outTracks,
]);
