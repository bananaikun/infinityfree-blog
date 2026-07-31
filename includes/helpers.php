<?php
/**
 * 通用工具函数
 *
 * 提供 JSON 响应、CORS、输入解析、slug 处理、日期格式化、
 * 以及 config 表的读写。
 */

require_once __DIR__ . '/db.php';

/**
 * 输出 JSON 响应并终止脚本
 *
 * @param mixed $data   要输出的数据
 * @param int   $status HTTP 状态码
 */
function json_response($data, $status = 200) {
    http_response_code($status);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * 输出 JSON 错误并终止脚本
 *
 * @param string $message 错误信息
 * @param int    $status  HTTP 状态码
 */
function json_error($message, $status = 400) {
    json_response(['error' => $message], $status);
}

/**
 * 设置 CORS 头（允许所有来源），并处理 OPTIONS 预检请求
 */
function set_cors() {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');

    // 处理预检请求
    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

/**
 * 获取 PUT/POST 请求的 JSON body，返回关联数组
 *
 * @return array
 */
function get_input() {
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/**
 * 由文本生成 URL-safe slug
 * 支持保留中文，非字母数字中文统一替换为连字符
 *
 * @param string $text
 * @return string
 */
function slugify($text) {
    $text = mb_strtolower((string) $text, 'UTF-8');
    // 保留 a-z 0-9 中文字符，其余替换为连字符
    $text = preg_replace('/[^a-z0-9\x{4e00}-\x{9fff}]+/u', '-', $text);
    $text = trim($text, '-');
    $text = preg_replace('/-+/', '-', $text);

    if ($text === '') {
        $text = 'post-' . time();
    }
    return $text;
}

/**
 * 过滤 slug，防止路径穿越
 * 去除 .. / \ 空字节 等危险字符，仅保留字母数字中文与连字符下划线
 *
 * @param string $slug
 * @return string
 */
function sanitize_slug($slug) {
    $slug = (string) $slug;
    $slug = str_replace(['..', '/', '\\', "\0", "\x00"], '', $slug);
    $slug = preg_replace('/[^a-zA-Z0-9\-\_\x{4e00}-\x{9fff}]/u', '', $slug);
    return $slug;
}

/**
 * 过滤文件名，防止路径穿越
 * 仅保留字母数字与 . - _，禁止包含路径分隔符或 ..
 *
 * @param string $filename
 * @return string
 */
function sanitize_filename($filename) {
    $filename = (string) $filename;
    // 仅取文件名部分
    $filename = basename($filename);
    $filename = str_replace(['..', "\0"], '', $filename);
    $filename = preg_replace('/[^a-zA-Z0-9\.\-\_]/', '', $filename);
    return $filename;
}

/**
 * 格式化日期为 YYYY-MM-DD
 *
 * @param string|int|null $date
 * @return string
 */
function format_date($date) {
    if ($date === null || $date === '') {
        return '';
    }
    $ts = is_numeric($date) ? (int) $date : strtotime($date);
    if ($ts === false) {
        return '';
    }
    return date('Y-m-d', $ts);
}

/**
 * 从 config 表读取单个配置
 *
 * @param string $key
 * @param mixed  $default
 * @return mixed
 */
function get_config($key, $default = null) {
    $stmt = db()->prepare('SELECT value FROM config WHERE key_name = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    if (!$row) {
        return $default;
    }
    // 尝试 JSON 解码，失败则原样返回字符串
    $decoded = json_decode($row['value'], true);
    return ($decoded !== null) ? $decoded : $row['value'];
}

/**
 * 写入 config 表（存在则更新）
 * value 会以 JSON 形式存储，保证嵌套结构可还原
 *
 * @param string $key
 * @param mixed  $value
 */
function set_config($key, $value) {
    $stored = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt = db()->prepare(
        'INSERT INTO config (key_name, value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE value = VALUES(value)'
    );
    $stmt->execute([$key, $stored]);
}

/**
 * 读取所有配置，返回关联数组
 * value 会尝试 JSON 解码还原为原始结构
 *
 * @return array
 */
function get_all_config() {
    $rows = db()->query('SELECT key_name, value FROM config')->fetchAll();
    $out = [];
    foreach ($rows as $row) {
        $decoded = json_decode($row['value'], true);
        $out[$row['key_name']] = ($decoded !== null) ? $decoded : $row['value'];
    }
    return $out;
}

// ===== 网易云音乐 API 相关函数 =====

/**
 * 获取 GET/POST 查询参数（POST 优先，回退 GET）
 *
 * @param string $name    参数名
 * @param mixed  $default 默认值
 * @return mixed
 */
function get_param($name, $default = null) {
    if (isset($_POST[$name]) && $_POST[$name] !== '') {
        return $_POST[$name];
    }
    if (isset($_GET[$name]) && $_GET[$name] !== '') {
        return $_GET[$name];
    }
    return $default;
}

/**
 * 设置 API 响应头：CORS + JSON Content-Type
 *
 * 封装 set_cors（已处理 OPTIONS 预检），再补充 Content-Type。
 * 网易云相关 API 端点在最开头调用一次即可。
 */
function setup_api_headers() {
    set_cors();
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
}

/**
 * 修复网易云 cookie 中 base64 末尾 = 导致 MUSIC_U 被截断的问题
 *
 * 移植自原 Next.js 项目 lib/ncm-cookie.ts 的 fixNcmCookie：
 * 把每个 key=value 中的 value 内的 = 替换成 %3D，
 * 避免下游 split('=') 把 MUSIC_U 误判为多段而丢弃。
 *
 * @param string $cookie 原始 cookie 字符串
 * @return string 修复后的 cookie
 */
function fix_ncm_cookie($cookie) {
    $cookie = (string) $cookie;
    if ($cookie === '') {
        return '';
    }
    $pairs = explode(';', $cookie);
    $fixed = [];
    foreach ($pairs as $pair) {
        $trimmed = trim($pair);
        if ($trimmed === '') {
            continue;
        }
        $eqIdx = strpos($trimmed, '=');
        if ($eqIdx === false) {
            $fixed[] = $trimmed;
            continue;
        }
        $key   = trim(substr($trimmed, 0, $eqIdx));
        $value = str_replace('=', '%3D', trim(substr($trimmed, $eqIdx + 1)));
        $fixed[] = $key . '=' . $value;
    }
    return implode('; ', $fixed);
}

/**
 * 通用网易云 API cURL 请求函数
 *
 * 使用 POST + application/x-www-form-urlencoded 调用 music.163.com 接口。
 *
 * @param string $url    完整的网易云 API 地址
 * @param array  $params 表单参数
 * @param string $cookie cookie 字符串（可选，VIP / 登录态接口需要）
 * @return array JSON 解码后的关联数组；失败时返回 ['code' => 500, 'message' => ...]
 */
function ncm_request($url, array $params = [], $cookie = '') {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($params),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/x-www-form-urlencoded',
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/121.0.0.0 Safari/537.36',
            'Referer: https://music.163.com',
            'Origin: https://music.163.com',
        ],
    ]);
    if ($cookie !== '') {
        curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    }
    $body  = curl_exec($ch);
    $errno = curl_errno($ch);
    $err   = curl_error($ch);
    curl_close($ch);
    if ($errno !== 0) {
        return ['code' => 500, 'message' => 'cURL 请求失败: ' . $err];
    }
    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        return ['code' => 500, 'message' => '网易云返回非 JSON 数据', 'raw' => $body];
    }
    return $decoded;
}

