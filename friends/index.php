<?php
/**
 * 友链页 friends/index.php
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 功能：
 *   - 从 friends 表查询所有友链，按 sort_order 排序
 *   - 卡片式布局：头像、名称、描述、链接
 *   - 友链申请格式说明（从 config 读取 friendLinkApplyFormat）
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/markdown.php';

/* ---------- 页面元信息 ---------- */
$page_title = '友链';
$page_class = 'friends-list';

/* ---------- 读取站点配置 ---------- */
$SITE_CONFIG = get_all_config();

/* ---------- 查询所有友链（按 sort_order 升序） ---------- */
$friends = [];
try {
    $stmt = db()->query(
        'SELECT name, url, avatar, description, sort_order
         FROM friends
         ORDER BY sort_order ASC, id ASC'
    );
    $friends = $stmt->fetchAll();
} catch (PDOException $e) {
    $friends = [];
}

/* ---------- 读取友链申请格式说明（config 表 friendLinkApplyFormat） ---------- */
$applyFormat = get_config('friendLinkApplyFormat', '');
if (!is_string($applyFormat) || $applyFormat === '') {
    // 默认申请格式说明
    $applyFormat = <<<MD
### 友链申请格式

如果想和奈奈交换友链，请按以下格式留言或发邮件~

```
名称：你的站点名
链接：https://your-site.com
头像：https://your-site.com/avatar.png
描述：一句话简介
```

**申请条件：**
- 原创内容优先
- 站点正常可访问
- 先把本站加为友链哦~
MD;
}

/* ---------- 用 Parsedown 解析申请格式说明 ---------- */
$applyHtml = Parsedown::instance()->text($applyFormat);

/* ---------- 本站信息（方便他人申请时引用） ---------- */
$siteName = isset($SITE_CONFIG['title']) ? $SITE_CONFIG['title'] : 'HaYenai の 宝藏之地';
$siteUrl  = isset($_SERVER['HTTP_HOST'])
    ? ('https://' . $_SERVER['HTTP_HOST'])
    : 'https://your-site.com';
$siteAvatar = isset($SITE_CONFIG['avatarUrl']) ? $SITE_CONFIG['avatarUrl'] : '/api/img.php?name=eb7ed2faaadc181e.jpg';
$siteDesc  = isset($SITE_CONFIG['bio'])
    ? $SITE_CONFIG['bio']
    : (isset($SITE_CONFIG['description']) ? $SITE_CONFIG['description'] : '欢迎来到我的小站~');

