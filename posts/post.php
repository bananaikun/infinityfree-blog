<?php
/**
 * 文章详情页 posts/post.php
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 功能：
 *   - 从 ?slug=xxx 获取文章 slug
 *   - 从 posts 表查询已发布文章
 *   - 用 Parsedown 解析 Markdown content
 *   - 显示：标题、日期、标签、封面图、正文
 *   - 侧边栏：目录 TOC（从 h2/h3 自动生成）+ 推荐文章（同标签最新3篇）
 *   - 底部：Gitalk 评论（div#gitalk-container）
 *   - 文章不存在时显示 404 提示
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/markdown.php';

/* ---------- 页面元信息 ---------- */
$page_title = '文章';
$page_class = 'post-detail';

/* ---------- 读取站点配置 ---------- */
$SITE_CONFIG = get_all_config();

/* ---------- 获取 slug 参数 ---------- */
$slug = isset($_GET['slug']) ? sanitize_slug((string) $_GET['slug']) : '';

/* ---------- 查询文章 ---------- */
$post = null;
if ($slug !== '') {
    try {
        $stmt = db()->prepare(
            'SELECT * FROM posts WHERE slug = ? AND status = ? LIMIT 1'
        );
        $stmt->execute([$slug, 'published']);
        $post = $stmt->fetch();
    } catch (PDOException $e) {
        $post = null;
    }
}

/* ---------- 解析 tags ---------- */
$tags = [];
if ($post && !empty($post['tags'])) {
    $decoded = json_decode($post['tags'], true);
    if (is_array($decoded)) {
        $tags = $decoded;
    }
}

/* ---------- 用 Parsedown 解析 Markdown ---------- */
$contentHtml = '';
if ($post && !empty($post['content'])) {
    $contentHtml = Parsedown::instance()->text($post['content']);
}

/**
 * 给标题添加 id 并生成 TOC 目录
 *
 * @param string $html  Parsedown 输出的 HTML
 * @return array [处理后的 HTML, TOC 数组]
 */
function build_toc($html) {
    $toc = [];
    if ($html === '') {
        return [$html, $toc];
    }
    // 匹配 <h2>...</h2> 与 <h3>...</h3>，支持自闭合属性
    $pattern = '/<h([23])([^>]*)>(.*?)<\/h\1>/s';
    $index = 0;
    $html = preg_replace_callback($pattern, function ($m) use (&$toc, &$index) {
        $level = (int) $m[1];
        $attrs = $m[2];
        $inner = $m[3];
        // 去除内嵌标签，得到纯文本
        $text = trim(strip_tags($inner));
        if ($text === '') {
            return $m[0];
        }
        // 若已有 id 则沿用，否则基于文本生成
        if (preg_match('/\bid=["\']([^"\']+)["\']/', $attrs, $idm)) {
            $id = $idm[1];
        } else {
            $id = 'toc-' . ($index++) . '-' . preg_replace('/[^a-zA-Z0-9\-\_]/', '', slugify($text));
            if ($id === '') {
                $id = 'toc-' . ($index++);
            }
        }
        $toc[] = ['level' => $level, 'id' => $id, 'text' => $text];
        return '<h' . $level . ' id="' . htmlspecialchars($id, ENT_QUOTES) . '"' . $attrs . '>' . $inner . '</h' . $level . '>';
    }, $html);
    return [$html, $toc];
}

list($contentHtml, $toc) = build_toc($contentHtml);

/* ---------- 推荐文章：同标签最新3篇（排除当前） ---------- */
$related = [];
if (!empty($tags)) {
    try {
        // 取第一个标签做匹配（兼容低版本 MySQL，在 PHP 端过滤）
        $firstTag = $tags[0];
        $stmt = db()->prepare(
            'SELECT slug, title, cover, date, tags
             FROM posts
             WHERE status = ? AND slug <> ?
             ORDER BY date DESC, id DESC
             LIMIT 20'
        );
        $stmt->execute(['published', $slug]);
        $candidates = $stmt->fetchAll();
        foreach ($candidates as $c) {
            $cTags = [];
            if (!empty($c['tags'])) {
                $d = json_decode($c['tags'], true);
                if (is_array($d)) {
                    $cTags = $d;
                }
            }
            if (in_array($firstTag, $cTags, true)) {
                $related[] = $c;
                if (count($related) >= 3) {
                    break;
                }
            }
        }
    } catch (PDOException $e) {
        $related = [];
    }
}

