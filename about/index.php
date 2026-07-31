<?php
/**
 * 关于页 about/index.php
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 功能：
 *   - 从 config 表读取 about_content（Markdown），无则用默认内容
 *   - 用 Parsedown 解析
 *   - 显示个人信息：头像、昵称、简介
 *   - 活动时间线（posts + chatters 按日期混合查询最新 10 条）
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/markdown.php';

/* ---------- 页面元信息 ---------- */
$page_title = '关于';
$page_class = 'about-page';

/* ---------- 读取站点配置 ---------- */
$SITE_CONFIG = get_all_config();

/* ---------- 个人信息 ---------- */
$avatarUrl  = isset($SITE_CONFIG['avatarUrl']) ? $SITE_CONFIG['avatarUrl'] : '/api/img.php?name=eb7ed2faaadc181e.jpg';
$authorName = isset($SITE_CONFIG['authorName']) ? $SITE_CONFIG['authorName'] : 'HaYenai';
$siteBio    = isset($SITE_CONFIG['bio']) ? $SITE_CONFIG['bio']
             : (isset($SITE_CONFIG['description']) ? $SITE_CONFIG['description']
             : '欢迎来到我的小站~');

/* ---------- 读取关于页 Markdown 内容（config 表 about_content） ---------- */
$aboutMarkdown = get_config('about_content', '');
if (!is_string($aboutMarkdown) || $aboutMarkdown === '') {
    // 默认内容
    $aboutMarkdown = <<<MD
## 你好呀~

欢迎来到 **{author}** 的宝藏之地！这里记录着我的文章、杂谈、说说与生活点滴。

- 📝 偶尔写写技术文章与生活随笔
- 🎵 喜欢听歌，右侧播放器里有我的歌单
- 📷 会在照片墙分享拍到的风景
- 💬 可以在文章底部留言和我交流

> 这个小站由 PHP + MySQL 驱动，从 Next.js 迁移而来。
MD;
    // 替换占位符为昵称
    $aboutMarkdown = str_replace('{author}', $authorName, $aboutMarkdown);
}

/* ---------- 用 Parsedown 解析关于内容 ---------- */
$aboutHtml = Parsedown::instance()->text($aboutMarkdown);

/* ---------- 活动时间线：posts + chatters 混合最新 10 条 ---------- */
$activities = [];

// 查询最新文章（取足够数量以便混合后仍有 10 条）
try {
    $stmt = db()->prepare(
        'SELECT slug, title, date
         FROM posts
         WHERE status = ?
         ORDER BY date DESC, id DESC
         LIMIT 20'
    );
    $stmt->execute(['published']);
    foreach ($stmt->fetchAll() as $p) {
        $activities[] = [
            'type'  => 'post',
            'slug'  => isset($p['slug']) ? $p['slug'] : '',
            'title' => isset($p['title']) ? $p['title'] : '',
            'date'  => isset($p['date']) ? $p['date'] : '',
        ];
    }
} catch (PDOException $e) {
    // 忽略
}

// 查询最新杂谈
try {
    $stmt = db()->prepare(
        'SELECT slug, title, date
         FROM chatters
         ORDER BY date DESC, id DESC
         LIMIT 20'
    );
    $stmt->execute([]);
    foreach ($stmt->fetchAll() as $c) {
        $activities[] = [
            'type'  => 'chatter',
            'slug'  => isset($c['slug']) ? $c['slug'] : '',
            'title' => isset($c['title']) ? $c['title'] : '无题',
            'date'  => isset($c['date']) ? $c['date'] : '',
        ];
    }
} catch (PDOException $e) {
    // 忽略
}

// 按日期降序排序
usort($activities, function ($a, $b) {
    $ta = $a['date'] ? strtotime($a['date']) : 0;
    $tb = $b['date'] ? strtotime($b['date']) : 0;
    return $tb <=> $ta;
});

// 取前 10 条
$activities = array_slice($activities, 0, 10);

