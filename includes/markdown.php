<?php
/**
 * Markdown 解析入口
 *
 * InfinityFree 无法使用 composer，因此直接引入 Parsedown 单文件版。
 * 若 includes/Parsedown.php 尚未下载替换，会自动使用兜底的极简实现。
 *
 * 使用方式：
 *   require_once __DIR__ . '/includes/markdown.php';
 *   $html = Parsedown::instance()->text($markdownText);
 */

require_once __DIR__ . '/Parsedown.php';
