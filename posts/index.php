<?php
/**
 * 文章列表 / 时间线 posts/index.php
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 功能：
 *   - 从 posts 表读取所有已发布文章，按日期降序
 *   - 按年份分组显示
 *   - 每篇显示：标题、日期、描述、标签
 *   - 支持标签筛选（?tag=xxx）
 *   - 响应式布局（手机单列，电脑多列）
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/markdown.php';

/* ---------- 页面元信息 ---------- */
$page_title = '文章';
$page_class = 'posts-list';

/* ---------- 读取站点配置 ---------- */
$SITE_CONFIG = get_all_config();

/* ---------- 获取标签筛选参数 ---------- */
$tagFilter = isset($_GET['tag']) ? trim((string) $_GET['tag']) : '';
$tagFilter = htmlspecialchars($tagFilter, ENT_QUOTES); // 用于显示
$tagFilterRaw = isset($_GET['tag']) ? trim((string) $_GET['tag']) : ''; // 用于匹配

/* ---------- 从 posts 表读取所有已发布文章（按日期降序） ---------- */
$posts = [];
try {
    $stmt = db()->prepare(
        'SELECT slug, title, description, tags, cover, date
         FROM posts
         WHERE status = :status
         ORDER BY date DESC, id DESC'
    );
    $stmt->bindValue(':status', 'published', PDO::PARAM_STR);
    $stmt->execute();
    $posts = $stmt->fetchAll();
} catch (PDOException $e) {
    $posts = [];
}

/* ---------- 解析每篇文章的 tags，并按标签筛选 ---------- */
$allTags = []; // 统计所有标签及计数
foreach ($posts as &$p) {
    $tags = [];
    if (!empty($p['tags'])) {
        $decoded = json_decode($p['tags'], true);
        if (is_array($decoded)) {
            $tags = $decoded;
        }
    }
    $p['tags_array'] = $tags;
    foreach ($tags as $t) {
        if (!isset($allTags[$t])) {
            $allTags[$t] = 0;
        }
        $allTags[$t]++;
    }
}
unset($p);

// 标签筛选（在 PHP 中过滤，兼容低版本 MySQL）
if ($tagFilterRaw !== '') {
    $filtered = [];
    foreach ($posts as $p) {
        if (in_array($tagFilterRaw, $p['tags_array'], true)) {
            $filtered[] = $p;
        }
    }
    $posts = $filtered;
}

// 按热度排序标签
arsort($allTags);

/* ---------- 按年份分组 ---------- */
$grouped = []; // [年份 => [文章...]]
foreach ($posts as $p) {
    $year = !empty($p['date']) ? date('Y', strtotime($p['date'])) : '未知';
    if (!isset($grouped[$year])) {
        $grouped[$year] = [];
    }
    $grouped[$year][] = $p;
}
// 年份降序
krsort($grouped);

