<?php
/**
 * 验证网易云登录状态
 *
 * 用前端传入的 cookie（localStorage 里的 MUSIC_U）验证当前登录态，
 * 返回用户基本信息（userId / nickname / avatarUrl / vipType 等）。
 *
 * GET 参数:
 *   cookie - 前端保存的网易云 cookie 字符串
 *
 * 策略（移植自原 Next.js login/status）:
 *   1. 先调 /api/w/nuser/account 验证
 *   2. 失败则回退 /api/login/status 带 cookie 再试一次
 *   3. 都失败返回 code=301，前端可重试或重新登录
 */

require_once __DIR__ . '/../includes/helpers.php';

setup_api_headers();

$rawCookie = get_param('cookie', '');
$cookie    = fix_ncm_cookie($rawCookie);

if ($cookie === '') {
    json_response([
        'code' => 301,
        'msg'  => 'no cookie',
        'data' => ['profile' => null],
    ]);
}

/**
 * 从网易云响应里提取 profile / account（兼容两种返回结构）
 */
$extract = function (array $result): array {
    $body    = $result['data'] ?? $result;
    $profile = $body['profile'] ?? ($body['data']['profile'] ?? null);
    $account = $body['account'] ?? ($body['data']['account'] ?? null);
    return [$profile, $account];
};

$profile = null;
$account = null;

// 第 1 次验证：/api/w/nuser/account
try {
    $result = ncm_request('https://music.163.com/api/w/nuser/account', [], $cookie);
    if (!isset($result['code']) || $result['code'] !== 500) {
        [$profile, $account] = $extract($result);
    }
} catch (Throwable $e) {
    // 忽略，继续回退
}

// 第 2 次验证：/api/login/status 带 cookie
if (!$profile) {
    try {
        $result = ncm_request('https://music.163.com/api/login/status', [], $cookie);
        if (!isset($result['code']) || $result['code'] !== 500) {
            [$profile, $account] = $extract($result);
        }
    } catch (Throwable $e) {
        // 忽略
    }
}

// 两次都失败 → cookie 失效
if (!$profile) {
    json_response([
        'code' => 301,
        'msg'  => 'cookie invalid',
        'data' => ['profile' => null],
    ]);
}

// 成功：返回前端需要的标准化用户信息
json_response([
    'code' => 200,
    'data' => [
        'profile' => [
            'userId'    => $profile['userId'] ?? 0,
            'nickname'  => $profile['nickname'] ?? '',
            'avatarUrl' => $profile['avatarUrl'] ?? '',
        ],
        'account' => [
            'id'       => $account['id'] ?? 0,
            'vipType'  => $account['vipType'] ?? 0,
            'vipLevel' => $account['vipLevel'] ?? 0,
        ],
        'vipInfo' => [
            'vipType'    => $account['vipType'] ?? 0,
            'vipLevel'   => $account['vipLevel'] ?? 0,
            'expireTime' => 0,
        ],
    ],
]);