/* 引入公共头部 */
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container about-page">

    <!-- ===== 个人信息卡 ===== -->
    <section class="glass-card animate-fade-in-up" style="padding:2rem 2.25rem;margin-bottom:2rem;">
        <div style="display:flex;flex-direction:column;align-items:center;text-align:center;gap:0.75rem;">
            <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES) ?>"
                 alt="<?= htmlspecialchars($authorName, ENT_QUOTES) ?>"
                 style="width:120px;height:120px;border-radius:50%;object-fit:cover;border:3px solid var(--card-border);"
                 onerror="this.src='/api/img.php?name=eb7ed2faaadc181e.jpg'">
            <h1 style="margin:0;font-size:1.6rem;font-weight:900;"><?= htmlspecialchars($authorName, ENT_QUOTES) ?></h1>
            <p style="margin:0;color:var(--text-muted);font-size:0.95rem;max-width:560px;line-height:1.6;">
                <?= htmlspecialchars($siteBio, ENT_QUOTES) ?>
            </p>
        </div>
    </section>

    <!-- ===== 关于内容（Markdown 解析） ===== -->
    <section class="glass-card animate-fade-in-up" style="padding:2rem 2.25rem;margin-bottom:2rem;">
        <div class="markdown-body about-content" style="line-height:1.85;font-size:1rem;">
            <?= $aboutHtml ?>
        </div>
    </section>

    <!-- ===== 活动时间线 ===== -->
    <section class="glass-card animate-fade-in-up" style="padding:2rem 2.25rem;">
        <h2 style="margin:0 0 1.25rem;font-size:1.25rem;font-weight:700;display:flex;align-items:center;gap:0.4rem;">
            🕒 最近活动
        </h2>

        <?php if (empty($activities)): ?>
            <p style="color:var(--text-muted);text-align:center;padding:1.5rem 0;margin:0;">暂无活动记录~</p>
        <?php else: ?>
            <div class="activity-timeline" style="display:flex;flex-direction:column;gap:0.85rem;">
                <?php foreach ($activities as $a):
                    $aType  = $a['type'];
                    $aSlug  = $a['slug'];
                    $aTitle = $a['title'];
                    $aDate  = format_date($a['date']);
                    $aHref  = $aType === 'post'
                        ? '/posts/post.php?slug=' . urlencode($aSlug)
                        : '/chatter/view.php?slug=' . urlencode($aSlug);
                    $aLabel = $aType === 'post' ? '文章' : '杂谈';
                    $aIcon  = $aType === 'post' ? '📝' : '💭';
                ?>
                    <a href="<?= htmlspecialchars($aHref, ENT_QUOTES) ?>"
                       style="display:flex;align-items:center;gap:0.85rem;padding:0.75rem 1rem;border-radius:10px;background:var(--bg-overlay);border:1px solid var(--card-border);text-decoration:none;color:inherit;transition:transform .2s;">
                        <span style="font-size:1.1rem;flex-shrink:0;"><?= $aIcon ?></span>
                        <span style="flex:1;min-width:0;font-size:0.9rem;font-weight:500;line-height:1.4;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                            <?= htmlspecialchars($aTitle, ENT_QUOTES) ?>
                        </span>
                        <span style="padding:0.15em 0.6em;border-radius:999px;font-size:0.7rem;background:var(--bg-overlay);color:var(--text-muted);border:1px solid var(--card-border);flex-shrink:0;">
                            <?= htmlspecialchars($aLabel, ENT_QUOTES) ?>
                        </span>
                        <span style="font-size:0.75rem;color:var(--text-subtle);flex-shrink:0;">
                            <?= htmlspecialchars($aDate, ENT_QUOTES) ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

</div><!-- /.page-container -->

<style>
    .about-page { max-width: 860px; margin: 0 auto; padding: 24px 16px; }
    .about-content h2 { margin-top: 1.5rem; }
    .about-content h2:first-child { margin-top: 0; }
    .activity-timeline a:hover { transform: translateX(4px); }
</style>

<?php
/* 引入公共尾部 */
require_once __DIR__ . '/../includes/footer.php';
