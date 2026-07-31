<?php
/**
 * 首页 index.php
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 布局：
 *   - 第一行：左侧个人信息卡 + 右侧云音乐播放器卡片
 *   - 歌词栏（footer.php 已提供全局 lyric-bar，播放器卡片内含歌词面板）
 *   - 第二行：文章轮播 + 照片墙入口 + 杂谈轮播 + 主题切换器
 *   - 底部数据面板（运行时长、技术栈徽章、催更按钮、ICP 备案）
 */

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/markdown.php';

/* ---------- 页面元信息 ---------- */
$page_title = '首页';
$page_class = 'home';

/* ---------- 读取站点配置（合并到 $SITE_CONFIG 供 header 使用） ---------- */
$SITE_CONFIG = get_all_config();

/* ---------- 从 MySQL 读取最新 5 篇文章 ---------- */
$posts = [];
try {
    $stmt = db()->prepare(
        'SELECT slug, title, description, tags, cover, date
         FROM posts
         WHERE status = :status
         ORDER BY date DESC, id DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':status', 'published', PDO::PARAM_STR);
    $stmt->bindValue(':limit', 5, PDO::PARAM_INT);
    $stmt->execute();
    $posts = $stmt->fetchAll();
} catch (PDOException $e) {
    $posts = [];
}

/* ---------- 从 MySQL 读取最新 5 条杂谈 ---------- */
$chatters = [];
try {
    $stmt = db()->prepare(
        'SELECT slug, title, content, mood, cover, date
         FROM chatters
         ORDER BY date DESC, id DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':limit', 5, PDO::PARAM_INT);
    $stmt->execute();
    $chatters = $stmt->fetchAll();
} catch (PDOException $e) {
    $chatters = [];
}

/* ---------- 统计 data/uploads/ 下的照片数量 ---------- */
$photoCount = 0;
if (defined('UPLOAD_DIR') && is_dir(UPLOAD_DIR)) {
    $mediaExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'ico'];
    foreach (glob(UPLOAD_DIR . '/*') as $file) {
        if (!is_file($file)) {
            continue;
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $ext = preg_replace('/[^a-z0-9]/', '', $ext);
        if (in_array($ext, $mediaExts, true)) {
            $photoCount++;
        }
    }
}

/* ---------- 社交链接：优先读 config.socials，否则用 gitalk owner 兜底 ---------- */
$socials = [];
if (isset($SITE_CONFIG['socials']) && is_array($SITE_CONFIG['socials'])) {
    $socials = $SITE_CONFIG['socials'];
} else {
    $gitalk = isset($SITE_CONFIG['gitalkConfig']) && is_array($SITE_CONFIG['gitalkConfig'])
        ? $SITE_CONFIG['gitalkConfig']
        : [];
    $owner = isset($gitalk['owner']) ? $gitalk['owner'] : '';
    if ($owner) {
        $socials[] = [
            'name' => 'GitHub',
            'url'  => 'https://github.com/' . $owner,
            'icon' => 'GH',
        ];
    }
}

/* ---------- 工具：解析 tags JSON ---------- */
function home_parse_tags($tagsJson) {
    if (empty($tagsJson)) {
        return [];
    }
    $decoded = json_decode($tagsJson, true);
    return is_array($decoded) ? $decoded : [];
}

/* ---------- 站点头像 / 名字 / 简介 ---------- */
$avatarUrl = isset($SITE_CONFIG['avatarUrl']) ? $SITE_CONFIG['avatarUrl'] : '/api/img.php?name=eb7ed2faaadc181e.jpg';
$authorName = isset($SITE_CONFIG['authorName']) ? $SITE_CONFIG['authorName'] : 'HaYenai';
$siteBio = isset($SITE_CONFIG['bio']) ? $SITE_CONFIG['bio'] : (isset($SITE_CONFIG['description']) ? $SITE_CONFIG['description'] : '欢迎来到我的小站~');

/* 引入公共头部 */
require_once __DIR__ . '/includes/header.php';
?>

