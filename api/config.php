<?php
/**
 * 站点配置 API
 *
 * GET  : 返回所有配置（从 config 表读取，返回 JSON）
 * POST : 保存配置（接收 JSON body，逐个写入 config 表）
 *
 * 配置 value 支持任意 JSON 类型，存储时字符串化，读取时还原。
 */

require_once __DIR__ . '/../includes/helpers.php';

set_cors();

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';

if ($method === 'GET') {
    // 返回所有配置
    json_response(get_all_config());
} elseif ($method === 'POST') {
    $input = get_input();
    if (empty($input)) {
        json_error('No config data provided');
    }

    // 逐个写入 config 表
    foreach ($input as $key => $value) {
        // key 仅允许字母数字下划点，防止异常 key
        $safeKey = preg_replace('/[^a-zA-Z0-9\_\.\-]/', '', (string) $key);
        if ($safeKey === '') {
            continue;
        }
        set_config($safeKey, $value);
    }

    json_response(['success' => true, 'config' => get_all_config()]);
} else {
    json_error('Method not allowed', 405);
}
