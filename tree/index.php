<?php
/**
 * 炼金工坊 tree/index.php
 *
 * - 聚合文章与杂谈，创意工坊风格布局
 * - 左侧：最新文章列表
 * - 右侧：最新杂谈列表
 * - 顶部：随机推荐一篇内容
 * - 底部：时间轴统计图（按月统计文章 + 杂谈数量）
 */

require_once __DIR__ . '/../includes/helpers.php';

/* 预读站点配置到全局，供 header.php 直接使用 */
$SITE_CONFIG = get_all_config();

$pdo = db();

/* 最新文章 8 篇 */
$latestPosts = $pdo->query("SELECT slug, title, description, cover, date FROM posts WHERE status = 'published' ORDER BY date DESC, id DESC LIMIT 8")->fetchAll();

/* 最新杂谈 8 条 */
$latestChatters = $pdo->query('SELECT slug, title, content, mood, cover, date FROM chatters ORDER BY date DESC, id DESC LIMIT 8')->fetchAll();

/* 随机推荐：合并文章 + 杂谈到候选池，PHP 随机取一条（避免 ORDER BY RAND() 全表扫描） */
$featuredPool = [];
foreach ($latestPosts as $p) {
    $featuredPool[] = [
        'type' => 'post',
        'title' => $p['title'] !== '' ? $p['title'] : $p['slug'],
        'desc'  => (string) ($p['description'] ?? ''),
        'href'  => '/posts.php?slug=' . urlencode($p['slug']),
        'cover' => (string) ($p['cover'] ?? ''),
        'date'  => $p['date'],
    ];
}
foreach ($latestChatters as $c) {
    $plainText = strip_tags((string) ($c['content'] ?? ''));
    $featuredPool[] = [
        'type' => 'chatter',
        'title' => ($c['title'] !== '' && $c['title'] !== null) ? $c['title'] : $c['slug'],
        'desc'  => mb_substr($plainText, 0, 100),
        'href'  => '/chatter.php?slug=' . urlencode($c['slug']),
        'cover' => (string) ($c['cover'] ?? ''),
        'date'  => $c['date'],
    ];
}
$featured = !empty($featuredPool) ? $featuredPool[array_rand($featuredPool)] : null;