/* 引入公共头部 */
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">

    <h1 class="page-title animate-fade-in-up">
        <?= $tagFilterRaw !== '' ? '标签：' . htmlspecialchars($tagFilterRaw, ENT_QUOTES) : '文章时间线' ?>
    </h1>

    <!-- ===== 标签云 ===== -->
    <?php if (!empty($allTags)): ?>
        <div class="tag-cloud glass-card animate-fade-in-up" style="padding:1rem 1.25rem;margin-bottom:1.5rem;display:flex;flex-wrap:wrap;gap:0.5rem;align-items:center;">
            <a href="/posts/" class="tag-chip<?= $tagFilterRaw === '' ? ' active' : '' ?>"
               style="padding:0.3em 0.9em;border-radius:999px;font-size:0.8rem;text-decoration:none;background:var(--bg-overlay);color:var(--text-muted);border:1px solid var(--card-border);">
                全部
            </a>
            <?php foreach ($allTags as $tagName => $tagCount): ?>
                <a href="/posts/?tag=<?= urlencode($tagName) ?>"
                   class="tag-chip<?= $tagFilterRaw === $tagName ? ' active' : '' ?>"
                   style="padding:0.3em 0.9em;border-radius:999px;font-size:0.8rem;text-decoration:none;background:var(--bg-overlay);color:var(--text-muted);border:1px solid var(--card-border);">
                    <?= htmlspecialchars($tagName, ENT_QUOTES) ?>
                    <span style="color:var(--text-subtle);font-size:0.7rem;"><?= (int) $tagCount ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- ===== 时间线分组 ===== -->
    <?php if (empty($grouped)): ?>
        <div class="glass-card animate-fade-in-up" style="padding:3rem;text-align:center;color:var(--text-muted);">
            <p style="font-size:1.1rem;">暂无文章</p>
            <p style="font-size:0.85rem;margin-top:0.5rem;">
                <?= $tagFilterRaw !== '' ? '该标签下还没有文章~ <a href="/posts/" style="color:var(--c-primary);">查看全部</a>' : '快去写第一篇吧~' ?>
            </p>
        </div>
    <?php else: ?>
        <?php foreach ($grouped as $year => $yearPosts): ?>
            <section class="timeline-year animate-fade-in-up" style="margin-bottom:2rem;">
                <h2 class="timeline-year-title" style="font-size:1.5rem;font-weight:900;margin-bottom:1rem;display:flex;align-items:center;gap:0.75rem;">
                    <span style="color:var(--c-primary);"><?= htmlspecialchars($year, ENT_QUOTES) ?></span>
                    <span style="flex:1;height:1px;background:var(--card-border);"></span>
                    <span style="font-size:0.8rem;color:var(--text-subtle);font-weight:400;"><?= count($yearPosts) ?> 篇</span>
                </h2>

                <div class="post-list" style="grid-template-columns:repeat(auto-fill,minmax(300px,1fr));">
                    <?php foreach ($yearPosts as $p):
                        $pSlug = isset($p['slug']) ? $p['slug'] : '';
                        $pTitle = isset($p['title']) ? $p['title'] : '';
                        $pDesc = isset($p['description']) ? $p['description'] : '';
                        $pDate = isset($p['date']) ? format_date($p['date']) : '';
                        $pCover = isset($p['cover']) ? $p['cover'] : '';
                        $pTags = isset($p['tags_array']) ? $p['tags_array'] : [];
                    ?>
                        <article class="post-card glass-card" style="text-decoration:none;color:inherit;">
                            <a href="/posts/post.php?slug=<?= urlencode($pSlug) ?>" style="text-decoration:none;color:inherit;display:flex;flex-direction:column;height:100%;">
                                <?php if ($pCover): ?>
                                    <img src="<?= htmlspecialchars($pCover, ENT_QUOTES) ?>"
                                         alt=""
                                         style="width:100%;height:160px;object-fit:cover;border-radius:var(--r-sm);margin-bottom:0.75rem;"
                                         loading="lazy">
                                <?php endif; ?>
                                <div class="post-card-title"><?= htmlspecialchars($pTitle, ENT_QUOTES) ?></div>
                                <div class="post-card-excerpt"><?= htmlspecialchars(mb_strimwidth($pDesc, 0, 140, '…', 'UTF-8'), ENT_QUOTES) ?></div>
                                <div class="post-card-meta">
                                    <span>📅 <?= htmlspecialchars($pDate, ENT_QUOTES) ?></span>
                                </div>
                                <?php if (!empty($pTags)): ?>
                                    <div class="post-card-tags" style="display:flex;flex-wrap:wrap;gap:0.4rem;margin-top:0.75rem;">
                                        <?php foreach ($pTags as $t): ?>
                                            <a href="/posts/?tag=<?= urlencode($t) ?>"
                                               class="tag-chip"
                                               style="padding:0.2em 0.6em;border-radius:999px;font-size:0.7rem;text-decoration:none;background:var(--bg-overlay);color:var(--text-muted);border:1px solid var(--card-border);"
                                               onclick="event.stopPropagation();">
                                                <?= htmlspecialchars($t, ENT_QUOTES) ?>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </a>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>

</div><!-- /.page-container -->

<?php
/* 引入公共尾部 */
require_once __DIR__ . '/../includes/footer.php';
