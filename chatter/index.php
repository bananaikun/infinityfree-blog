<?php
/**
 * 杂谈列表页 chatter/index.php
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 功能：
 *   - 从 chatters 表查询所有杂谈，按日期降序
 *   - 瀑布流布局（CSS columns 多列）
 *   - 每张卡片：标题、日期、心情标签、封面图、内容摘要（截取前 100 字）
 *   - 点击跳转 /chatter/view.php?slug=xxx
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/markdown.php';

/* ---------- 页面元信息 ---------- */
$page_title = '杂谈';
$page_class = 'chatter-list';

/* ---------- 读取站点配置 ---------- */
$SITE_CONFIG = get_all_config();

/* ---------- 查询所有杂谈（按日期降序） ---------- */
$chatters = [];
try {
    $stmt = db()->query(
        'SELECT slug, title, content, mood, cover, date
         FROM chatters
         ORDER BY date DESC, id DESC'
    );
    $chatters = $stmt->fetchAll();
} catch (PDOException $e) {
    $chatters = [];
}

/* 引入公共头部 */
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container chatter-page">

    <h1 class="page-title animate-fade-in-up" style="font-size:1.8rem;font-weight:900;margin-bottom:1.5rem;">
        📝 杂谈
    </h1>

    <?php if (empty($chatters)): ?>
        <!-- 空数据友好提示 -->
        <div class="glass-card animate-fade-in-up" style="padding:3rem;text-align:center;color:var(--text-muted);">
            <div style="font-size:3rem;margin-bottom:0.75rem;">🍃</div>
            <p style="font-size:1.1rem;margin:0 0 0.5rem;">还没有杂谈呢</p>
            <p style="font-size:0.85rem;margin:0;">生活点滴记录，敬请期待~</p>
        </div>
    <?php else: ?>
        <!-- ===== 瀑布流卡片墙（CSS columns 实现真正的瀑布流） ===== -->
        <div class="chatter-masonry">
            <?php foreach ($chatters as $c):
                $cSlug    = isset($c['slug']) ? $c['slug'] : '';
                $cTitle   = isset($c['title']) ? $c['title'] : '无题';
                $cContent = isset($c['content']) ? $c['content'] : '';
                $cMood    = isset($c['mood']) ? $c['mood'] : '';
                $cCover   = isset($c['cover']) ? $c['cover'] : '';
                $cDate    = isset($c['date']) ? format_date($c['date']) : '';
                // 摘要：去掉 markdown 标记后截取前 100 字
                $cExcerpt = mb_strimwidth(strip_tags($cContent), 0, 100, '…', 'UTF-8');
            ?>
                <a href="/chatter/view.php?slug=<?= urlencode($cSlug) ?>"
                   class="chatter-card glass-card animate-fade-in-up"
                   style="text-decoration:none;color:inherit;display:block;break-inside:avoid;margin-bottom:1.25rem;overflow:hidden;">

                    <!-- 封面图 -->
                    <?php if ($cCover): ?>
                        <img src="<?= htmlspecialchars($cCover, ENT_QUOTES) ?>"
                             alt=""
                             style="width:100%;display:block;object-fit:cover;"
                             loading="lazy">
                    <?php endif; ?>

                    <!-- 卡片内容 -->
                    <div style="padding:1rem 1.1rem 1.15rem;">
                        <!-- 标题 -->
                        <h3 style="margin:0 0 0.5rem;font-size:1.05rem;font-weight:700;line-height:1.4;">
                            <?= htmlspecialchars($cTitle, ENT_QUOTES) ?>
                        </h3>

                        <!-- 日期 + 心情 -->
                        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem;margin-bottom:0.6rem;font-size:0.78rem;color:var(--text-subtle);">
                            <span>📅 <?= htmlspecialchars($cDate, ENT_QUOTES) ?></span>
                            <?php if ($cMood): ?>
                                <span style="padding:0.1em 0.55em;border-radius:999px;background:var(--bg-overlay);border:1px solid var(--card-border);">
                                    <?= htmlspecialchars($cMood, ENT_QUOTES) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <!-- 摘要 -->
                        <p style="margin:0;font-size:0.875rem;line-height:1.6;color:var(--text-muted);">
                            <?= htmlspecialchars($cExcerpt, ENT_QUOTES) ?>
                        </p>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div><!-- /.page-container -->

<!-- 瀑布流响应式样式 -->
<style>
    .chatter-page { max-width: 1200px; margin: 0 auto; padding: 24px 16px; }
    /* 手机 1 列 / 平板 2 列 / 电脑 3 列 / 大屏 4 列 */
    .chatter-masonry {
        column-count: 1;
        column-gap: 1.25rem;
    }
    @media (min-width: 640px)  { .chatter-masonry { column-count: 2; } }
    @media (min-width: 960px)  { .chatter-masonry { column-count: 3; } }
    @media (min-width: 1280px) { .chatter-masonry { column-count: 4; } }
    .chatter-card {
        transition: transform .25s, box-shadow .25s;
    }
    .chatter-card:hover {
        transform: translateY(-4px);
    }
</style>

<?php
/* 引入公共尾部 */
require_once __DIR__ . '/../includes/footer.php';
