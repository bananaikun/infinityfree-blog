<?php
/**
 * 公共头部模板 header.php
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 接收参数（在使用前通过变量传入）：
 *   $page_title  页面标题（追加在站点名之后）
 *   $page_class  页面专属 class（挂在 <body> 上）
 *
 * 依赖：上游应已引入 includes/config.php，提供 $SITE_CONFIG 数组或 getConfig() 函数。
 * 若缺失，则使用内置默认配置，保证页面不报错。
 */

if (!defined('SITE_BASE_URL')) {
    define('SITE_BASE_URL', '');
}

/**
 * 安全读取站点配置
 * 优先级：$SITE_CONFIG 全局数组 > getConfig() 函数 > 默认值
 */
if (!function_exists('getCfg')) {
    function getCfg($key, $default = null) {
        global $SITE_CONFIG;
        if (isset($SITE_CONFIG) && is_array($SITE_CONFIG) && array_key_exists($key, $SITE_CONFIG)) {
            return $SITE_CONFIG[$key];
        }
        if (function_exists('get_config')) {
            return get_config($key, $default);
        }
        return $default;
    }
}

/* ---------- 默认配置（与原 siteConfig.json 对齐） ---------- */
$DEFAULT_CONFIG = [
    'authorName'   => 'HaYenai',
    'title'        => 'HaYenai の 宝藏之地',
    'navTitle'     => 'HaYenai',
    'navSuffix'    => 'の',
    'navAfter'     => '宝藏之地',
    'avatarUrl'    => '/uploads/eb7ed2faaadc181e.jpg',
    'faviconUrl'   => '/uploads/eb7ed2faaadc181e.jpg',
    'bgImages'     => [],
    'cloudMusicIds'=> [],
    'danmakuList'  => [],
    'buildDate'    => date('Y-m-d\TH:i'),
    'themeColors'  => ['#6366f1', '#a855f7', '#ec4899', '#f43f5e'],
    'useGradient'  => false,
    'bgToggle'     => true,
    'bgInterval'   => 15000,
    'bgBlur'       => 0,
    'bgDim'        => 0,
    'musicAutoPlay'=> false,
    'musicVolume'  => 1,
    'musicPlayMode'=> 'single',
    'icpConfig'    => ['name' => '', 'link' => ''],
    'gitalkConfig' => [
        'clientID' => '', 'clientSecret' => '', 'repo' => '',
        'owner' => '', 'admin' => [''],
    ],
];

/* ---------- 合并运行时配置，组装最终配置数组 ---------- */
$SITE = [];
foreach ($DEFAULT_CONFIG as $k => $v) {
    $SITE[$k] = getCfg($k, $v);
}
// 子数组（对象）单独兜底
if (!is_array($SITE['icpConfig']))  { $SITE['icpConfig']  = $DEFAULT_CONFIG['icpConfig']; }
if (!is_array($SITE['gitalkConfig'])){ $SITE['gitalkConfig']= $DEFAULT_CONFIG['gitalkConfig']; }
if (!is_array($SITE['themeColors'])){ $SITE['themeColors'] = $DEFAULT_CONFIG['themeColors']; }
if (!is_array($SITE['bgImages']))   { $SITE['bgImages']    = $DEFAULT_CONFIG['bgImages']; }
if (!is_array($SITE['danmakuList'])){ $SITE['danmakuList'] = $DEFAULT_CONFIG['danmakuList']; }
if (!is_array($SITE['cloudMusicIds'])){ $SITE['cloudMusicIds'] = $DEFAULT_CONFIG['cloudMusicIds']; }

/* ---------- 页面标题 ---------- */
$siteTitle  = $SITE['title'];
$pageTitle  = isset($page_title) ? $page_title : '';
$pageClass  = isset($page_class) ? $page_class : '';
$fullTitle  = $pageTitle ? ($pageTitle . ' · ' . $siteTitle) : $siteTitle;
$faviconUrl = $SITE['faviconUrl'];
$avatarUrl  = $SITE['avatarUrl'];

/* ---------- 导航项 ---------- */
$navLinks = [
    ['name' => '首页',   'href' => '/index.php'],
    ['name' => '文章',   'href' => '/posts.php'],
    ['name' => '杂谈',   'href' => '/chatter.php'],
    ['name' => '说说',   'href' => '/moments.php'],
    ['name' => '照片墙', 'href' => '/photowall.php'],
    ['name' => '音乐',   'href' => '/music.php'],
    ['name' => '项目',   'href' => '/projects.php'],
    ['name' => '友链',   'href' => '/friends.php'],
    ['name' => '关于',   'href' => '/about.php'],
    ['name' => '时间线', 'href' => '/timeline.php'],
];

// 当前请求路径，用于高亮当前导航项
$currentPath = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';

