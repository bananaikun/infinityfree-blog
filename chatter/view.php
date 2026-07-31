<?php
/**
 * 杂谈详情页 chatter/view.php
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 功能：
 *   - 从 ?slug=xxx 获取 slug
 *   - 从 chatters 表查询
 *   - 用 Parsedown 解析 content
 *   - 显示：标题、日期、心情、封面图、正文
 *   - 侧边栏：最近杂谈列表（最新 5 篇）
 *   - 底部：Gitalk 评论
 *   - 杂谈不存在时显示 404 提示
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/markdown.php';

/* ---------- 页面元信息 ---------- */
$page_title = '杂谈';
$page_class = 'chatter-detail';

/* ---------- 读取站点配置 ---------- */
$SITE_CONFIG = get_all_config();

/* ---------- 获取 slug 参数 ---------- */
$slug = isset($_GET['slug']) ? sanitize_slug((string) $_GET['slug']) : '';

/* ---------- 查询杂谈 ---------- */
$chatter = null;
if ($slug !== '') {
    try {
        $stmt = db()->prepare(
            'SELECT * FROM chatters WHERE slug = ? LIMIT 1'
        );
        $stmt->execute([$slug]);
        $chatter = $stmt->fetch();
    } catch (PDOException $e) {
        $chatter = null;
    }
}

/* ---------- 用 Parsedown 解析 Markdown ---------- */
$contentHtml = '';
if ($chatter && !empty($chatter['content'])) {
    $contentHtml = Parsedown::instance()->text($chatter['content']);
}

/* ---------- 最近杂谈列表（最新 5 篇，排除当前） ---------- */
$recent = [];
try {
    $stmt = db()->prepare(
        'SELECT slug, title, mood, date
         FROM chatters
         WHERE slug <> ?
         ORDER BY date DESC, id DESC
         LIMIT 5'
    );
    $stmt->execute([$slug]);
    $recent = $stmt->fetchAll();
} catch (PDOException $e) {
    $recent = [];
}

/* ---------- 页面标题用杂谈标题 ---------- */
if ($chatter && !empty($chatter['title'])) {
    $page_title = $chatter['title'];
}