<!-- ============ 首页栅格布局 ============ -->
<div class="home-grid">

    <!-- ===== 第一行 · 左：个人信息卡 ===== -->
    <section class="profile-card glass-card animate-fade-in-up">
        <img class="profile-avatar"
             src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES) ?>"
             alt="<?= htmlspecialchars($authorName, ENT_QUOTES) ?>"
             onerror="this.src='/api/img.php?name=eb7ed2faaadc181e.jpg'">
        <h2 class="profile-name"><?= htmlspecialchars($authorName, ENT_QUOTES) ?></h2>
        <p class="profile-bio"><?= htmlspecialchars($siteBio, ENT_QUOTES) ?></p>

        <!-- 社交链接 -->
        <?php if (!empty($socials)): ?>
            <div class="profile-socials">
                <?php foreach ($socials as $s):
                    $sName = isset($s['name']) ? $s['name'] : '';
                    $sUrl  = isset($s['url']) ? $s['url'] : '#';
                    $sIcon = isset($s['icon']) ? $s['icon'] : mb_substr($sName, 0, 1);
                ?>
                    <a class="social-btn"
                       href="<?= htmlspecialchars($sUrl, ENT_QUOTES) ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       title="<?= htmlspecialchars($sName, ENT_QUOTES) ?>">
                        <?= htmlspecialchars($sIcon, ENT_QUOTES) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- 照片数量入口 -->
        <a class="profile-photo-count" href="/photowall.php" style="margin-top:1rem;font-size:0.85rem;color:var(--c-primary);text-decoration:none;">
            📷 共 <?= (int) $photoCount ?> 张照片
        </a>
    </section>

    <!-- ===== 第一行 · 右：云音乐播放器卡片 ===== -->
    <section class="home-player glass-card animate-fade-in-up">
        <div class="music-player">
            <div class="music-player-top">
                <div class="music-cover" id="home-music-cover"></div>
                <div class="music-info">
                    <div class="music-title" id="home-music-title">未播放</div>
                    <div class="music-artist" id="home-music-artist">点击下方按钮开始播放</div>
                    <!-- 进度条（music.js 会绑定 .progress-bar 点击跳转） -->
                    <div class="music-progress">
                        <div class="progress-bar" id="home-progress-bar"></div>
                    </div>
                    <!-- 控制按钮（music.js 绑定 #player-* 按钮） -->
                    <div class="music-controls">
                        <button class="music-btn" id="player-prev-btn" aria-label="上一首">⏮</button>
                        <button class="music-btn" id="player-play-btn" aria-label="播放/暂停">▶</button>
                        <button class="music-btn" id="player-next-btn" aria-label="下一首">⏭</button>
                        <button class="music-btn" id="player-mode-btn" aria-label="播放模式">🔁</button>
                    </div>
                    <!-- 音量（music.js 绑定 .volume-slider） -->
                    <div class="music-volume">
                        <input type="range" class="volume-slider" min="0" max="1" step="0.01" value="1" aria-label="音量">
                    </div>
                </div>
            </div>
            <!-- 歌词面板（music.js 自动渲染 .lyrics-panel） -->
            <div class="lyrics-panel" id="home-lyrics-panel"></div>
            <!-- 播放列表（music.js 自动渲染 .playlist） -->
            <div class="playlist" id="home-playlist"></div>
        </div>
    </section>

    <!-- ===== 第二行 · 左：文章轮播 ===== -->
    <section class="posts-carousel glass-card animate-fade-in-up">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
            <h3 class="section-title" style="margin:0;">最新文章</h3>
            <a href="/posts/" style="font-size:0.85rem;color:var(--c-primary);text-decoration:none;">查看全部 →</a>
        </div>
        <?php if (!empty($posts)): ?>
            <div class="carousel">
                <?php foreach ($posts as $p):
                    $pSlug = isset($p['slug']) ? $p['slug'] : '';
                    $pTitle = isset($p['title']) ? $p['title'] : '';
                    $pDesc = isset($p['description']) ? $p['description'] : '';
                    $pDate = isset($p['date']) ? format_date($p['date']) : '';
                    $pCover = isset($p['cover']) ? $p['cover'] : '';
                    $pTags = home_parse_tags(isset($p['tags']) ? $p['tags'] : null);
                ?>
                    <a class="post-card glass-card" href="/posts/post.php?slug=<?= urlencode($pSlug) ?>" style="text-decoration:none;color:inherit;">
                        <?php if ($pCover): ?>
                            <img src="<?= htmlspecialchars($pCover, ENT_QUOTES) ?>" alt="" style="width:100%;height:140px;object-fit:cover;border-radius:var(--r-sm);margin-bottom:0.75rem;" loading="lazy">
                        <?php endif; ?>
                        <div class="post-card-title"><?= htmlspecialchars($pTitle, ENT_QUOTES) ?></div>
                        <div class="post-card-excerpt"><?= htmlspecialchars(mb_strimwidth($pDesc, 0, 120, '…', 'UTF-8'), ENT_QUOTES) ?></div>
                        <div class="post-card-meta">
                            <span><?= htmlspecialchars($pDate, ENT_QUOTES) ?></span>
                            <?php if (!empty($pTags)): ?>
                                <span><?= htmlspecialchars(implode(' · ', array_slice($pTags, 0, 2)), ENT_QUOTES) ?></span>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p style="color:var(--text-muted);text-align:center;padding:2rem 0;">暂无文章，快去写第一篇吧~</p>
        <?php endif; ?>
    </section>

    <!-- ===== 第二行 · 右：照片墙入口 ===== -->
    <section class="photowall-preview glass-card animate-fade-in-up" style="display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:2rem;">
        <div style="font-size:3rem;margin-bottom:0.5rem;">📸</div>
        <h3 class="section-title" style="margin:0 0 0.5rem;">照片墙</h3>
        <p style="color:var(--text-muted);font-size:0.875rem;margin-bottom:1rem;">共 <?= (int) $photoCount ?> 张照片</p>
        <a class="btn btn-primary" href="/photowall.php">进入照片墙</a>
    </section>

    <!-- ===== 第二行 · 杂谈轮播 ===== -->
    <section class="chatter-preview glass-card animate-fade-in-up">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;">
            <h3 class="section-title" style="margin:0;">最新杂谈</h3>
            <a href="/chatter/" style="font-size:0.85rem;color:var(--c-primary);text-decoration:none;">查看全部 →</a>
        </div>
        <?php if (!empty($chatters)): ?>
            <div class="carousel">
                <?php foreach ($chatters as $c):
                    $cSlug = isset($c['slug']) ? $c['slug'] : '';
                    $cTitle = isset($c['title']) ? $c['title'] : '无题';
                    $cContent = isset($c['content']) ? $c['content'] : '';
                    $cMood = isset($c['mood']) ? $c['mood'] : '';
                    $cDate = isset($c['date']) ? format_date($c['date']) : '';
                ?>
                    <a class="post-card glass-card" href="/chatter/view.php?slug=<?= urlencode($cSlug) ?>" style="text-decoration:none;color:inherit;">
                        <div class="post-card-title"><?= htmlspecialchars($cTitle, ENT_QUOTES) ?></div>
                        <div class="post-card-excerpt"><?= htmlspecialchars(mb_strimwidth(strip_tags($cContent), 0, 120, '…', 'UTF-8'), ENT_QUOTES) ?></div>
                        <div class="post-card-meta">
                            <span><?= htmlspecialchars($cDate, ENT_QUOTES) ?></span>
                            <?php if ($cMood): ?>
                                <span><?= htmlspecialchars($cMood, ENT_QUOTES) ?></span>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p style="color:var(--text-muted);text-align:center;padding:2rem 0;">暂无杂谈~</p>
        <?php endif; ?>
    </section>

    <!-- ===== 第二行 · 主题切换器 ===== -->
    <section class="theme-toggle-block glass-card animate-fade-in-up" style="display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:2rem;">
        <div style="font-size:3rem;margin-bottom:0.5rem;">🌗</div>
        <h3 class="section-title" style="margin:0 0 0.5rem;">主题切换</h3>
        <p style="color:var(--text-muted);font-size:0.875rem;margin-bottom:1rem;">日间 / 夜间 / 跟随系统</p>
        <button class="btn btn-ghost" id="home-theme-btn">切换主题</button>
    </section>

    <!-- ===== 底部数据面板 ===== -->
    <section class="dashboard-panel glass-card animate-fade-in-up">
        <h3 class="section-title">数据面板</h3>
        <div class="dashboard-stats">
            <div class="stat-card">
                <div class="stat-value" id="home-uptime">--</div>
                <div class="stat-label">已运行</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?= count($posts) ?></div>
                <div class="stat-label">最新文章</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?= count($chatters) ?></div>
                <div class="stat-label">最新杂谈</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?= (int) $photoCount ?></div>
                <div class="stat-label">照片数量</div>
            </div>
        </div>

        <!-- 技术栈徽章 -->
        <div style="margin-top:1.5rem;display:flex;flex-wrap:wrap;gap:0.5rem;justify-content:center;">
            <?php
            $techStack = ['PHP', 'MySQL', 'PDO', 'Parsedown', 'KaTeX', 'highlight.js', 'Gitalk'];
            foreach ($techStack as $tech):
            ?>
                <span style="padding:0.25em 0.75em;border-radius:999px;background:var(--bg-overlay);font-size:0.75rem;color:var(--text-muted);border:1px solid var(--card-border);">
                    <?= htmlspecialchars($tech, ENT_QUOTES) ?>
                </span>
            <?php endforeach; ?>
        </div>

        <!-- 催更按钮 -->
        <div style="margin-top:1.5rem;text-align:center;">
            <button class="btn btn-primary" id="urge-btn">⚡ 催更一下</button>
            <span id="urge-count" style="margin-left:0.75rem;color:var(--text-muted);font-size:0.85rem;">已催更 0 次</span>
        </div>
    </section>

