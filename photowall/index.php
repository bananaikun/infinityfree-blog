<?php
/**
 * 照片墙页面 photowall/index.php
 *
 * 数据来源：PHP 直接扫描 data/uploads/ 目录（与 api/photowall.php 逻辑一致），
 *           首屏即有图片，无需等待 JS 拉取。
 *
 * 功能：
 *   - 网格布局展示图片和视频
 *   - 点击放大查看（lightbox 效果，含左右切换 / ESC 关闭）
 *   - hover 显示文件信息（文件名、大小、时间）
 *   - 上传按钮（跳转到 /admin.php 管理页面）
 *   - 响应式：手机端 2 列，平板 3 列，电脑 4-5 列
 */

// 链式引入 config.php -> db.php -> helpers.php
require_once __DIR__ . '/../includes/helpers.php';

$page_title = '照片墙';
$page_class = 'photowall';

/* ---------- 扫描 uploads 目录，组装照片列表 ---------- */
$photos = [];

// 允许的媒体扩展名
$mediaExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'ico',
              'mp4', 'webm', 'mov', 'avi', 'mkv'];
$videoExts = ['mp4', 'webm', 'mov', 'avi', 'mkv'];

if (defined('UPLOAD_DIR') && is_dir(UPLOAD_DIR)) {
    foreach (scandir(UPLOAD_DIR) as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $path = UPLOAD_DIR . '/' . $name;
        if (!is_file($path)) {
            continue;
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $ext = preg_replace('/[^a-z0-9]/', '', $ext);
        if ($ext === '' || !in_array($ext, $mediaExts, true)) {
            continue;
        }
        $photos[] = [
            'filename'  => $name,
            'url'       => '/api/img.php?name=' . rawurlencode($name),
            'type'      => in_array($ext, $videoExts, true) ? 'video' : 'image',
            'size'      => filesize($path) ?: 0,
            'createdAt' => date('Y-m-d H:i:s', filemtime($path) ?: time()),
        ];
    }
    // 按时间倒序
    usort($photos, function ($a, $b) {
        return strcmp($b['createdAt'], $a['createdAt']);
    });
}

/**
 * 格式化文件大小为人类可读
 */
function photowall_format_size($bytes) {
    $bytes = (int) $bytes;
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
    return round($bytes / 1048576, 1) . ' MB';
}

require __DIR__ . '/../includes/header.php';
?>

<div class="page-container photowall-page">

    <!-- ========== 顶部：标题与操作 ========== -->
    <section class="glass-card photowall-header">
        <div class="photowall-title">
            <h1>照片墙</h1>
            <p>记录生活点滴，共 <?= count($photos) ?> 个媒体</p>
        </div>
        <div class="photowall-actions">
            <a href="/admin.php" class="photowall-upload-btn" title="前往管理页面上传">
                <svg viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
                上传管理
            </a>
        </div>
    </section>

    <!-- ========== 照片网格 ========== -->
    <section class="glass-card photowall-grid-card">
        <?php if (empty($photos)): ?>
            <!-- 空数据友好提示 -->
            <div class="photowall-empty">
                <div class="photowall-empty-icon">🖼️</div>
                <p>还没有上传任何照片或视频呢～</p>
                <a href="/admin.php" class="photowall-upload-btn">去上传第一张吧</a>
            </div>
        <?php else: ?>
            <div class="photo-grid" id="photo-grid">
                <?php foreach ($photos as $idx => $photo): ?>
                    <figure class="photo-item <?= htmlspecialchars($photo['type']) ?>"
                            data-index="<?= $idx ?>"
                            data-type="<?= htmlspecialchars($photo['type']) ?>"
                            data-url="<?= htmlspecialchars($photo['url']) ?>"
                            data-filename="<?= htmlspecialchars($photo['filename']) ?>">
                        <?php if ($photo['type'] === 'video'): ?>
                            <video class="photo-thumb" muted preload="metadata"
                                   src="<?= htmlspecialchars($photo['url']) ?>"></video>
                            <span class="photo-video-badge">▶ 视频</span>
                        <?php else: ?>
                            <img class="photo-thumb" loading="lazy"
                                 src="<?= htmlspecialchars($photo['url']) ?>"
                                 alt="<?= htmlspecialchars($photo['filename']) ?>">
                        <?php endif; ?>

                        <!-- hover 信息层 -->
                        <figcaption class="photo-info">
                            <span class="photo-info-name"><?= htmlspecialchars($photo['filename']) ?></span>
                            <span class="photo-info-meta">
                                <?= photowall_format_size($photo['size']) ?> · <?= htmlspecialchars($photo['createdAt']) ?>
                            </span>
                        </figcaption>
                    </figure>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

</div>

<!-- ========== Lightbox 放大查看 ========== -->
<div id="lightbox" class="lightbox" aria-hidden="true" role="dialog" aria-label="图片预览">
    <button type="button" class="lightbox-close" id="lightbox-close" aria-label="关闭">✕</button>
    <button type="button" class="lightbox-nav lightbox-prev" id="lightbox-prev" aria-label="上一张">‹</button>
    <button type="button" class="lightbox-nav lightbox-next" id="lightbox-next" aria-label="下一张">›</button>
    <div class="lightbox-content" id="lightbox-content"></div>
    <div class="lightbox-caption" id="lightbox-caption"></div>
</div>

<!-- 照片墙专属样式：响应式网格 + lightbox -->
<style>
    .photowall-page { max-width: 1200px; margin: 0 auto; padding: 24px 16px; }
    .photowall-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 20px 24px; margin-bottom: 20px; flex-wrap: wrap; }
    .photowall-title h1 { margin: 0 0 4px; font-size: 1.6rem; }
    .photowall-title p { margin: 0; opacity: .7; font-size: .9rem; }
    .photowall-upload-btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 999px; background: var(--accent, #6366f1); color: #fff; text-decoration: none; font-size: .9rem; transition: opacity .2s; }
    .photowall-upload-btn:hover { opacity: .85; }
    .photowall-grid-card { padding: 16px; }
    /* 响应式网格：手机 2 列 / 平板 3 列 / 电脑 4 列 / 大屏 5 列 */
    .photo-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
    @media (min-width: 640px) { .photo-grid { grid-template-columns: repeat(3, 1fr); } }
    @media (min-width: 960px) { .photo-grid { grid-template-columns: repeat(4, 1fr); } }
    @media (min-width: 1280px) { .photo-grid { grid-template-columns: repeat(5, 1fr); } }
    .photo-item { position: relative; aspect-ratio: 1 / 1; overflow: hidden; border-radius: 12px; cursor: pointer; background: rgba(0,0,0,.08); margin: 0; }
    .photo-thumb { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .3s; }
    .photo-item:hover .photo-thumb { transform: scale(1.06); }
    .photo-video-badge { position: absolute; top: 8px; right: 8px; background: rgba(0,0,0,.6); color: #fff; font-size: .72rem; padding: 2px 8px; border-radius: 999px; }
    .photo-info { position: absolute; left: 0; right: 0; bottom: 0; padding: 24px 10px 8px; background: linear-gradient(to top, rgba(0,0,0,.78), transparent); color: #fff; opacity: 0; transition: opacity .25s; display: flex; flex-direction: column; gap: 2px; }
    .photo-item:hover .photo-info { opacity: 1; }
    .photo-info-name { font-size: .78rem; word-break: break-all; }
    .photo-info-meta { font-size: .68rem; opacity: .8; }
    .photowall-empty { text-align: center; padding: 60px 20px; opacity: .8; }
    .photowall-empty-icon { font-size: 3rem; margin-bottom: 12px; }
    /* Lightbox */
    .lightbox { position: fixed; inset: 0; z-index: 9999; background: rgba(0,0,0,.92); display: none; align-items: center; justify-content: center; }
    .lightbox.open { display: flex; }
    .lightbox-content { max-width: 90vw; max-height: 86vh; }
    .lightbox-content img, .lightbox-content video { max-width: 90vw; max-height: 86vh; border-radius: 8px; }
    .lightbox-close, .lightbox-nav { position: absolute; background: rgba(255,255,255,.12); color: #fff; border: none; border-radius: 50%; cursor: pointer; font-size: 22px; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center; transition: background .2s; }
    .lightbox-close:hover, .lightbox-nav:hover { background: rgba(255,255,255,.28); }
    .lightbox-close { top: 20px; right: 20px; }
    .lightbox-nav { top: 50%; transform: translateY(-50%); }
    .lightbox-prev { left: 20px; } .lightbox-next { right: 20px; }
    .lightbox-caption { position: absolute; bottom: 20px; left: 0; right: 0; text-align: center; color: #fff; font-size: .85rem; opacity: .8; }
</style>

<!-- Lightbox 交互脚本 -->
<script>
(function () {
    var items = [].slice.call(document.querySelectorAll('.photo-item'));
    var box = document.getElementById('lightbox');
    var content = document.getElementById('lightbox-content');
    var caption = document.getElementById('lightbox-caption');
    var current = 0;

    function open(i) {
        if (!items.length) return;
        current = (i + items.length) % items.length;
        var it = items[current];
        var url = it.getAttribute('data-url');
        var type = it.getAttribute('data-type');
        var name = it.getAttribute('data-filename');
        content.innerHTML = '';
        if (type === 'video') {
            var v = document.createElement('video');
            v.src = url; v.controls = true; v.autoplay = true;
            content.appendChild(v);
        } else {
            var img = document.createElement('img');
            img.src = url; img.alt = name;
            content.appendChild(img);
        }
        caption.textContent = name;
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
    document.getElementById('lightbox-close').addEventListener('click', close);
    document.getElementById('lightbox-prev').addEventListener('click', function (e) { e.stopPropagation(); open(current - 1); });
    document.getElementById('lightbox-next').addEventListener('click', function (e) { e.stopPropagation(); open(current + 1); });
    box.addEventListener('click', function (e) { if (e.target === box) close(); });
    document.addEventListener('keydown', function (e) {
        if (!box.classList.contains('open')) return;
        if (e.key === 'Escape') close();
        else if (e.key === 'ArrowLeft') open(current - 1);
        else if (e.key === 'ArrowRight') open(current + 1);
    });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