/**
 * 从网易云响应头中提取 Set-Cookie 里的 MUSIC_U / __csrf 等字段
 *
 * 用于扫码登录成功后从响应头里取出 cookie 返回给前端。
 *
 * @param string $headerText cURL 拿到的响应头文本
 * @return string 形如 "MUSIC_U=xxx; __csrf=yyy"
 */
function ncm_extract_cookies($headerText) {
    $cookies = [];
    if (preg_match_all('/Set-Cookie:\s*([^;=]+)=([^;]+)/i', $headerText, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $m) {
            $name  = trim($m[1]);
            $value = trim($m[2]);
            if (in_array($name, ['MUSIC_U', '__csrf', 'NMTID'], true)) {
                $cookies[$name] = $name . '=' . $value;
            }
        }
    }
    return implode('; ', array_values($cookies));
}

/**
 * 带 cookie 的网易云请求，且返回包含响应头（用于扫码登录拿 cookie）
 *
 * @param string $url
 * @param array  $params
 * @param string $cookie
 * @return array {body: array, setCookie: string}
 */
function ncm_request_with_header($url, array $params = [], $cookie = '') {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($params),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/x-www-form-urlencoded',
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/121.0.0.0 Safari/537.36',
            'Referer: https://music.163.com',
            'Origin: https://music.163.com',
        ],
    ]);
    if ($cookie !== '') {
        curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    }
    $response   = curl_exec($ch);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headerText = substr($response, 0, $headerSize);
    $bodyText   = substr($response, $headerSize);
    $decoded    = json_decode($bodyText, true);
    if (!is_array($decoded)) {
        $decoded = [];
    }
    return [
        'body'      => $decoded,
        'setCookie' => ncm_extract_cookies($headerText),
    ];
}