/* 引入公共头部 */
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container chatter-view-page">

    <?php if (!$chatter): ?>
        <!-- ===== 杂谈不存在：404 提示 ===== -->
        <div class="glass-card animate-fade-in-up" style="padding:3rem 2rem;text-align:center;">
            <div style="font-size:4rem;margin-bottom:1rem;">🍃</div>
            <h1 style="margin:0 0 0.5rem;font-size:1.6rem;">杂谈不存在</h1>
            <p style="color:var(--text-muted);margin:0 0 1.5rem;">
                奈奈找不到这条杂谈呢～可能它已经被删除，或者链接有误 QAQ
            </p>
            <a href="/chatter/" class="btn btn-primary" style="text-decoration:none;">← 返回杂谈列表</a>
        </div>
    <?php else: ?>
        <?php
            $cTitle   = isset($chatter['title']) ? $chatter['title'] : '无题';
            $cDate    = isset($chatter['date']) ? format_date($chatter['date']) : '';
            $cMood    = isset($chatter['mood']) ? $chatter['mood'] : '';
            $cCover   = isset($chatter['cover']) ? $chatter['cover'] : '';
        ?>

        <!-- ===== 主体 + 侧边栏布局 ===== -->
        <div class="chatter-layout" style="display:grid;grid-template-columns:minmax(0,1fr) 280px;gap:2rem;align-items:start;">

            <!-- ===== 主内容区 ===== -->
            <article class="chatter-article glass-card animate-fade-in-up" style="padding:2rem 2.25rem;min-width:0;">

                <!-- 封面图 -->
                <?php if ($cCover): ?>
                    <img class="chatter-cover"
                         src="<?= htmlspecialchars($cCover, ENT_QUOTES) ?>"
                         alt="<?= htmlspecialchars($cTitle, ENT_QUOTES) ?>"
                         style="width:100%;max-height:380px;object-fit:cover;border-radius:var(--r-md);margin-bottom:1.5rem;"
                         loading="lazy">
                <?php endif; ?>

                <!-- 标题 -->
                <h1 class="chatter-title" style="margin:0 0 0.75rem;font-size:1.8rem;font-weight:900;line-height:1.3;">
                    <?= htmlspecialchars($cTitle, ENT_QUOTES) ?>
                </h1>

                <!-- 元信息：日期 + 心情 -->
                <div class="chatter-meta" style="display:flex;flex-wrap:wrap;align-items:center;gap:0.75rem;margin-bottom:1.5rem;color:var(--text-muted);font-size:0.875rem;">
                    <span>📅 <?= htmlspecialchars($cDate, ENT_QUOTES) ?></span>
                    <?php if ($cMood): ?>
                        <span style="padding:0.2em 0.7em;border-radius:999px;font-size:0.75rem;background:var(--bg-overlay);border:1px solid var(--card-border);">
                            🎭 <?= htmlspecialchars($cMood, ENT_QUOTES) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <!-- 正文 -->
                <div class="chatter-content markdown-body" style="line-height:1.8;font-size:1rem;overflow-wrap:break-word;">
                    <?= $contentHtml ?>
                </div>

                <!-- 底部返回 -->
                <div style="margin-top:2.5rem;padding-top:1.5rem;border-top:1px solid var(--card-border);">
                    <a href="/chatter/" style="color:var(--c-primary);text-decoration:none;font-size:0.9rem;">← 返回杂谈列表</a>
                </div>
            </article>

            <!-- ===== 侧边栏 ===== -->
            <aside class="chatter-sidebar" style="display:flex;flex-direction:column;gap:1.25rem;position:sticky;top:80px;">

                <!-- 最近杂谈 -->
                <?php if (!empty($recent)): ?>
                    <div class="glass-card animate-fade-in-up" style="padding:1.25rem 1.5rem;">
                        <h3 style="margin:0 0 0.85rem;font-size:1rem;font-weight:700;display:flex;align-items:center;gap:0.4rem;">
                            🕒 最近杂谈
                        </h3>
                        <div style="display:flex;flex-direction:column;gap:0.75rem;">
                            <?php foreach ($recent as $r):
                                $rSlug  = isset($r['slug']) ? $r['slug'] : '';
                                $rTitle = isset($r['title']) ? $r['title'] : '无题';
                                $rDate  = isset($r['date']) ? format_date($r['date']) : '';
                                $rMood  = isset($r['mood']) ? $r['mood'] : '';
                            ?>
                                <a href="/chatter/view.php?slug=<?= urlencode($rSlug) ?>"
                                   style="display:flex;flex-direction:column;gap:3px;text-decoration:none;color:inherit;padding:0.5rem 0;border-bottom:1px solid var(--card-border);">
                                    <span style="font-size:0.85rem;font-weight:500;line-height:1.35;">
                                        <?= htmlspecialchars($rTitle, ENT_QUOTES) ?>
                                    </span>
                                    <span style="font-size:0.72rem;color:var(--text-subtle);">
                                        📅 <?= htmlspecialchars($rDate, ENT_QUOTES) ?>
                                        <?php if ($rMood): ?> · <?= htmlspecialchars($rMood, ENT_QUOTES) ?><?php endif; ?>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </aside>
        </div>

        <!-- ===== Gitalk 评论 ===== -->
        <section class="glass-card animate-fade-in-up" style="padding:2rem 2.25rem;margin-top:2rem;">
            <h3 style="margin:0 0 1rem;font-size:1.1rem;font-weight:700;">💬 评论</h3>
            <div id="gitalk-container"></div>
        </section>

    <?php endif; ?>

</div><!-- /.page-container -->

<!-- 响应式：手机端侧边栏移到下方 -->
<style>
    @media (max-width: 900px) {
        .chatter-view-page .chatter-layout {
            grid-template-columns: 1fr;
        }
        .chatter-view-page .chatter-sidebar {
            position: static;
        }
        .chatter-view-page .chatter-article {
            padding: 1.5rem 1.25rem;
        }
    }
</style>

<!-- Gitalk 评论初始化 -->
<?php if ($chatter): ?>
<script src="https://cdn.jsdelivr.net/npm/gitalk@1.7.2/dist/gitalk.min.js"></script>
<script>
(function () {
    var cfg = (window.SITE_CONFIG && window.SITE_CONFIG.gitalkConfig) || {};
    if (!cfg.clientID || !cfg.repo || !cfg.owner) {
        var box = document.getElementById('gitalk-container');
        if (box) {
            box.innerHTML = '<p style="color:var(--text-muted);text-align:center;padding:1rem;">评论未配置，站长可在设置页填写 Gitalk 配置~</p>';
        }
        return;
    }
    var gitalk = new Gitalk({
        clientID: cfg.clientID,
        clientSecret: cfg.clientSecret,
        repo: cfg.repo,
        owner: cfg.owner,
        admin: cfg.admin || [cfg.owner],
        id: <?= json_encode('chatter-' . $slug, JSON_UNESCAPED_SLASHES) ?>,
        distractionFreeMode: false
    });
    try { gitalk.render('gitalk-container'); } catch (e) {}
})();
</script>
<?php endif; ?>

<?php
/* 引入公共尾部 */
require_once __DIR__ . '/../includes/footer.php';
