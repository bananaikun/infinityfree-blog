<?php
/**
 * Parsedown 占位文件
 *
 * 完整 Parsedown 类代码较长，请从官方仓库下载最新版本替换本文件：
 *   https://raw.githubusercontent.com/erusev/parsedown/master/Parsedown.php
 *
 * 下载方法（任选其一）：
 *   1. 浏览器打开上面链接，另存为 includes/Parsedown.php
 *   2. 命令行：
 *        curl -L -o includes/Parsedown.php \
 *          https://raw.githubusercontent.com/erusev/parsedown/master/Parsedown.php
 *
 * 替换前，下方提供一个极简兜底实现，仅支持基础 Markdown 语法
 * （标题、粗体/斜体、行内代码、链接、图片、列表、段落、引用、代码块），
 * 避免在未下载时整站白屏。建议尽快下载完整版以获得完整渲染效果。
 */

if (!class_exists('Parsedown')) {
    /**
     * 极简 Markdown 解析（兜底实现）
     */
    class Parsedown
    {
        /**
         * 单例
         *
         * @return Parsedown
         */
        public static function instance()
        {
            static $instance = null;
            if ($instance === null) {
                $instance = new self();
            }
            return $instance;
        }

        /**
         * 解析 Markdown 文本为 HTML
         *
         * @param string $text
         * @return string
         */
        public function text($text)
        {
            $text = (string) $text;
            $text = str_replace(["\r\n", "\r"], "\n", $text);

            // 提取代码块（```...```），避免内部被转义/解析
            $blocks = [];
            $text = preg_replace_callback('/```(?:[^\n]*)\n([\s\S]*?)```/', function ($m) use (&$blocks) {
                $code = $m[1];
                $code = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
                $key = "\x00BLOCK" . count($blocks) . "\x00";
                $blocks[$key] = '<pre><code>' . $code . '</code></pre>';
                return $key;
            }, $text);

            // 转义 HTML
            $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

            // 标题
            $text = preg_replace('/^######\s+(.*)$/m', '<h6>$1</h6>', $text);
            $text = preg_replace('/^#####\s+(.*)$/m', '<h5>$1</h5>', $text);
            $text = preg_replace('/^####\s+(.*)$/m', '<h4>$1</h4>', $text);
            $text = preg_replace('/^###\s+(.*)$/m', '<h3>$1</h3>', $text);
            $text = preg_replace('/^##\s+(.*)$/m', '<h2>$1</h2>', $text);
            $text = preg_replace('/^#\s+(.*)$/m', '<h1>$1</h1>', $text);

            // 引用
            $text = preg_replace('/^&gt;\s?(.*)$/m', '<blockquote>$1</blockquote>', $text);

            // 图片
            $text = preg_replace('/!\[([^\]]*)\]\(([^)]+)\)/', '<img src="$2" alt="$1" />', $text);

            // 链接
            $text = preg_replace('/\[([^\]]+)\]\(([^)]+)\)/', '<a href="$2">$1</a>', $text);

            // 行内代码
            $text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);

            // 粗体 + 斜体
            $text = preg_replace('/\*\*\*([^\*]+)\*\*\*/', '<strong><em>$1</em></strong>', $text);
            $text = preg_replace('/\*\*([^\*]+)\*\*/', '<strong>$1</strong>', $text);
            $text = preg_replace('/\*([^\*]+)\*/', '<em>$1</em>', $text);

            // 无序列表
            $text = preg_replace('/^[\-\*\+]\s+(.*)$/m', '<li>$1</li>', $text);
            $text = preg_replace('/(<li>[\s\S]*?<\/li>)/', '<ul>$1</ul>', $text);

            // 水平线
            $text = preg_replace('/^---+$/m', '<hr />', $text);

            // 段落：按空行分割
            $paragraphs = preg_split('/\n{2,}/', $text);
            $out = '';
            foreach ($paragraphs as $p) {
                $p = trim($p);
                if ($p === '') {
                    continue;
                }
                // 块级元素不再包 <p>
                if (preg_match('/^<(h\d|ul|ol|blockquote|pre|hr|img|table)/i', $p)) {
                    $out .= $p . "\n";
                } else {
                    // 单个换行转 <br>
                    $p = nl2br($p);
                    $out .= '<p>' . $p . '</p>' . "\n";
                }
            }

            // 还原代码块
            foreach ($blocks as $key => $html) {
                $out = str_replace($key, $html, $out);
            }

            return $out;
        }
    }
}
