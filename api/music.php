<?php
/**
 * 歌曲聚合接口
 *
 * 一次性返回多首歌曲的详情 + 歌词 + 播放URL。
 * 对每首歌用 curl_multi 并发拉取 3 个子请求，多首歌之间顺序处理。
 *
 * GET 参数:
 *   ids    - 逗号分隔的歌曲ID列表，例如 "347230,347231"
 *   cookie - 网易云 cookie（可选，VIP 歌曲需要）
 *
 * 返回: [{ id, name, artist, cover, url, lrc, error }]
 *       无 cookie 时过滤掉 url 为空的（VIP/下架歌曲无法播放）；
 *       有 cookie 时保留所有非 error 歌曲（VIP 歌曲即使 url 为空也返回，前端可提示登录）。
 */

require_once __DIR__ . '/../includes/helpers.php';

setup_api_headers();

$idsParam  = get_param('ids');
$rawCookie = get_param('cookie', '');
$cookie    = fix_ncm_cookie($rawCookie);

if (!$idsParam) {
    json_response(['code' => 400, 'message' => '缺少 ids 参数'], 400);
}

// 解析歌曲ID列表
$songIds = array_values(array_filter(
    array_map('trim', explode(',', $idsParam)),
    function ($v) { return $v !== ''; }
));

if (empty($songIds)) {
    json_response([]);
}

/**
 * 并发获取单首歌的 详情 + 歌词 + 播放URL
 *
 * 使用 curl_multi 同时发起 3 个请求，避免顺序等待。
 */
function fetch_song(string $songId, string $cookie): array
{
    // 三个子请求的地址与参数
    $requests = [
        'detail' => [
            'url'    => 'https://music.163.com/api/v3/song/detail',
            // c 参数是 JSON 数组：[{"id":123}]
            'params' => ['c' => json_encode([['id' => (int)$songId]])],
        ],
        'lyric'  => [
            'url'    => 'https://music.163.com/api/song/lyric',
            'params' => ['id' => $songId, 'lv' => -1, 'tv' => -1],
        ],
        'url'    => [
            'url'    => 'https://music.163.com/api/song/enhance/player/url/v1',
            'params' => ['ids' => json_encode([$songId]), 'level' => 'exhigh'],
        ],
    ];

    $commonHeaders = [
        'Content-Type: application/x-www-form-urlencoded',
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/121.0.0.0 Safari/537.36',
        'Referer: https://music.163.com',
        'Origin: https://music.163.com',
    ];

    // 初始化 curl_multi 并发
    $mh      = curl_multi_init();
    $handles = [];
    foreach ($requests as $key => $req) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $req['url'],
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($req['params']),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER     => $commonHeaders,
        ]);
        if ($cookie !== '') {
            curl_setopt($ch, CURLOPT_COOKIE, $cookie);
        }
        curl_multi_add_handle($mh, $ch);
        $handles[$key] = $ch;
    }

    // 执行并发请求，直到全部完成
    do {
        $status = curl_multi_exec($mh, $active);
        if ($status !== CURLM_OK) {
            break;
        }
        if ($active) {
            // 等待至少一个连接有活动，避免 CPU 空转
            curl_multi_select($mh, 1.0);
        }
    } while ($active > 0);

    // 收集每个请求的响应
    $responses = [];
    foreach ($handles as $key => $ch) {
        $body             = curl_multi_getcontent($ch);
        $responses[$key]  = json_decode($body, true) ?: [];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);

    // 解析歌曲详情
    $song = $responses['detail']['songs'][0] ?? null;
    if (!$song) {
        return ['id' => $songId, 'error' => 'not_found'];
    }

    // 歌手名（兼容 ar / artists 两种字段）
    $artist = $song['ar'][0]['name']
        ?? ($song['artists'][0]['name']
        ?? '未知歌手');
    // 封面（兼容 al / album 两种字段）
    $cover = $song['al']['picUrl']
        ?? ($song['album']['picUrl']
        ?? '');
    // 歌词
    $lrc = $responses['lyric']['lrc']['lyric'] ?? '';
    // 播放URL（可能为空，VIP 未登录时拿不到）
    $url = $responses['url']['data'][0]['url'] ?? '';

    return [
        'id'     => $songId,
        'name'   => $song['name'] ?? '',
        'artist' => $artist,
        'cover'  => $cover,
        'url'    => $url ?: '',
        'lrc'    => $lrc,
    ];
}

// 逐首获取（每首内部并发 3 请求）
$results = [];
foreach ($songIds as $sid) {
    $results[] = fetch_song($sid, $cookie);
}

// 过滤逻辑：
//   无 cookie → 过滤掉 url 为空的（VIP/下架歌曲无法播放）
//   有 cookie → 保留所有非 error 歌曲（VIP 歌曲即使 url 为空也返回，前端可提示登录）
if ($cookie === '') {
    $results = array_values(array_filter($results, function ($r) {
        return !isset($r['error']) && !empty($r['url']);
    }));
} else {
    $results = array_values(array_filter($results, function ($r) {
        return !isset($r['error']);
    }));
}

// 缓存 5 分钟，减轻网易云压力
header('Cache-Control: public, max-age=300');
json_response($results);