/* 引入公共头部 */
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container friends-page">

    <h1 class="page-title animate-fade-in-up" style="font-size:1.8rem;font-weight:900;margin-bottom:1.5rem;">
        🔗 友链
    </h1>

    <!-- ===== 友链卡片墙 ===== -->
    <?php if (empty($friends)): ?>
        <div class="glass-card animate-fade-in-up" style="padding:3rem;text-align:center;color:var(--text-muted);">
            <div style="font-size:3rem;margin-bottom:0.75rem;">🌱</div>
            <p style="font-size:1.1rem;margin:0 0 0.5rem;">还没有友链呢</p>
            <p style="font-size:0.85rem;margin:0;">快来成为第一个友链伙伴吧~</p>
        </div>
    <?php else: ?>
        <div class="friends-grid">
            <?php foreach ($friends as $f):
                $fName = isset($f['name']) ? $f['name'] : '匿名站点';
                $fUrl  = isset($f['url']) ? $f['url'] : '#';
                $fAvatar = isset($f['avatar']) ? $f['avatar'] : '';
                $fDesc = isset($f['description']) ? $f['description'] : '';
            ?>
                <a href="<?= htmlspecialchars($fUrl, ENT_QUOTES) ?>"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="friend-card glass-card animate-fade-in-up"
                   style="text-decoration:none;color:inherit;display:flex;flex-direction:column;align-items:center;text-align:center;gap:0.6rem;padding:1.5rem 1.25rem;height:100%;transition:transform .25s;">
                    <!-- 头像 -->
                    <img src="<?= htmlspecialchars($fAvatar, ENT_QUOTES) ?>"
                         alt="<?= htmlspecialchars($fName, ENT_QUOTES) ?>"
                         style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:2px solid var(--card-border);background:var(--bg-overlay);"
                         loading="lazy"
                         onerror="this.src='data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 80 80%22><rect width=%2280%22 height=%2280%22 fill=%22%23ccc%22/><text x=%2240%22 y=%2248%22 font-size=%2232%22 text-anchor=%22middle%22 fill=%22%23fff%22>🔗</text></svg>'">
                    <!-- 名称 -->
                    <h3 style="margin:0;font-size:1rem;font-weight:700;">
                        <?= htmlspecialchars($fName, ENT_QUOTES) ?>
                    </h3>
                    <!-- 描述 -->
                    <?php if ($fDesc): ?>
                        <p style="margin:0;font-size:0.8rem;color:var(--text-muted);line-height:1.5;">
                            <?= htmlspecialchars(mb_strimwidth($fDesc, 0, 80, '…', 'UTF-8'), ENT_QUOTES) ?>
                        </p>
                    <?php endif; ?>
                    <!-- 链接提示 -->
                    <span style="margin-top:auto;font-size:0.72rem;color:var(--c-primary);">
                        访问站点 →
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- ===== 本站信息（方便他人引用） ===== -->
    <section class="glass-card animate-fade-in-up" style="padding:1.75rem 2rem;margin-top:2rem;">
        <h2 style="margin:0 0 1rem;font-size:1.15rem;font-weight:700;display:flex;align-items:center;gap:0.4rem;">
            🏠 本站信息
        </h2>
        <div style="display:grid;grid-template-columns:120px 1fr;gap:0.6rem 1rem;font-size:0.9rem;">
            <span style="color:var(--text-muted);">名称</span>
            <span style="font-weight:500;"><?= htmlspecialchars($siteName, ENT_QUOTES) ?></span>
            <span style="color:var(--text-muted);">链接</span>
            <span style="font-weight:500;word-break:break-all;"><?= htmlspecialchars($siteUrl, ENT_QUOTES) ?></span>
            <span style="color:var(--text-muted);">头像</span>
            <span style="font-weight:500;word-break:break-all;"><?= htmlspecialchars($siteAvatar, ENT_QUOTES) ?></span>
            <span style="color:var(--text-muted);">描述</span>
            <span style="font-weight:500;"><?= htmlspecialchars($siteDesc, ENT_QUOTES) ?></span>
        </div>
    </section>

    <!-- ===== 友链申请格式说明 ===== -->
    <section class="glass-card animate-fade-in-up" style="padding:1.75rem 2rem;margin-top:1.5rem;">
        <div class="markdown-body apply-format" style="line-height:1.85;font-size:0.95rem;">
            <?= $applyHtml ?>
        </div>
    </section>

</div><!-- /.page-container -->

<style>
    .friends-page { max-width: 1100px; margin: 0 auto; padding: 24px 16px; }
    /* 友链卡片网格：手机 1 列 / 平板 2 列 / 电脑 3 列 / 大屏 4 列 */
    .friends-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
        gap: 1.25rem;
    }
    .friend-card:hover { transform: translateY(-4px); }
    .apply-format h3:first-child { margin-top: 0; }
    .apply-format pre {
        background: var(--bg-overlay);
        padding: 1rem;
        border-radius: 8px;
        overflow-x: auto;
        font-size: 0.82rem;
    }
    .apply-format code { background: var(--bg-overlay); padding: 0.1em 0.4em; border-radius: 4px; font-size: 0.85em; }
    .apply-format pre code { background: transparent; padding: 0; }
    @media (max-width: 640px) {
        .friends-page section[style*="display:grid"] { grid-template-columns: 90px 1fr !important; }
    }
</style>

<?php
/* 引入公共尾部 */
require_once __DIR__ . '/../includes/footer.php';
