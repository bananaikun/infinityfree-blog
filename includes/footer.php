<?php
/**
 * 公共尾部模板 footer.php
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 依赖 header.php 已被引入（提供 getCfg() 与 $SITE 配置数组）。
 * 若 header 未正常引入，这里会尝试兜底取值。
 */

if (!function_exists('getCfg')) {
    /* 兜底 getCfg，避免 header 未引入时报错 */
    function getCfg($key, $default = null) {
        global $SITE_CONFIG;
        if (isset($SITE_CONFIG) && is_array($SITE_CONFIG) && array_key_exists($key, $SITE_CONFIG)) {
            return $SITE_CONFIG[$key];
        }
        return $default;
    }
}

/* 读取 ICP / 底部信息 */
$icpConfig = getCfg('icpConfig', ['name' => '', 'link' => '']);
if (!is_array($icpConfig)) { $icpConfig = ['name' => '', 'link' => '']; }
$icpName = isset($icpConfig['name']) ? $icpConfig['name'] : '';
$icpLink = isset($icpConfig['link']) ? $icpConfig['link'] : '';

$buildDate = getCfg('buildDate', date('Y-m-d\TH:i'));
$authorName = getCfg('authorName', 'HaYenai');

/* 当前年份 */
$year = date('Y');
?>

    </main><!-- /#app-mount-root -->

    <!-- 浮动音乐播放器（由 music.js 填充内容） -->
    <div id="floating-player" class="floating-player" aria-hidden="true">
        <div class="floating-player-inner">
            <div class="floating-player-cover" id="floating-cover">
                <div class="floating-cover-center"></div>
            </div>
            <div class="floating-player-info">
                <span class="floating-player-title" id="floating-title">未播放</span>
                <span class="floating-player-lyric" id="floating-lyric"></span>
            </div>
            <div class="floating-player-controls">
                <button id="floating-play-btn" class="floating-play-btn" aria-label="播放/暂停">
                    <svg class="icon-play" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                    <svg class="icon-pause" viewBox="0 0 24 24" fill="currentColor"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>
                </button>
                <button id="floating-next-btn" class="floating-next-btn" aria-label="下一首">
                    <svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 18l8.5-6L6 6v12zM16 6v12h2V6h-2z"/></svg>
                </button>
            </div>
        </div>
        <div class="floating-player-progress" id="floating-progress-wrap">
            <div class="floating-player-progress-bar" id="floating-progress"></div>
        </div>
    </div>

    <!-- 首页底部歌词栏 -->
    <div id="lyric-bar" class="lyric-bar" aria-hidden="true">
        <span id="lyric-bar-text" class="lyric-bar-text"></span>
    </div>

    <!-- 全局工具箱 -->
    <div id="global-toolbox" class="global-toolbox" aria-hidden="true">
        <button class="toolbox-btn" id="toolbox-backtop" title="回到顶部" aria-label="回到顶部">↑</button>
        <button class="toolbox-btn" id="toolbox-share" title="分享" aria-label="分享">↗</button>
        <button class="toolbox-btn" id="toolbox-theme" title="主题" aria-label="切换主题">◐</button>
    </div>

    <!-- 底部信息区 -->
    <footer id="site-footer" class="site-footer">
        <div class="footer-inner">
            <div class="footer-meta">
                <span class="footer-author">© <?= $year ?> <?= htmlspecialchars($authorName, ENT_QUOTES) ?></span>
                <span class="footer-sep">·</span>
                <span class="footer-uptime">已运行 <span id="site-uptime" class="uptime-value">--</span></span>
            </div>
            <?php if (!empty($icpName)): ?>
                <div class="footer-icp">
                    <?php if (!empty($icpLink)): ?>
                        <a href="<?= htmlspecialchars($icpLink, ENT_QUOTES) ?>" target="_blank" rel="noopener noreferrer nofollow" class="icp-link">
                            <?= htmlspecialchars($icpName, ENT_QUOTES) ?>
                        </a>
                    <?php else: ?>
                        <span class="icp-text"><?= htmlspecialchars($icpName, ENT_QUOTES) ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="footer-powered">
                <span>Powered by InfinityFree · Migrated from Next.js</span>
            </div>
        </div>
    </footer>

    <!-- 站点配置数据（供 JS 使用） -->
    <script>
        window.SITE_BUILD_DATE = <?= json_encode($buildDate, JSON_UNESCAPED_SLASHES) ?>;
    </script>

    <!-- JS 文件：按依赖顺序加载 -->
    <script src="/assets/js/background.js" defer></script>
    <script src="/assets/js/danmaku.js" defer></script>
    <script src="/assets/js/music.js" defer></script>
    <script src="/assets/js/main.js" defer></script>

    <!-- highlight.js -->
    <script src="https://cdn.jsdelivr.net/npm/highlight.js@11.9.0/lib/highlight.min.js" defer></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.hljs) {
                document.querySelectorAll('pre code').forEach(function (b) {
                    try { window.hljs.highlightElement(b); } catch (e) {}
                });
            }
        });
    </script>

    <!-- KaTeX 渲染（按需） -->
    <script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/contrib/auto-render.min.js" defer></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.renderMathInElement) {
                try {
                    window.renderMathInElement(document.body, {
                        delimiters: [
                            {left: '$$', right: '$$', display: true},
                            {left: '$',  right: '$',  display: false},
                            {left: '\\(', right: '\\)', display: false},
                            {left: '\\[', right: '\\]', display: true}
                        ],
                        throwOnError: false
                    });
                } catch (e) {}
            }
        });
    </script>

</body>
</html>
