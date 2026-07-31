<?php
/**
 * 项目展示页面 projects/index.php
 *
 * 从 projects 表读取所有项目，按 sort_order 升序排序，
 * 卡片网格布局展示：图标、名称、描述、标签、GitHub 链接。
 *
 * tags 字段在 DB 中以 JSON 数组字符串存储，展示前 json_decode 还原。
 */

// 链式引入 config.php -> db.php -> helpers.php
require_once __DIR__ . '/../includes/helpers.php';

$page_title = '项目';
$page_class = 'projects';

/* ---------- 读取项目列表 ---------- */
$projects = [];
$projectsError = '';
try {
    $stmt = db()->query('SELECT * FROM projects ORDER BY sort_order ASC, id ASC');
    $projects = $stmt->fetchAll();
} catch (Throwable $e) {
    // 表不存在或查询失败时给出友好提示，不暴露细节
    $projectsError = '项目数据暂时无法加载';
}

require __DIR__ . '/../includes/header.php';
?>

<div class="page-container projects-page">

    <!-- ========== 顶部标题 ========== -->
    <section class="glass-card projects-header">
        <h1>项目</h1>
        <p>这里收录了奈奈主人做过的项目，按优先级排序～</p>
    </section>

    <!-- ========== 项目卡片网格 ========== -->
    <section class="projects-grid-section">
        <?php if ($projectsError !== ''): ?>
            <!-- 查询失败 -->
            <div class="glass-card projects-empty">
                <div class="projects-empty-icon">⚠️</div>
                <p><?= htmlspecialchars($projectsError, ENT_QUOTES) ?></p>
            </div>
        <?php elseif (empty($projects)): ?>
            <!-- 空数据友好提示 -->
            <div class="glass-card projects-empty">
                <div class="projects-empty-icon">📦</div>
                <p>还没有添加任何项目呢～</p>
            </div>
        <?php else: ?>
            <div class="projects-grid">
                <?php foreach ($projects as $p):
                    // tags JSON 还原为数组
                    $tags = !empty($p['tags']) ? json_decode($p['tags'], true) : [];
                    if (!is_array($tags)) { $tags = []; }
                    $name = isset($p['name']) ? $p['name'] : '未命名项目';
                    $desc = isset($p['description']) ? $p['description'] : '';
                    $icon = isset($p['icon']) ? $p['icon'] : '';
                    $github = isset($p['github_url']) ? $p['github_url'] : '';
                    // 图标缺省时用项目名首字符占位
                    $initial = mb_substr($name, 0, 1, 'UTF-8');
                ?>
                    <article class="glass-card project-card">
                        <!-- 图标 -->
                        <div class="project-card-icon">
                            <?php if (!empty($icon)): ?>
                                <img src="<?= htmlspecialchars($icon, ENT_QUOTES) ?>"
                                     alt="<?= htmlspecialchars($name, ENT_QUOTES) ?>" loading="lazy">
                            <?php else: ?>
                                <span class="project-icon-placeholder"><?= htmlspecialchars($initial, ENT_QUOTES) ?></span>
                            <?php endif; ?>
                        </div>

                        <!-- 名称 -->
                        <h2 class="project-card-name"><?= htmlspecialchars($name, ENT_QUOTES) ?></h2>

                        <!-- 描述 -->
                        <?php if ($desc !== ''): ?>
                            <p class="project-card-desc"><?= htmlspecialchars($desc, ENT_QUOTES) ?></p>
                        <?php else: ?>
                            <p class="project-card-desc project-desc-empty">暂无描述</p>
                        <?php endif; ?>

                        <!-- 标签 -->
                        <?php if (!empty($tags)): ?>
                            <div class="project-card-tags">
                                <?php foreach ($tags as $tag): ?>
                                    <span class="project-tag"><?= htmlspecialchars((string)$tag, ENT_QUOTES) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- GitHub 链接 -->
                        <?php if (!empty($github)): ?>
                            <a class="project-card-link" href="<?= htmlspecialchars($github, ENT_QUOTES) ?>"
                               target="_blank" rel="noopener noreferrer">
                                <svg viewBox="0 0 24 24" fill="currentColor" width="16" height="16"><path d="M12 .5C5.7.5.5 5.7.5 12c0 5.1 3.3 9.4 7.9 10.9.6.1.8-.2.8-.5v-2c-3.2.7-3.9-1.4-3.9-1.4-.5-1.3-1.3-1.7-1.3-1.7-1.1-.7.1-.7.1-.7 1.2.1 1.8 1.2 1.8 1.2 1 1.8 2.7 1.3 3.4 1 .1-.8.4-1.3.7-1.6-2.6-.3-5.3-1.3-5.3-5.7 0-1.3.5-2.3 1.2-3.1-.1-.3-.5-1.5.1-3.1 0 0 1-.3 3.3 1.2a11.5 11.5 0 0 1 6 0C17 4.6 18 4.9 18 4.9c.6 1.6.2 2.8.1 3.1.8.8 1.2 1.8 1.2 3.1 0 4.4-2.7 5.4-5.3 5.7.4.4.8 1.1.8 2.2v3.3c0 .3.2.6.8.5 4.6-1.5 7.9-5.8 7.9-10.9C23.5 5.7 18.3.5 12 .5z"/></svg>
                                GitHub
                            </a>
                        <?php else: ?>
                            <span class="project-card-link project-link-empty">暂无链接</span>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

</div>

<!-- 项目页专属样式 -->
<style>
    .projects-page { max-width: 1200px; margin: 0 auto; padding: 24px 16px; }
    .projects-header { padding: 28px 24px; margin-bottom: 20px; text-align: center; }
    .projects-header h1 { margin: 0 0 6px; font-size: 1.8rem; }
    .projects-header p { margin: 0; opacity: .7; font-size: .92rem; }
    .projects-grid { display: grid; grid-template-columns: 1fr; gap: 16px; }
    @media (min-width: 640px) { .projects-grid { grid-template-columns: repeat(2, 1fr); } }
    @media (min-width: 960px) { .projects-grid { grid-template-columns: repeat(3, 1fr); } }
    .project-card { padding: 22px; display: flex; flex-direction: column; gap: 12px; transition: transform .2s; }
    .project-card:hover { transform: translateY(-4px); }
    .project-card-icon { width: 56px; height: 56px; border-radius: 14px; overflow: hidden; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #6366f1, #a855f7); color: #fff; font-size: 1.6rem; font-weight: 700; }
    .project-card-icon img { width: 100%; height: 100%; object-fit: cover; }
    .project-icon-placeholder { line-height: 1; }
    .project-card-name { margin: 0; font-size: 1.15rem; }
    .project-card-desc { margin: 0; opacity: .8; font-size: .9rem; line-height: 1.6; flex: 1; }
    .project-desc-empty { opacity: .45; }
    .project-card-tags { display: flex; flex-wrap: wrap; gap: 6px; }
    .project-tag { font-size: .72rem; padding: 3px 10px; border-radius: 999px; background: rgba(99,102,241,.14); color: var(--accent, #6366f1); }
    .project-card-link { display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 8px; background: rgba(99,102,241,.12); color: var(--accent, #6366f1); text-decoration: none; font-size: .85rem; align-self: flex-start; transition: background .2s; }
    .project-card-link:hover { background: rgba(99,102,241,.22); }
    .project-link-empty { opacity: .4; background: transparent; }
    .projects-empty { text-align: center; padding: 60px 20px; }
    .projects-empty-icon { font-size: 3rem; margin-bottom: 12px; }
</style>

<?php require __DIR__ . '/../includes/footer.php'; ?>