/* ---------- 页面标题用文章标题 ---------- */
if ($post && !empty($post['title'])) {
    $page_title = $post['title'];
}

/* 引入公共头部 */
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container post-page">

    <?php if (!$post): ?>
        <!-- ===== 文章不存在：404 提示 ===== -->
        <div class="glass-card animate-fade-in-up" style="padding:3rem 2rem;text-align:center;">
            <div style="font-size:4rem;margin-bottom:1rem;">😿</div>
            <h1 style="margin:0 0 0.5rem;font-size:1.6rem;">文章不存在</h1>
            <p style="color:var(--text-muted);margin:0 0 1.5rem;">
                奈奈找不到这篇文章呢～可能它已经被删除，或者链接有误 QAQ
            </p>
            <a href="/posts/" class="btn btn-primary" style="text-decoration:none;">← 返回文章列表</a>
        </div>
    <?php else: ?>
        <?php
            $pTitle   = isset($post['title']) ? $post['title'] : '';
            $pDate    = isset($post['date']) ? format_date($post['date']) : '';
            $pCover   = isset($post['cover']) ? $post['cover'] : '';
            $pDesc    = isset($post['description']) ? $post['description'] : '';
        ?>

        <!-- ===== 文章主体 + 侧边栏布局 ===== -->
        <div class="post-layout" style="display:grid;grid-template-columns:minmax(0,1fr) 280px;gap:2rem;align-items:start;">

            <!-- ===== 主内容区 ===== -->
            <article class="post-article glass-card animate-fade-in-up" style="padding:2rem 2.25rem;min-width:0;">

                <!-- 封面图 -->
                <?php if ($pCover): ?>
                    <img class="post-cover"
                         src="<?= htmlspecialchars($pCover, ENT_QUOTES) ?>"
                         alt="<?= htmlspecialchars($pTitle, ENT_QUOTES) ?>"
                         style="width:100%;max-height:380px;object-fit:cover;border-radius:var(--r-md);margin-bottom:1.5rem;"
                         loading="lazy">
                <?php endif; ?>

                <!-- 标题 -->
                <h1 class="post-title" style="margin:0 0 0.75rem;font-size:1.9rem;font-weight:900;line-height:1.3;">
                    <?= htmlspecialchars($pTitle, ENT_QUOTES) ?>
                </h1>

                <!-- 元信息：日期 + 标签 -->
                <div class="post-meta" style="display:flex;flex-wrap:wrap;align-items:center;gap:0.75rem;margin-bottom:1.5rem;color:var(--text-muted);font-size:0.875rem;">
                    <span>📅 <?= htmlspecialchars($pDate, ENT_QUOTES) ?></span>
                    <?php if (!empty($tags)): ?>
                        <span style="display:flex;flex-wrap:wrap;gap:0.4rem;">
                            <?php foreach ($tags as $t): ?>
                                <a href="/posts/?tag=<?= urlencode($t) ?>"
                                   class="tag-chip"
                                   style="padding:0.2em 0.65em;border-radius:999px;font-size:0.72rem;text-decoration:none;background:var(--bg-overlay);color:var(--text-muted);border:1px solid var(--card-border);">
                                    <?= htmlspecialchars($t, ENT_QUOTES) ?>
                                </a>
                            <?php endforeach; ?>
                        </span>
                    <?php endif; ?>
                </div>

                <!-- 正文 -->
                <div class="post-content markdown-body" style="line-height:1.8;font-size:1rem;overflow-wrap:break-word;">
                    <?= $contentHtml ?>
                </div>

                <!-- 底部返回 -->
                <div style="margin-top:2.5rem;padding-top:1.5rem;border-top:1px solid var(--card-border);">
                    <a href="/posts/" style="color:var(--c-primary);text-decoration:none;font-size:0.9rem;">← 返回文章列表</a>
                </div>
            </article>

            <!-- ===== 侧边栏 ===== -->
            <aside class="post-sidebar" style="display:flex;flex-direction:column;gap:1.25rem;position:sticky;top:80px;">

                <!-- 目录 TOC -->
                <?php if (!empty($toc)): ?>
                    <div class="glass-card animate-fade-in-up" style="padding:1.25rem 1.5rem;">
                        <h3 style="margin:0 0 0.85rem;font-size:1rem;font-weight:700;display:flex;align-items:center;gap:0.4rem;">
                            📑 目录
                        </h3>
                        <nav class="post-toc" style="display:flex;flex-direction:column;gap:0.35rem;font-size:0.85rem;">
                            <?php foreach ($toc as $item): ?>
                                <a href="#<?= htmlspecialchars($item['id'], ENT_QUOTES) ?>"
                                   class="toc-link toc-level-<?= (int) $item['level'] ?>"
                                   style="color:var(--text-muted);text-decoration:none;line-height:1.4;display:block;<?= $item['level'] == 3 ? 'padding-left:1rem;font-size:0.8rem;' : 'font-weight:500;' ?>"
                                   onclick="event.preventDefault();document.getElementById('<?= htmlspecialchars($item['id'], ENT_QUOTES) ?>').scrollIntoView({behavior:'smooth',block:'start'});">
                                    <?= htmlspecialchars($item['text'], ENT_QUOTES) ?>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                    </div>
                <?php endif; ?>

                <!-- 推荐文章 -->
                <?php if (!empty($related)): ?>
                    <div class="glass-card animate-fade-in-up" style="padding:1.25rem 1.5rem;">
                        <h3 style="margin:0 0 0.85rem;font-size:1rem;font-weight:700;display:flex;align-items:center;gap:0.4rem;">
                            ✨ 推荐阅读
                        </h3>
                        <div style="display:flex;flex-direction:column;gap:0.75rem;">
                            <?php foreach ($related as $r):
                                $rSlug  = isset($r['slug']) ? $r['slug'] : '';
                                $rTitle = isset($r['title']) ? $r['title'] : '';
                                $rDate  = isset($r['date']) ? format_date($r['date']) : '';
                                $rCover = isset($r['cover']) ? $r['cover'] : '';
                            ?>
                                <a href="/posts/post.php?slug=<?= urlencode($rSlug) ?>"
                                   style="display:flex;gap:0.6rem;text-decoration:none;color:inherit;align-items:center;">
                                    <?php if ($rCover): ?>
                                        <img src="<?= htmlspecialchars($rCover, ENT_QUOTES) ?>"
                                             alt=""
                                             style="width:48px;height:48px;object-fit:cover;border-radius:8px;flex-shrink:0;"
                                             loading="lazy">
                                    <?php endif; ?>
                                    <span style="display:flex;flex-direction:column;gap:2px;min-width:0;">
                                        <span style="font-size:0.82rem;font-weight:500;line-height:1.3;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;">
                                            <?= htmlspecialchars($rTitle, ENT_QUOTES) ?>
                                        </span>
                                        <span style="font-size:0.7rem;color:var(--text-subtle);"><?= htmlspecialchars($rDate, ENT_QUOTES) ?></span>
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
        .post-page .post-layout {
            grid-template-columns: 1fr;
        }
        .post-page .post-sidebar {
            position: static;
        }
        .post-page .post-article {
            padding: 1.5rem 1.25rem;
        }
    }
</style>

<!-- Gitalk 评论初始化 -->
<?php if ($post): ?>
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
        id: <?= json_encode($slug, JSON_UNESCAPED_SLASHES) ?>,
        distractionFreeMode: false
    });
    try { gitalk.render('gitalk-container'); } catch (e) {}
})();
</script>
<?php endif; ?>

<?php
/* 引入公共尾部 */
require_once __DIR__ . '/../includes/footer.php';
