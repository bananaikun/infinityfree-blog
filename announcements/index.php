<?php
/**
 * 公告页 announcements/index.php
 *
 * - 从 announcements 表读取最新公告
 * - 支持定时发布检查（scheduled_at 未到时间不展示正文）
 * - 渐变背景色（style=gradient 时 color_from -> color_to）
 * - 公告历史记录列表
 * - 无公告时显示"暂无公告"
 */

require_once __DIR__ . '/../includes/helpers.php';

/* 预读站点配置到全局，供 header.php 直接使用，减少重复查询 */
$SITE_CONFIG = get_all_config();

$pdo = db();

/* 读取全部公告，按 id 倒序（最新在前） */
$stmt = $pdo->query('SELECT * FROM announcements ORDER BY id DESC');
$allAnnouncements = $stmt->fetchAll();

$now = time();
$currentAnn = null;   // 当前应展示的公告
$pendingAnn  = null;   // 定时中尚未发布的公告（用于前端提示）
$history     = [];     // 历史公告

if (!empty($allAnnouncements)) {
    foreach ($allAnnouncements as $idx => $ann) {
        if ($idx === 0) {
            // 第一条作为当前公告候选，检查定时
            $scheduledEnabled = !empty($ann['scheduled_at']);
            $isFuture = false;
            if ($scheduledEnabled) {
                $ts = strtotime($ann['scheduled_at']);
                if ($ts !== false && $ts > $now) {
                    $isFuture = true;
                }
            }
            if ($isFuture) {
                $pendingAnn = $ann;
            } else {
                $currentAnn = $ann;
            }
        } else {
            $history[] = $ann;
        }
    }
}

/**
 * 计算公告卡片的内联背景样式
 *
 * @param array|null $ann
 * @return string
 */
function announcement_bg_style($ann) {
    if (!$ann) return '';
    $style = isset($ann['style']) ? $ann['style'] : 'plain';
    $from  = isset($ann['color_from']) ? $ann['color_from'] : '#a78bfa';
    $to    = isset($ann['color_to'])   ? $ann['color_to']   : '#ec4899';
    if ($style === 'gradient' && $from !== '' && $to !== '') {
        return 'background: linear-gradient(135deg, '
            . htmlspecialchars($from, ENT_QUOTES) . ', '
            . htmlspecialchars($to, ENT_QUOTES) . ');';
    }
    if ($from !== '') {
        return 'background: ' . htmlspecialchars($from, ENT_QUOTES) . ';';
    }
    return '';
}

$page_title = '公告';
$page_class = 'page-announcements';
require __DIR__ . '/../includes/header.php';
?>

<section class="page-container" style="max-width:960px;margin:0 auto;padding:2rem 1rem;">
    <h1 class="section-title">📢 站点公告</h1>

    <?php if ($currentAnn !== null && !empty($currentAnn['enabled'])): ?>
        <!-- 当前公告：渐变背景大卡片 -->
        <div class="glass-card announcement-current" style="<?= announcement_bg_style($currentAnn) ?> padding:1.75rem 1.5rem; color:#fff; border:none;">
            <div class="announcement-badge" style="display:inline-block;padding:.2em .8em;border-radius:999px;background:rgba(255,255,255,.25);font-size:.75rem;font-weight:700;margin-bottom:.75rem;">
                ✨ 最新公告
            </div>
            <div class="announcement-content" style="font-size:1.1rem;line-height:1.7;font-weight:600;text-shadow:0 1px 8px rgba(0,0,0,.25);">
                <?= nl2br(htmlspecialchars((string) $currentAnn['content'], ENT_QUOTES)) ?>
            </div>
            <?php if (!empty($currentAnn['link'])): ?>
                <a href="<?= htmlspecialchars($currentAnn['link'], ENT_QUOTES) ?>"
                   target="_blank" rel="noopener noreferrer"
                   class="btn btn-primary announcement-link"
                   style="margin-top:1rem;background:rgba(255,255,255,.92);color:#6366f1;">
                    查看详情 →
                </a>
            <?php endif; ?>
            <?php if (!empty($currentAnn['updated_at'])): ?>
                <div class="announcement-time" style="margin-top:1rem;font-size:.8rem;opacity:.85;">
                    更新于 <?= htmlspecialchars(format_date($currentAnn['updated_at']), ENT_QUOTES) ?>
                </div>
            <?php endif; ?>
        </div>
    <?php elseif ($pendingAnn !== null): ?>
        <!-- 定时发布中：不展示正文，仅提示 -->
        <div class="glass-card" style="padding:1.75rem 1.5rem;">
            <div class="announcement-badge" style="display:inline-block;padding:.2em .8em;border-radius:999px;background:rgba(99,102,241,.15);color:var(--c-primary);font-size:.75rem;font-weight:700;margin-bottom:.75rem;">
                ⏰ 定时发布中
            </div>
            <p style="color:var(--text-muted);margin:.5rem 0;">
                下一条公告将于 <?= htmlspecialchars(format_date($pendingAnn['scheduled_at']), ENT_QUOTES) ?> 发布，敬请期待喵~
            </p>
        </div>
    <?php else: ?>
        <!-- 暂无公告 -->
        <div class="glass-card" style="padding:3rem 1.5rem;text-align:center;">
            <div style="font-size:3rem;margin-bottom:.5rem;">🕊️</div>
            <p style="color:var(--text-muted);font-size:1.05rem;margin:0;">暂无公告</p>
            <p style="color:var(--text-muted);font-size:.85rem;margin-top:.5rem;">主人还没有发布任何公告呢~</p>
        </div>
    <?php endif; ?>

    <?php if (!empty($history)): ?>
        <!-- 公告历史记录 -->
        <h2 class="section-title" style="margin-top:2.5rem;font-size:1.2rem;">📜 历史公告</h2>
        <div class="announcement-history">
            <?php foreach ($history as $ann): ?>
                <div class="glass-card announcement-history-item" style="padding:1rem 1.25rem;margin-bottom:.75rem;">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap;">
                        <div style="flex:1;min-width:200px;">
                            <?php if (!empty($ann['content'])): ?>
                                <div style="line-height:1.6;"><?= nl2br(htmlspecialchars(mb_substr((string) $ann['content'], 0, 120), ENT_QUOTES)) ?><?php if (mb_strlen((string) $ann['content']) > 120): ?>…<?php endif; ?></div>
                            <?php else: ?>
                                <div style="color:var(--text-muted);font-style:italic;">（无内容）</div>
                            <?php endif; ?>
                            <?php if (!empty($ann['link'])): ?>
                                <a href="<?= htmlspecialchars($ann['link'], ENT_QUOTES) ?>" target="_blank" rel="noopener noreferrer" style="font-size:.85rem;">🔗 链接</a>
                            <?php endif; ?>
                        </div>
                        <div style="font-size:.8rem;color:var(--text-muted);white-space:nowrap;">
                            <?= htmlspecialchars(format_date($ann['updated_at'] ?: $ann['scheduled_at']), ENT_QUOTES) ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php';