/* ---------- 输出配置到 JS ---------- */
$jsConfig = [
    'title'         => $SITE['title'],
    'authorName'    => $SITE['authorName'],
    'navTitle'      => $SITE['navTitle'],
    'navSuffix'     => $SITE['navSuffix'],
    'navAfter'      => $SITE['navAfter'],
    'avatarUrl'     => $avatarUrl,
    'bgImages'      => $SITE['bgImages'],
    'cloudMusicIds' => $SITE['cloudMusicIds'],
    'danmakuList'   => $SITE['danmakuList'],
    'themeColors'   => $SITE['themeColors'],
    'useGradient'   => $SITE['useGradient'],
    'bgToggle'      => $SITE['bgToggle'],
    'bgInterval'    => (int)$SITE['bgInterval'],
    'bgBlur'        => (int)$SITE['bgBlur'],
    'bgDim'         => (int)$SITE['bgDim'],
    'musicAutoPlay' => $SITE['musicAutoPlay'],
    'musicVolume'   => (float)$SITE['musicVolume'],
    'musicPlayMode' => $SITE['musicPlayMode'],
    'buildDate'     => $SITE['buildDate'],
    'icpConfig'     => $SITE['icpConfig'],
    'gitalkConfig'  => $SITE['gitalkConfig'],
];
?>
<!DOCTYPE html>
<html lang="zh-CN" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="description" content="<?= htmlspecialchars($SITE['title'], ENT_QUOTES) ?>">
    <title><?= htmlspecialchars($fullTitle, ENT_QUOTES) ?></title>

    <!-- Favicon -->
    <link rel="icon" href="<?= htmlspecialchars($faviconUrl, ENT_QUOTES) ?>">
    <link rel="apple-touch-icon" href="<?= htmlspecialchars($faviconUrl, ENT_QUOTES) ?>">

    <!-- 主样式 -->
    <link rel="stylesheet" href="/assets/css/style.css">

    <!-- Gitalk 评论 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/gitalk@1.7.2/dist/gitalk.min.css">

    <!-- highlight.js 代码高亮 CSS（atom-one-dark 兼容暗色） -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/highlight.js@11.9.0/styles/atom-one-dark.min.css">

    <!-- KaTeX 数学公式 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">

    <!-- 防止首屏闪烁：在 React 之前注入主题 -->
    <script>
        (function () {
            try {
                var t = localStorage.getItem('theme');
                if (!t) {
                    t = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                }
                document.documentElement.setAttribute('data-theme', t);
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        })();
    </script>
</head>
<body class="<?= htmlspecialchars($pageClass, ENT_QUOTES) ?>">
    <!-- 背景轮播容器 -->
    <div id="bg-slider" aria-hidden="true"></div>

    <!-- 装饰渐变层 -->
    <div id="bg-decoration" aria-hidden="true">
        <div class="bg-blur bg-blur-1"></div>
        <div class="bg-blur bg-blur-2"></div>
    </div>

    <!-- 弹幕容器 -->
    <div id="danmaku-container" aria-hidden="true"></div>

    <!-- 点击特效容器 -->
    <div id="click-effect-container" aria-hidden="true"></div>

    <!-- 启动画面 -->
    <div id="splash-screen" aria-hidden="true">
        <div class="splash-inner">
            <div class="splash-spinner"></div>
            <p class="splash-text">加载中喵~</p>
        </div>
    </div>

    <!-- PC 端导航栏 -->
    <header id="navbar" class="navbar">
        <div class="navbar-inner">
            <a href="/index.php" class="navbar-brand">
                <?= htmlspecialchars($SITE['navTitle'], ENT_QUOTES) ?>
                <span class="brand-suffix"><?= htmlspecialchars($SITE['navSuffix'], ENT_QUOTES) ?></span>
                <?= htmlspecialchars($SITE['navAfter'], ENT_QUOTES) ?>
            </a>
            <nav class="navbar-nav" aria-label="主导航">
                <?php foreach ($navLinks as $link):
                    $isActive = ($currentPath === $link['href']) || ($currentPath === rtrim($link['href'], '.php') . '/');
                ?>
                    <a href="<?= $link['href'] ?>" class="nav-link<?= $isActive ? ' active' : '' ?>">
                        <?= htmlspecialchars($link['name'], ENT_QUOTES) ?>
                    </a>
                <?php endforeach; ?>
                <span class="nav-divider">|</span>
                <a href="/admin.php" class="nav-link nav-link-settings">⚙ 设置</a>
            </nav>
        </div>
    </header>

    <!-- 手机端导航：右侧悬浮按钮 + 展开菜单 -->
    <div class="mobile-nav-wrap" aria-hidden="false">
        <button id="mobile-menu-btn" class="mobile-menu-btn" aria-label="打开菜单" aria-expanded="false">
            <span class="bar"></span><span class="bar"></span><span class="bar"></span>
        </button>
    </div>

    <div id="mobile-menu" class="mobile-menu" aria-hidden="true">
        <div class="mobile-menu-header">
            <span class="mobile-menu-title">菜单</span>
            <button id="mobile-menu-close" class="mobile-menu-close" aria-label="关闭菜单">✕</button>
        </div>
        <nav class="mobile-menu-nav">
            <?php foreach ($navLinks as $link):
                $isActive = ($currentPath === $link['href']);
            ?>
                <a href="<?= $link['href'] ?>" class="mobile-nav-link<?= $isActive ? ' active' : '' ?>">
                    <?= htmlspecialchars($link['name'], ENT_QUOTES) ?>
                </a>
            <?php endforeach; ?>
            <a href="/admin.php" class="mobile-nav-link mobile-nav-settings">⚙ 设置</a>
        </nav>
    </div>

    <!-- 主题切换按钮（浮动） -->
    <button id="theme-toggle" class="theme-toggle" aria-label="切换主题" title="切换日/夜模式">
        <span class="theme-icon theme-icon-sun">☀</span>
        <span class="theme-icon theme-icon-moon">☾</span>
    </button>

    <!-- 主内容容器 -->
    <main id="app-mount-root" class="app-root<?= $pageClass ? ' page-' . htmlspecialchars($pageClass, ENT_QUOTES) : '' ?>">
        <!-- 主题切换遮罩，用于切换时短暂全屏效果 -->
        <div id="theme-transition-mask" class="theme-transition-mask" aria-hidden="true"></div>

        <!-- 输出配置到 JS 变量 -->
        <script>
            window.SITE_CONFIG = <?= json_encode($jsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        </script>
