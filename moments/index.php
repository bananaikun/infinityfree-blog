<?php
/**
 * 说说列表页 moments/index.php
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 功能：
 *   - 从 moments 表查询所有说说，按日期降序
 *   - 卡片式布局
 *   - 每条：内容（Parsedown 解析）、日期、位置、图片（images 为 JSON 数组）
 *   - 图片点击放大（lightbox 效果，含左右切换 / ESC 关闭）
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/markdown.php';

/* ---------- 页面元信息 ---------- */
$page_title = '说说';
$page_class = 'moments-list';

/* ---------- 读取站点配置 ---------- */
$SITE_CONFIG = get_all_config();

/* ---------- 查询所有说说（按日期降序） ---------- */
$moments = [];
try {
    $stmt = db()->query(
        'SELECT id, content, location, images, date
         FROM moments
         ORDER BY date DESC, id DESC'
    );
    $moments = $stmt->fetchAll();
} catch (PDOException $e) {
    $moments = [];
}

/* ---------- 解析每条说说的 images 与 content ---------- */
$allImages = []; // 收集全部图片，供 lightbox 全局切换
foreach ($moments as &$m) {
    // 解析图片 JSON 数组
    $imgs = [];
    if (!empty($m['images'])) {
        $decoded = json_decode($m['images'], true);
        if (is_array($decoded)) {
            $imgs = $decoded;
        }
    }
    $m['images_array'] = $imgs;
    // 解析 Markdown 内容
    $m['content_html'] = !empty($m['content'])
        ? Parsedown::instance()->text($m['content'])
        : '';
    // 收集到全局图片列表
    foreach ($imgs as $img) {
        $allImages[] = $img;
    }
}
unset($m);

/* 引入公共头部 */
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container moments-page">

    <h1 class="page-title animate-fade-in-up" style="font-size:1.8rem;font-weight:900;margin-bottom:1.5rem;">
        💬 说说
    </h1>

    <?php if (empty($moments)): ?>
        <!-- 空数据友好提示 -->
        <div class="glass-card animate-fade-in-up" style="padding:3rem;text-align:center;color:var(--text-muted);">
            <div style="font-size:3rem;margin-bottom:0.75rem;">💤</div>
            <p style="font-size:1.1rem;margin:0 0 0.5rem;">还没有说说呢</p>
            <p style="font-size:0.85rem;margin:0;">生活中的碎碎念，敬请期待~</p>
        </div>
    <?php else: ?>

        <!-- ===== 说说时间线 ===== -->
        <div class="moments-timeline" style="display:flex;flex-direction:column;gap:1.25rem;max-width:760px;margin:0 auto;">

            <?php foreach ($moments as $m):
                $mDate    = isset($m['date']) ? format_date($m['date']) : '';
                $mLoc     = isset($m['location']) ? $m['location'] : '';
                $mHtml    = isset($m['content_html']) ? $m['content_html'] : '';
                $mImgs    = isset($m['images_array']) ? $m['images_array'] : [];
            ?>
                <article class="moment-card glass-card animate-fade-in-up" style="padding:1.5rem 1.75rem;">

                    <!-- 内容 -->
                    <div class="moment-content markdown-body" style="line-height:1.75;font-size:0.95rem;">
                        <?= $mHtml ?>
                    </div>

                    <!-- 图片九宫格 -->
                    <?php if (!empty($mImgs)): ?>
                        <div class="moment-images moment-img-count-<?= min(count($mImgs), 9) ?>"
                             style="display:grid;gap:6px;margin-top:1rem;
                                    <?= count($mImgs) === 1 ? 'grid-template-columns:1fr;max-width:380px;' : 'grid-template-columns:repeat(3,1fr);' ?>">
                            <?php foreach ($mImgs as $img): ?>
                                <figure class="moment-img-wrap"
                                         style="margin:0;aspect-ratio:1/1;overflow:hidden;border-radius:8px;cursor:pointer;background:var(--bg-overlay);"
                                         data-url="<?= htmlspecialchars($img, ENT_QUOTES) ?>">
                                    <img src="<?= htmlspecialchars($img, ENT_QUOTES) ?>"
                                         alt=""
                                         style="width:100%;height:100%;object-fit:cover;display:block;transition:transform .25s;"
                                         loading="lazy">
                                </figure>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- 底部元信息：日期 + 位置 -->
                    <div class="moment-meta" style="display:flex;flex-wrap:wrap;align-items:center;gap:0.75rem;margin-top:1rem;padding-top:0.85rem;border-top:1px solid var(--card-border);font-size:0.8rem;color:var(--text-subtle);">
                        <span>📅 <?= htmlspecialchars($mDate, ENT_QUOTES) ?></span>
                        <?php if ($mLoc): ?>
                            <span>📍 <?= htmlspecialchars($mLoc, ENT_QUOTES) ?></span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>

        </div>
    <?php endif; ?>