/* 时间轴统计：近 12 个月，文章 + 杂谈数量 */
$stats = $pdo->query("
    SELECT ym,
           SUM(cnt)         AS total,
           SUM(post_cnt)    AS post_cnt,
           SUM(chatter_cnt) AS chatter_cnt
    FROM (
        SELECT DATE_FORMAT(`date`, '%Y-%m') AS ym, 1 AS cnt, 1 AS post_cnt, 0 AS chatter_cnt
        FROM posts WHERE status = 'published' AND `date` IS NOT NULL
        UNION ALL
        SELECT DATE_FORMAT(`date`, '%Y-%m') AS ym, 1 AS cnt, 0 AS post_cnt, 1 AS chatter_cnt
        FROM chatters WHERE `date` IS NOT NULL
    ) t
    GROUP BY ym
    ORDER BY ym DESC
    LIMIT 12
")->fetchAll();
$stats = array_reverse($stats); // 让最早的月份在左侧
$maxTotal = 1;
foreach ($stats as $s) {
    $maxTotal = max($maxTotal, (int) $s['total']);
}

$page_title = '炼金工坊';
$page_class = 'page-tree';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-container" style="max-width:1100px;margin:0 auto;padding:2rem 1rem;">
    <h1 class="section-title">⚗️ 炼金工坊</h1>
    <p style="color:var(--text-muted);margin:-.5rem 0 1.5rem;font-size:.9rem;">
        把文章和杂谈丢进坩埚里炼一炼，看看能蹦出什么灵感 nya~
    </p>

    <?php if ($featured !== null): ?>
        <!-- 顶部：随机推荐 -->
        <div class="glass-card tree-featured" style="padding:0;margin-bottom:2rem;overflow:hidden;display:flex;flex-wrap:wrap;">
            <?php if ($featured['cover'] !== ''): ?>
                <div class="featured-cover" style="flex:0 0 240px;background:url('<?= htmlspecialchars($featured['cover'], ENT_QUOTES) ?>') center/cover;min-height:180px;"></div>
            <?php endif; ?>
            <div class="featured-body" style="flex:1;min-width:260px;padding:1.5rem;">
                <div style="display:flex;align-items:center;gap:.6rem;margin-bottom:.5rem;">
                    <span class="featured-badge" style="padding:.2em .8em;border-radius:999px;font-size:.72rem;font-weight:700;
                        <?= $featured['type'] === 'post'
                            ? 'background:rgba(99,102,241,.15);color:var(--c-primary);'
                            : 'background:rgba(236,72,153,.15);color:var(--c-pink);' ?>">
                        🎲 随机推荐 · <?= $featured['type'] === 'post' ? '文章' : '杂谈' ?>
                    </span>
                </div>
                <h2 style="font-size:1.35rem;font-weight:900;margin:0 0 .5rem;">
                    <a href="<?= htmlspecialchars($featured['href'], ENT_QUOTES) ?>" style="color:var(--text-base);">
                        <?= htmlspecialchars($featured['title'], ENT_QUOTES) ?>
                    </a>
                </h2>
                <?php if ($featured['desc'] !== ''): ?>
                    <p style="color:var(--text-muted);line-height:1.6;margin:0 0 .75rem;font-size:.92rem;">
                        <?= htmlspecialchars($featured['desc'], ENT_QUOTES) ?><?php if (mb_strlen($featured['desc']) >= 100): ?>…<?php endif; ?>
                    </p>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($featured['href'], ENT_QUOTES) ?>" class="btn btn-primary" style="font-size:.85rem;">
                    前往阅读 →
                </a>
            </div>
        </div>
    <?php endif; ?>

    <!-- 左右两栏：最新文章 / 最新杂谈 -->
    <div class="tree-columns" style="display:flex;gap:1.5rem;flex-wrap:wrap;align-items:flex-start;">
        <!-- 左侧：最新文章 -->
        <div class="tree-col" style="flex:1;min-width:300px;flex-basis:48%;">
            <div class="glass-card" style="padding:1.25rem;">
                <h2 class="tree-col-title" style="font-size:1.1rem;font-weight:900;margin:0 0 1rem;display:flex;align-items:center;gap:.4rem;">
                    📝 最新文章
                    <span style="font-size:.75rem;color:var(--text-muted);font-weight:400;"><?= count($latestPosts) ?> 篇</span>
                </h2>
                <?php if (empty($latestPosts)): ?>
                    <p style="color:var(--text-muted);text-align:center;padding:1.5rem 0;margin:0;">暂无文章</p>
                <?php else: ?>
                    <ul class="tree-list" style="list-style:none;padding:0;margin:0;">
                        <?php foreach ($latestPosts as $p): ?>
                            <li class="tree-list-item" style="padding:.7rem 0;border-bottom:1px solid var(--card-border);">
                                <a href="/posts.php?slug=<?= urlencode($p['slug']) ?>" style="display:block;font-weight:700;color:var(--text-base);margin-bottom:.25rem;">
                                    <?= htmlspecialchars($p['title'] !== '' ? $p['title'] : $p['slug'], ENT_QUOTES) ?>
                                </a>
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;">
                                    <span style="font-size:.78rem;color:var(--text-muted);">
                                        <?= htmlspecialchars(format_date($p['date']), ENT_QUOTES) ?>
                                    </span>
                                    <?php if (!empty($p['description'])): ?>
                                        <span style="font-size:.78rem;color:var(--text-muted);flex:1;min-width:120px;text-align:right;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                            <?= htmlspecialchars(mb_substr((string) $p['description'], 0, 30), ENT_QUOTES) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <!-- 右侧：最新杂谈 -->
        <div class="tree-col" style="flex:1;min-width:300px;flex-basis:48%;">
            <div class="glass-card" style="padding:1.25rem;">
                <h2 class="tree-col-title" style="font-size:1.1rem;font-weight:900;margin:0 0 1rem;display:flex;align-items:center;gap:.4rem;">
                    💬 最新杂谈
                    <span style="font-size:.75rem;color:var(--text-muted);font-weight:400;"><?= count($latestChatters) ?> 条</span>
                </h2>
                <?php if (empty($latestChatters)): ?>
                    <p style="color:var(--text-muted);text-align:center;padding:1.5rem 0;margin:0;">暂无杂谈</p>
                <?php else: ?>
                    <ul class="tree-list" style="list-style:none;padding:0;margin:0;">
                        <?php foreach ($latestChatters as $c):
                            $preview = mb_substr(strip_tags((string) ($c['content'] ?? '')), 0, 50);
                        ?>
                            <li class="tree-list-item" style="padding:.7rem 0;border-bottom:1px solid var(--card-border);">
                                <a href="/chatter.php?slug=<?= urlencode($c['slug']) ?>" style="display:block;font-weight:700;color:var(--text-base);margin-bottom:.25rem;">
                                    <?= htmlspecialchars(($c['title'] !== '' && $c['title'] !== null) ? $c['title'] : $c['slug'], ENT_QUOTES) ?>
                                </a>
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;">
                                    <span style="font-size:.78rem;color:var(--text-muted);">
                                        <?= htmlspecialchars(format_date($c['date']), ENT_QUOTES) ?>
                                        <?php if (!empty($c['mood'])): ?>
                                            <span style="margin-left:.4rem;"><?= htmlspecialchars($c['mood'], ENT_QUOTES) ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <?php if ($preview !== ''): ?>
                                        <span style="font-size:.78rem;color:var(--text-muted);flex:1;min-width:120px;text-align:right;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                            <?= htmlspecialchars($preview, ENT_QUOTES) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- 底部：时间轴统计图 -->
    <div class="glass-card" style="padding:1.5rem;margin-top:2rem;">
        <h2 class="section-title" style="font-size:1.1rem;margin-top:0;">📈 时间轴统计</h2>
        <?php if (empty($stats)): ?>
            <p style="color:var(--text-muted);text-align:center;padding:1rem 0;margin:0;">暂无统计数据</p>
        <?php else: ?>
            <div class="stats-chart" style="display:flex;align-items:flex-end;gap:.75rem;height:180px;padding-top:1rem;overflow-x:auto;">
                <?php foreach ($stats as $s):
                    $total = (int) $s['total'];
                    $postCnt = (int) $s['post_cnt'];
                    $chatterCnt = (int) $s['chatter_cnt'];
                    $heightPct = $maxTotal > 0 ? ($total / $maxTotal) * 100 : 0;
                    $parts = explode('-', $s['ym']);
                    $mLabel = isset($parts[1]) ? (int) $parts[1] : 0;
                ?>
                    <div class="stats-bar-wrap" style="display:flex;flex-direction:column;align-items:center;min-width:48px;flex:1;">
                        <span style="font-size:.72rem;color:var(--text-muted);margin-bottom:.25rem;"><?= $total ?></span>
                        <div class="stats-bar" style="width:100%;max-width:40px;height:<?= $heightPct ?>%;min-height:4px;border-radius:6px 6px 0 0;display:flex;flex-direction:column-reverse;overflow:hidden;background:var(--bg-overlay);">
                            <?php if ($chatterCnt > 0): ?>
                                <div style="background:var(--c-pink);height:<?= $total > 0 ? ($chatterCnt / $total) * 100 : 0 ?>%;"></div>
                            <?php endif; ?>
                            <?php if ($postCnt > 0): ?>
                                <div style="background:var(--c-primary);height:<?= $total > 0 ? ($postCnt / $total) * 100 : 0 ?>%;"></div>
                            <?php endif; ?>
                        </div>
                        <span style="font-size:.72rem;color:var(--text-muted);margin-top:.4rem;white-space:nowrap;"><?= $mLabel ?>月</span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div style="display:flex;gap:1.25rem;justify-content:center;margin-top:1rem;font-size:.78rem;color:var(--text-muted);">
                <span style="display:inline-flex;align-items:center;gap:.3rem;">
                    <span style="width:.7rem;height:.7rem;background:var(--c-primary);border-radius:2px;"></span>文章
                </span>
                <span style="display:inline-flex;align-items:center;gap:.3rem;">
                    <span style="width:.7rem;height:.7rem;background:var(--c-pink);border-radius:2px;"></span>杂谈
                </span>
            </div>
        <?php endif; ?>
    </div>
</section>

<style>
    /* 手机端：两栏堆叠 */
    @media (max-width: 768px) {
        .tree-columns { flex-direction: column; }
        .tree-col { flex-basis: 100% !important; }
        .featured-cover { flex: 0 0 100% !important; min-height: 140px !important; }
    }
</style>

<?php require __DIR__ . '/../includes/footer.php';
