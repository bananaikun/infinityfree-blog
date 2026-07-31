<?php
/**
 * 时间线归档页 timeline/index.php
 *
 * - 合并 posts 与 chatters，按日期降序排列
 * - 按年份 + 月份分组展示
 * - 每条显示：类型标签（文章/杂谈）、标题、日期
 * - 侧边栏：标签云（统计每个标签出现次数）
 * - 点击标签筛选 ?tag=xxx
 */

require_once __DIR__ . '/../includes/helpers.php';

/* 预读站点配置到全局，供 header.php 直接使用 */
$SITE_CONFIG = get_all_config();

$pdo = db();

/* 读取已发布文章（按日期倒序） */
$posts = $pdo->query("SELECT slug, title, tags, date FROM posts WHERE status = 'published' ORDER BY date DESC, id DESC")->fetchAll();

/* 读取全部杂谈（按日期倒序） */
$chatters = $pdo->query('SELECT slug, title, tags, date FROM chatters ORDER BY date DESC, id DESC')->fetchAll();

/**
 * 把 tags 字段（JSON 字符串）解析为数组
 */
function parse_tags($raw) {
    if ($raw === null || $raw === '') return [];
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

/* 合并为统一结构 */
$items = [];
foreach ($posts as $p) {
    $items[] = [
        'type'  => 'post',
        'slug'  => $p['slug'],
        'title' => $p['title'] !== '' ? $p['title'] : $p['slug'],
        'tags'  => parse_tags($p['tags'] ?? ''),
        'date'  => $p['date'],
        'href'  => '/posts.php?slug=' . urlencode($p['slug']),
    ];
}
foreach ($chatters as $c) {
    $items[] = [
        'type'  => 'chatter',
        'slug'  => $c['slug'],
        'title' => ($c['title'] !== '' && $c['title'] !== null) ? $c['title'] : $c['slug'],
        'tags'  => parse_tags($c['tags'] ?? ''),
        'date'  => $c['date'],
        'href'  => '/chatter.php?slug=' . urlencode($c['slug']),
    ];
}

/* 按日期降序排序（空日期排到最后） */
usort($items, function ($a, $b) {
    $ta = strtotime($a['date'] ?: '1970-01-01');
    $tb = strtotime($b['date'] ?: '1970-01-01');
    return $tb - $ta;
});

/* 统计标签出现次数（用于标签云） */
$tagCounts = [];
foreach ($items as $it) {
    foreach ($it['tags'] as $t) {
        if ($t === '') continue;
        if (!isset($tagCounts[$t])) $tagCounts[$t] = 0;
        $tagCounts[$t]++;
    }
}
arsort($tagCounts);

/* 标签筛选 */
$activeTag = isset($_GET['tag']) ? trim((string) $_GET['tag']) : '';
if ($activeTag !== '') {
    $items = array_values(array_filter($items, function ($it) use ($activeTag) {
        return in_array($activeTag, $it['tags'], true);
    }));
}

/* 按年月分组（YYYY-MM） */
$groups = [];
foreach ($items as $it) {
    $ts = strtotime($it['date'] ?: 'now');
    $ym = date('Y-m', $ts);
    if (!isset($groups[$ym])) $groups[$ym] = [];
    $groups[$ym][] = $it;
}
$groupKeys = array_keys($groups); // 已按日期降序，分组顺序保持降序

/* 标签字号映射（根据出现次数） */
$maxCount = !empty($tagCounts) ? max($tagCounts) : 1;

$page_title = '时间线';
$page_class = 'page-timeline';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-container" style="max-width:1100px;margin:0 auto;padding:2rem 1rem;">
    <h1 class="section-title">🕰️ 时间线归档</h1>

    <div class="timeline-layout" style="display:flex;gap:2rem;align-items:flex-start;flex-wrap:wrap;">
        <!-- 主内容：按年月分组的时间线 -->
        <div class="timeline-main" style="flex:1;min-width:0;min-width:320px;flex-basis:65%;">
            <?php if ($activeTag !== ''): ?>
                <div class="glass-card" style="padding:.75rem 1rem;margin-bottom:1rem;display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
                    <span style="color:var(--text-muted);font-size:.9rem;">
                        当前筛选标签：<strong style="color:var(--c-primary);"><?= htmlspecialchars($activeTag, ENT_QUOTES) ?></strong>
                        （共 <?= count($items) ?> 条）
                    </span>
                    <a href="/timeline/index.php" class="btn btn-ghost" style="font-size:.8rem;">✕ 清除筛选</a>
                </div>
            <?php endif; ?>

            <?php if (empty($groups)): ?>
                <div class="glass-card" style="padding:3rem 1.5rem;text-align:center;">
                    <div style="font-size:3rem;margin-bottom:.5rem;">📭</div>
                    <p style="color:var(--text-muted);margin:0;"><?= $activeTag !== '' ? '该标签下暂无内容' : '暂无内容' ?></p>
                </div>
            <?php else: ?>
                <?php foreach ($groupKeys as $ym):
                    $parts = explode('-', $ym);
                    $year  = $parts[0];
                    $month = isset($parts[1]) ? (int) $parts[1] : 0;
                ?>
                    <div class="timeline-group" style="margin-bottom:2rem;">
                        <h2 class="timeline-group-title" style="font-size:1.25rem;font-weight:900;margin-bottom:1rem;display:flex;align-items:center;gap:.5rem;">
                            <span style="background:linear-gradient(135deg,var(--c-primary),var(--c-purple));-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;">
                                <?= htmlspecialchars($year, ENT_QUOTES) ?> 年
                            </span>
                            <span style="color:var(--text-muted);font-size:1rem;"><?= $month ?> 月</span>
                            <span style="color:var(--text-muted);font-size:.8rem;font-weight:400;">（<?= count($groups[$ym]) ?> 条）</span>
                        </h2>

                        <div class="timeline-list" style="position:relative;padding-left:1.5rem;border-left:2px solid var(--card-border);">
                            <?php foreach ($groups[$ym] as $it):
                                $isPost = ($it['type'] === 'post');
                            ?>
                                <div class="timeline-item glass-card" style="padding:.9rem 1.1rem;margin-bottom:.6rem;position:relative;">
                                    <!-- 时间线节点圆点 -->
                                    <span style="position:absolute;left:-2.05rem;top:1.1rem;width:.7rem;height:.7rem;border-radius:50%;background:<?= $isPost ? 'var(--c-primary)' : 'var(--c-pink)' ?>;border:2px solid var(--card-bg);"></span>
                                    <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;">
                                        <span class="type-tag" style="padding:.15em .6em;border-radius:999px;font-size:.7rem;font-weight:700;white-space:nowrap;
                                            <?= $isPost
                                                ? 'background:rgba(99,102,241,.15);color:var(--c-primary);'
                                                : 'background:rgba(236,72,153,.15);color:var(--c-pink);' ?>">
                                            <?= $isPost ? '文章' : '杂谈' ?>
                                        </span>
                                        <a href="<?= htmlspecialchars($it['href'], ENT_QUOTES) ?>" style="flex:1;min-width:180px;font-weight:700;color:var(--text-base);">
                                            <?= htmlspecialchars($it['title'], ENT_QUOTES) ?>
                                        </a>
                                        <span style="font-size:.8rem;color:var(--text-muted);white-space:nowrap;">
                                            <?= htmlspecialchars(format_date($it['date']), ENT_QUOTES) ?>
                                        </span>
                                    </div>
                                    <?php if (!empty($it['tags'])): ?>
                                        <div class="item-tags" style="margin-top:.5rem;display:flex;flex-wrap:wrap;gap:.4rem;">
                                            <?php foreach ($it['tags'] as $t): ?>
                                                <a href="?tag=<?= urlencode($t) ?>" style="font-size:.72rem;padding:.1em .55em;border-radius:999px;background:var(--bg-overlay);color:var(--text-muted);<?= $t === $activeTag ? 'color:var(--c-primary);border:1px solid var(--c-primary);' : '' ?>">
                                                    #<?= htmlspecialchars($t, ENT_QUOTES) ?>
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- 侧边栏：标签云 -->
        <aside class="timeline-sidebar" style="flex-basis:30%;min-width:240px;position:sticky;top:5rem;">
            <div class="glass-card" style="padding:1.25rem;">
                <h3 class="sidebar-title" style="font-size:1rem;font-weight:900;margin:0 0 1rem;display:flex;align-items:center;gap:.4rem;">
                    🏷️ 标签云
                </h3>
                <?php if (empty($tagCounts)): ?>
                    <p style="color:var(--text-muted);font-size:.85rem;margin:0;">暂无标签</p>
                <?php else: ?>
                    <div class="tag-cloud" style="display:flex;flex-wrap:wrap;gap:.5rem;">
                        <?php foreach ($tagCounts as $tag => $cnt):
                            // 根据出现次数计算字号（0.8rem ~ 1.4rem）
                            $ratio = $maxCount > 0 ? $cnt / $maxCount : 0;
                            $fontSize = round(0.8 + $ratio * 0.6, 2);
                            $isActive = ($tag === $activeTag);
                        ?>
                            <a href="?tag=<?= urlencode($tag) ?>"
                               style="font-size:<?= $fontSize ?>rem;padding:.2em .7em;border-radius:999px;
                                      <?= $isActive
                                          ? 'background:var(--c-primary);color:#fff;'
                                          : 'background:var(--bg-overlay);color:var(--text-muted);' ?>">
                                <?= htmlspecialchars($tag, ENT_QUOTES) ?>
                                <sup style="font-size:.7em;opacity:.8;"><?= (int) $cnt ?></sup>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 统计概览 -->
            <div class="glass-card" style="padding:1.25rem;margin-top:1rem;">
                <h3 style="font-size:1rem;font-weight:900;margin:0 0 .75rem;">📊 概览</h3>
                <div style="font-size:.85rem;line-height:1.9;color:var(--text-muted);">
                    <div>📝 文章：<strong style="color:var(--c-primary);"><?= count($posts) ?></strong> 篇</div>
                    <div>💬 杂谈：<strong style="color:var(--c-pink);"><?= count($chatters) ?></strong> 条</div>
                    <div>🏷️ 标签：<strong style="color:var(--c-purple);"><?= count($tagCounts) ?></strong> 个</div>
                </div>
            </div>
        </aside>
    </div>
</section>

<style>
    /* 手机端：侧边栏堆叠到下方 */
    @media (max-width: 768px) {
        .timeline-layout { flex-direction: column; }
        .timeline-main, .timeline-sidebar { flex-basis: 100% !important; width: 100%; }
        .timeline-sidebar { position: static !important; }
    }
</style>

<?php require __DIR__ . '/../includes/footer.php';