</div><!-- /.home-grid -->

<!-- ============ 首页专用数据（补充 SITE_CONFIG，供 JS 使用） ============ -->
<script>
    // 注意：window.SITE_CONFIG 已由 header.php 输出，这里仅补充首页专用数据
    window.HOME_DATA = <?= json_encode([
        'photoCount' => (int) $photoCount,
        'postCount'  => count($posts),
        'chatterCount' => count($chatters),
        'buildDate'  => isset($SITE_CONFIG['buildDate']) ? $SITE_CONFIG['buildDate'] : date('Y-m-d\TH:i'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>

<!-- ============ 首页交互脚本：主题按钮 + 催更按钮 ============ -->
<script>
    (function () {
        // 主题切换按钮（兼容 footer 的 #toolbox-theme / header 的 #theme-toggle）
        var themeBtn = document.getElementById('home-theme-btn');
        if (themeBtn) {
            themeBtn.addEventListener('click', function () {
                var t = document.getElementById('theme-toggle');
                if (t) { t.click(); return; }
                // 兜底：直接切换 data-theme
                var cur = document.documentElement.getAttribute('data-theme') || 'light';
                document.documentElement.setAttribute('data-theme', cur === 'dark' ? 'light' : 'dark');
                try { localStorage.setItem('theme', cur === 'dark' ? 'light' : 'dark'); } catch (e) {}
            });
        }

        // 催更按钮：调用 /api/urge.php
        var urgeBtn = document.getElementById('urge-btn');
        var urgeCountEl = document.getElementById('urge-count');
        if (urgeBtn) {
            // 先拉取当前催更计数（GET）
            fetch('/api/urge.php', { method: 'GET', credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (data && typeof data.count !== 'undefined' && urgeCountEl) {
                        urgeCountEl.textContent = '已催更 ' + data.count + ' 次';
                    }
                })
                .catch(function () {});

            urgeBtn.addEventListener('click', function () {
                urgeBtn.disabled = true;
                fetch('/api/urge.php', { method: 'POST', credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (data) {
                        if (data && typeof data.count !== 'undefined' && urgeCountEl) {
                            urgeCountEl.textContent = '已催更 ' + data.count + ' 次';
                        }
                        if (window.HaYenai && window.HaYenai.showToast) {
                            window.HaYenai.showToast('催更成功！主人快去写文章~', 'success', 2000);
                        }
                    })
                    .catch(function () {
                        if (window.HaYenai && window.HaYenai.showToast) {
                            window.HaYenai.showToast('催更失败，稍后再试~', 'error', 2000);
                        }
                    })
                    .finally(function () { urgeBtn.disabled = false; });
            });
        }
    })();
</script>

<?php
/* 引入公共尾部 */
require_once __DIR__ . '/includes/footer.php';