</div><!-- /.page-container -->

<!-- ========== Lightbox 放大查看 ========== -->
<div id="moment-lightbox" class="lightbox" aria-hidden="true" role="dialog" aria-label="图片预览">
    <button type="button" class="lightbox-close" id="moment-lightbox-close" aria-label="关闭">✕</button>
    <button type="button" class="lightbox-nav lightbox-prev" id="moment-lightbox-prev" aria-label="上一张">‹</button>
    <button type="button" class="lightbox-nav lightbox-next" id="moment-lightbox-next" aria-label="下一张">›</button>
    <div class="lightbox-content" id="moment-lightbox-content"></div>
</div>

<!-- 说说页专属样式 + lightbox 交互 -->
<style>
    .moments-page { max-width: 1000px; margin: 0 auto; padding: 24px 16px; }
    .moment-img-wrap:hover img { transform: scale(1.06); }
    .moment-content p:first-child { margin-top: 0; }
    .moment-content p:last-child { margin-bottom: 0; }
    .moment-content img { max-width: 100%; border-radius: 8px; }
    /* Lightbox */
    .lightbox { position: fixed; inset: 0; z-index: 9999; background: rgba(0,0,0,.92); display: none; align-items: center; justify-content: center; }
    .lightbox.open { display: flex; }
    .lightbox-content img { max-width: 90vw; max-height: 86vh; border-radius: 8px; }
    .lightbox-close, .lightbox-nav { position: absolute; background: rgba(255,255,255,.12); color: #fff; border: none; border-radius: 50%; cursor: pointer; font-size: 22px; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center; transition: background .2s; }
    .lightbox-close:hover, .lightbox-nav:hover { background: rgba(255,255,255,.28); }
    .lightbox-close { top: 20px; right: 20px; }
    .lightbox-nav { top: 50%; transform: translateY(-50%); }
    .lightbox-prev { left: 20px; } .lightbox-next { right: 20px; }
</style>

<script>
(function () {
    // 收集所有说说图片，支持全局切换
    var items = [].slice.call(document.querySelectorAll('.moment-img-wrap'));
    var box = document.getElementById('moment-lightbox');
    var content = document.getElementById('moment-lightbox-content');
    var current = 0;

    function open(i) {
        if (!items.length) return;
        current = (i + items.length) % items.length;
        var url = items[current].getAttribute('data-url');
        content.innerHTML = '';
        var img = document.createElement('img');
        img.src = url; img.alt = '';
        content.appendChild(img);
        box.classList.add('open');
        box.setAttribute('aria-hidden', 'false');
    }
    function close() {
        box.classList.remove('open');
        box.setAttribute('aria-hidden', 'true');
        content.innerHTML = '';
    }

    items.forEach(function (it, i) {
        it.addEventListener('click', function () { open(i); });
    });
    document.getElementById('moment-lightbox-close').addEventListener('click', close);
    document.getElementById('moment-lightbox-prev').addEventListener('click', function (e) { e.stopPropagation(); open(current - 1); });
    document.getElementById('moment-lightbox-next').addEventListener('click', function (e) { e.stopPropagation(); open(current + 1); });
    box.addEventListener('click', function (e) { if (e.target === box) close(); });
    document.addEventListener('keydown', function (e) {
        if (!box.classList.contains('open')) return;
        if (e.key === 'Escape') close();
        else if (e.key === 'ArrowLeft') open(current - 1);
        else if (e.key === 'ArrowRight') open(current + 1);
    });
})();
</script>

<?php
/* 引入公共尾部 */
require_once __DIR__ . '/../includes/footer.php';
