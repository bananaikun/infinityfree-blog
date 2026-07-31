<?php
/**
 * 管理后台 settings/index.php
 *
 * 从原 Next.js 博客迁移到 InfinityFree 的纯 PHP 管理后台。
 * 包含 10 个 Tab：个人名片 / 背景 / 音乐 / 文章 / 公告 / 项目 / 底部 / 弹幕 / 评论 / AI煤球
 *
 * 实现方式：
 *   - 左侧 Tab 菜单（.admin-tab），右侧内容区（.admin-panel）
 *   - 配置类 Tab：通过 data-config-key 收集字段，data-save-config 触发 POST /api/config.php
 *   - 文章/公告/项目 Tab：通过专用 ID 与 settings.js 中的管理逻辑对接
 *   - 前端逻辑统一由 /assets/js/settings.js 处理
 *
 * 依赖：includes/helpers.php（连带 db.php / config.php）、header.php、footer.php
 */

require_once __DIR__ . '/../includes/helpers.php';

/* 预读全部站点配置到全局，供 header.php 与本页 JS 使用 */
$SITE_CONFIG = get_all_config();

/* 若 config 表为空（首次部署），加载默认配置作为兜底，便于在后台展示初始值 */
if (empty($SITE_CONFIG)) {
    $defaultFile = __DIR__ . '/../data/default-config.json';
    if (is_file($defaultFile)) {
        $defaults = json_decode(file_get_contents($defaultFile), true);
        if (is_array($defaults)) {
            $SITE_CONFIG = $defaults;
        }
    }
}

$page_title = '管理后台';
$page_class = 'page-admin';
require __DIR__ . '/../includes/header.php';

/* 将数据库中的完整配置注入 JS，补充 header.php 仅输出的部分字段 */
$fullConfigJson = json_encode($SITE_CONFIG, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<script>
    /* 合并完整站点配置，供 settings.js 的 fillConfigForms 使用 */
    window.SITE_CONFIG = Object.assign({}, window.SITE_CONFIG || {}, <?= $fullConfigJson ?>);
</script>

<style>
    /* ===== 管理后台专用样式 ===== */
    .admin-page { max-width: 1200px; margin: 0 auto; padding: 1.5rem 1rem 3rem; }
    .settings-layout {
        display: flex;
        gap: 1.5rem;
        align-items: flex-start;
    }
    .settings-tabs {
        position: sticky;
        top: 84px;
        flex: 0 0 180px;
        display: flex;
        flex-direction: column;
        gap: .25rem;
        padding: .75rem;
        background: var(--glass-bg, rgba(255,255,255,.55));
        backdrop-filter: blur(12px);
        border: 1px solid var(--glass-border, rgba(255,255,255,.4));
        border-radius: 16px;
        box-shadow: 0 8px 32px rgba(0,0,0,.08);
    }
    .admin-tab {
        appearance: none;
        border: none;
        background: transparent;
        text-align: left;
        padding: .65rem .9rem;
        border-radius: 10px;
        font-size: .92rem;
        color: var(--text-main, #333);
        cursor: pointer;
        transition: all .18s ease;
        font-weight: 500;
    }
    .admin-tab:hover { background: var(--c-primary-soft, rgba(99,102,241,.12)); color: var(--c-primary, #6366f1); }
    .admin-tab.active {
        background: linear-gradient(135deg, var(--c-primary, #6366f1), var(--c-primary-2, #a855f7));
        color: #fff;
        box-shadow: 0 4px 14px rgba(99,102,241,.35);
    }
    .settings-content { flex: 1; min-width: 0; }
    .admin-panel { display: none; animation: fadePanel .25s ease; }
    .admin-panel.active { display: block; }
    @keyframes fadePanel { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }

    .panel-card {
        background: var(--glass-bg, rgba(255,255,255,.55));
        backdrop-filter: blur(12px);
        border: 1px solid var(--glass-border, rgba(255,255,255,.4));
        border-radius: 16px;
        padding: 1.5rem;
        box-shadow: 0 8px 32px rgba(0,0,0,.08);
        margin-bottom: 1.25rem;
    }
    .panel-card h2 { margin: 0 0 1rem; font-size: 1.15rem; display: flex; align-items: center; gap: .5rem; }
    .panel-card h3 { margin: 1.25rem 0 .75rem; font-size: 1rem; color: var(--text-muted, #666); }

    .form-group { margin-bottom: 1rem; }
    .form-label {
        display: block;
        font-size: .85rem;
        font-weight: 600;
        margin-bottom: .35rem;
        color: var(--text-main, #333);
    }
    .form-hint { font-size: .75rem; color: var(--text-muted, #888); margin-top: .25rem; }
    .form-input, .form-textarea, .form-select {
        width: 100%;
        padding: .55rem .75rem;
        border: 1px solid var(--glass-border, rgba(0,0,0,.12));
        border-radius: 10px;
        background: var(--input-bg, rgba(255,255,255,.7));
        color: var(--text-main, #333);
        font-size: .9rem;
        font-family: inherit;
        box-sizing: border-box;
        transition: border-color .18s ease, box-shadow .18s ease;
    }
    .form-input:focus, .form-textarea:focus, .form-select:focus {
        outline: none;
        border-color: var(--c-primary, #6366f1);
        box-shadow: 0 0 0 3px rgba(99,102,241,.18);
    }
    .form-textarea { resize: vertical; min-height: 90px; line-height: 1.5; }
    .form-textarea.tall { min-height: 180px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
    .form-row { display: flex; gap: 1rem; flex-wrap: wrap; }
    .form-row .form-group { flex: 1; min-width: 180px; }
    .form-check { display: flex; align-items: center; gap: .5rem; cursor: pointer; }
    .form-check input { width: 18px; height: 18px; accent-color: var(--c-primary, #6366f1); cursor: pointer; }

    .admin-toolbar { display: flex; gap: .6rem; flex-wrap: wrap; margin-bottom: 1rem; align-items: center; }
    .admin-list { display: flex; flex-direction: column; gap: .5rem; }
    .admin-list-item {
        display: flex;
        align-items: center;
        gap: .5rem;
        padding: .65rem .9rem;
        background: var(--input-bg, rgba(255,255,255,.5));
        border: 1px solid var(--glass-border, rgba(0,0,0,.08));
        border-radius: 10px;
    }
    .admin-list-item .item-title { flex: 1; font-weight: 500; }
    .admin-list-item .item-meta { font-size: .75rem; color: var(--text-muted, #888); }

    .btn { padding: .5rem 1rem; border-radius: 10px; border: none; cursor: pointer; font-size: .85rem; font-weight: 600; transition: all .18s ease; }
    .btn-primary { background: linear-gradient(135deg, var(--c-primary, #6366f1), var(--c-primary-2, #a855f7)); color: #fff; }
    .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 6px 18px rgba(99,102,241,.4); }
    .btn-ghost { background: var(--input-bg, rgba(255,255,255,.6)); color: var(--text-main, #333); border: 1px solid var(--glass-border, rgba(0,0,0,.12)); }
    .btn-ghost:hover { background: var(--c-primary-soft, rgba(99,102,241,.12)); }
    .btn-danger { background: rgba(244,63,94,.12); color: #f43f5e; border: 1px solid rgba(244,63,94,.25); }
    .btn-danger:hover { background: #f43f5e; color: #fff; }
    .btn:disabled { opacity: .6; cursor: not-allowed; }

    .color-input { width: 100%; padding: .35rem; border-radius: 10px; border: 1px solid var(--glass-border, rgba(0,0,0,.12)); background: var(--input-bg, rgba(255,255,255,.7)); box-sizing: border-box; }
    .loading-spinner { width: 28px; height: 28px; border: 3px solid rgba(99,102,241,.25); border-top-color: var(--c-primary, #6366f1); border-radius: 50%; animation: spin .8s linear infinite; margin: 1rem auto; }
    @keyframes spin { to { transform: rotate(360deg); } }

    @media (max-width: 760px) {
        .settings-layout { flex-direction: column; }
        .settings-tabs { position: static; flex: none; flex-direction: row; flex-wrap: wrap; }
        .admin-tab { flex: 1; min-width: 90px; text-align: center; }
    }
</style>

<div id="admin-app" class="admin-page">
    <h1 class="section-title" style="margin-bottom:1.25rem;">⚙ 管理后台</h1>

    <div class="settings-layout">
        <!-- 左侧 Tab 菜单 -->
        <aside class="settings-tabs">
            <button class="admin-tab active" data-tab="profile">个人名片</button>
            <button class="admin-tab" data-tab="background">背景</button>
            <button class="admin-tab" data-tab="music">音乐</button>
            <button class="admin-tab" data-tab="posts">文章</button>
            <button class="admin-tab" data-tab="announcements">公告</button>
            <button class="admin-tab" data-tab="projects">项目</button>
            <button class="admin-tab" data-tab="footer">底部</button>
            <button class="admin-tab" data-tab="danmaku">弹幕</button>
            <button class="admin-tab" data-tab="comments">评论</button>
            <button class="admin-tab" data-tab="ai">AI煤球</button>
        </aside>

        <!-- 右侧内容区 -->
        <section class="settings-content">

            <!-- ===== 1. 个人名片 ===== -->
            <div class="admin-panel active" id="panel-profile">
                <div class="panel-card">
                    <h2>👤 个人名片</h2>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">作者名称</label>
                            <input type="text" class="form-input" data-config-key="authorName" placeholder="胡野奈">
                        </div>
                        <div class="form-group">
                            <label class="form-label">站点标题</label>
                            <input type="text" class="form-input" data-config-key="title" placeholder="胡野奈的博客">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">个人简介</label>
                        <textarea class="form-textarea" data-config-key="bio" placeholder="猫耳女仆的数字巢穴..."></textarea>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">头像 URL</label>
                            <input type="text" class="form-input" data-config-key="avatarUrl" placeholder="/uploads/xxx.jpg">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Favicon URL</label>
                            <input type="text" class="form-input" data-config-key="faviconUrl" placeholder="/uploads/xxx.jpg">
                        </div>
                    </div>
                    <h3>导航栏文字</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">主标题</label>
                            <input type="text" class="form-input" data-config-key="navTitle" placeholder="胡野奈">
                        </div>
                        <div class="form-group">
                            <label class="form-label">分隔符</label>
                            <input type="text" class="form-input" data-config-key="navSuffix" placeholder="Blog">
                        </div>
                        <div class="form-group">
                            <label class="form-label">后缀</label>
                            <input type="text" class="form-input" data-config-key="navAfter" placeholder="（可留空）">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">简介样式</label>
                        <select class="form-select" data-config-key="bioStyle">
                            <option value="plain">plain（普通）</option>
                            <option value="rainbow">rainbow（彩虹）</option>
                            <option value="neon">neon（霓虹）</option>
                            <option value="gradient">gradient（渐变）</option>
                        </select>
                    </div>
                    <button class="btn btn-primary" data-save-config>💾 保存个人名片</button>
                </div>
            </div>

            <!-- ===== 2. 背景 ===== -->
            <div class="admin-panel" id="panel-background">
                <div class="panel-card">
                    <h2>🖼️ 背景设置</h2>
                    <div class="form-group">
                        <label class="form-label">背景图 URL（每行一个）</label>
                        <textarea class="form-textarea tall" data-config-key="bgImages" data-type="array" placeholder="/uploads/bg1.jpg&#10;/uploads/bg2.jpg"></textarea>
                        <div class="form-hint">每行一个图片地址，支持相对路径或完整 URL</div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">主题色（每行一个颜色）</label>
                        <textarea class="form-textarea" data-config-key="themeColors" data-type="array" placeholder="#667eea&#10;#764ba2"></textarea>
                        <div class="form-hint">每行一个颜色值（HEX / rgb / rgba）</div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">切换间隔（毫秒）</label>
                            <input type="number" class="form-input" data-config-key="bgInterval" data-type="number" placeholder="15000">
                        </div>
                        <div class="form-group">
                            <label class="form-label">模糊度（0-20）</label>
                            <input type="number" class="form-input" data-config-key="bgBlur" data-type="number" placeholder="0">
                        </div>
                        <div class="form-group">
                            <label class="form-label">暗化程度（0-100）</label>
                            <input type="number" class="form-input" data-config-key="bgDim" data-type="number" placeholder="0">
                        </div>
                    </div>
                    <label class="form-check">
                        <input type="checkbox" data-config-key="useGradient"> 启用渐变叠加
                    </label>
                    <div style="margin-top:1rem;">
                        <button class="btn btn-primary" data-save-config>💾 保存背景</button>
                    </div>
                </div>
            </div>

            <!-- ===== 3. 音乐 ===== -->
            <div class="admin-panel" id="panel-music">
                <div class="panel-card">
                    <h2>🎵 音乐设置</h2>
                    <div class="form-group">
                        <label class="form-label">网易云音乐 ID（每行一个）</label>
                        <textarea class="form-textarea" data-config-key="cloudMusicIds" data-type="array" placeholder="1859390262&#10;1809646618"></textarea>
                        <div class="form-hint">歌曲 ID 可在网易云网页版 URL 中获取</div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">音量（0-1）</label>
                            <input type="number" class="form-input" data-config-key="musicVolume" data-type="number" step="0.1" min="0" max="1" placeholder="0.8">
                        </div>
                        <div class="form-group">
                            <label class="form-label">播放模式</label>
                            <select class="form-select" data-config-key="musicPlayMode">
                                <option value="loop">loop（列表循环）</option>
                                <option value="single">single（单曲循环）</option>
                                <option value="list">list（顺序播放）</option>
                            </select>
                        </div>
                    </div>
                    <label class="form-check">
                        <input type="checkbox" data-config-key="musicAutoPlay"> 自动播放
                    </label>
                    <div style="margin-top:1rem;">
                        <button class="btn btn-primary" data-save-config>💾 保存音乐</button>
                    </div>
                </div>
            </div>

            <!-- ===== 4. 文章管理 ===== -->
            <div class="admin-panel" id="panel-posts">
                <div class="panel-card">
                    <h2>📝 文章管理</h2>
                    <div class="admin-toolbar">
                        <button class="btn btn-primary" id="post-new-btn">＋ 新建文章</button>
                    </div>
                    <div id="posts-list" class="admin-list">
                        <div class="loading-spinner"></div>
                    </div>
                </div>

                <!-- 文章编辑弹层（默认隐藏） -->
                <div class="panel-card" id="post-edit-form" style="display:none;">
                    <h2>✏ 编辑文章</h2>
                    <input type="hidden" id="post-slug">
                    <div class="form-group">
                        <label class="form-label">标题</label>
                        <input type="text" class="form-input" id="post-title" placeholder="文章标题">
                    </div>
                    <div class="form-group">
                        <label class="form-label">描述</label>
                        <input type="text" class="form-input" id="post-description" placeholder="一句话简介">
                    </div>
                    <div class="form-group">
                        <label class="form-label">封面 URL</label>
                        <input type="text" class="form-input" id="post-cover" placeholder="https://...">
                    </div>
                    <div class="form-group">
                        <label class="form-label">正文（Markdown）</label>
                        <textarea class="form-textarea tall" id="post-content" style="min-height:320px;" placeholder="## 在这里写 Markdown..."></textarea>
                    </div>
                    <div class="admin-toolbar">
                        <button class="btn btn-primary" id="post-save-btn">💾 保存文章</button>
                        <button class="btn btn-ghost" onclick="document.getElementById('post-edit-form').style.display='none';">取消</button>
                    </div>
                </div>
            </div>

            <!-- ===== 5. 公告 ===== -->
            <div class="admin-panel" id="panel-announcements">
                <div class="panel-card">
                    <h2>📢 公告管理</h2>
                    <div id="announcement-form">
                        <div class="form-group">
                            <label class="form-label">公告内容</label>
                            <textarea class="form-textarea" id="ann-content" placeholder="输入公告内容..."></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">跳转链接</label>
                            <input type="text" class="form-input" id="ann-link" placeholder="https://...">
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">样式</label>
                                <select class="form-select" id="ann-style">
                                    <option value="plain">plain（纯色）</option>
                                    <option value="gradient">gradient（渐变）</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">起始色</label>
                                <input type="color" class="color-input" id="ann-color-from" value="#a78bfa">
                            </div>
                            <div class="form-group">
                                <label class="form-label">结束色</label>
                                <input type="color" class="color-input" id="ann-color-to" value="#ec4899">
                            </div>
                        </div>
                        <h3>定时发布</h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">发布时间</label>
                                <input type="datetime-local" class="form-input" id="ann-scheduled-at">
                            </div>
                            <div class="form-group">
                                <label class="form-check" style="margin-top:1.75rem;">
                                    <input type="checkbox" id="ann-scheduled-enabled"> 启用定时发布
                                </label>
                            </div>
                        </div>
                        <label class="form-check" style="margin-bottom:1rem;">
                            <input type="checkbox" id="ann-enabled"> 启用公告
                        </label>
                        <div class="admin-toolbar">
                            <button class="btn btn-primary" id="announcements-save-btn">💾 保存公告</button>
                            <button class="btn btn-danger" id="announcements-clear-btn">🗑 清空公告</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ===== 6. 项目 ===== -->
            <div class="admin-panel" id="panel-projects">
                <div class="panel-card">
                    <h2>📦 项目管理</h2>
                    <div class="admin-toolbar">
                        <button class="btn btn-primary" id="project-new-btn">＋ 新建项目</button>
                    </div>
                    <div id="projects-list" class="admin-list">
                        <div class="loading-spinner"></div>
                    </div>
                </div>

                <!-- 项目编辑表单（默认隐藏） -->
                <div class="panel-card" id="project-form" style="display:none;">
                    <h2>✏ 编辑项目</h2>
                    <input type="hidden" id="project-id">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">项目名称</label>
                            <input type="text" class="form-input" id="project-name" placeholder="项目名">
                        </div>
                        <div class="form-group">
                            <label class="form-label">图标（emoji 或 URL）</label>
                            <input type="text" class="form-input" id="project-icon" placeholder="🚀">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">描述</label>
                        <textarea class="form-textarea" id="project-desc" placeholder="项目简介..."></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label">GitHub 地址</label>
                        <input type="text" class="form-input" id="project-github" placeholder="https://github.com/...">
                    </div>
                    <div class="form-group">
                        <label class="form-label">标签（逗号分隔）</label>
                        <input type="text" class="form-input" id="project-tags" placeholder="Gromacs, RMSF">
                    </div>
                    <div class="admin-toolbar">
                        <button class="btn btn-primary" id="project-save-btn">💾 保存项目</button>
                        <button class="btn btn-ghost" onclick="document.getElementById('project-form').style.display='none';">取消</button>
                    </div>
                </div>
            </div>

            <!-- ===== 7. 底部 ===== -->
            <div class="admin-panel" id="panel-footer">
                <div class="panel-card">
                    <h2>👣 底部设置</h2>
                    <div class="form-group">
                        <label class="form-label">底部徽标（JSON 数组）</label>
                        <textarea class="form-textarea tall" data-config-key="footerBadges" data-type="json" placeholder='[{"name":"PHP","color":"text-sky-500","svg":""}]'></textarea>
                        <div class="form-hint">每项包含 name / color / svg 字段</div>
                    </div>
                    <h3>备案信息</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">备案名称</label>
                            <input type="text" class="form-input" data-config-key="icpConfig.name" placeholder="如：湘ICP备xxxxx号">
                        </div>
                        <div class="form-group">
                            <label class="form-label">备案链接</label>
                            <input type="text" class="form-input" data-config-key="icpConfig.link" placeholder="https://beian.miit.gov.cn/">
                        </div>
                    </div>
                    <label class="form-check" style="margin-bottom:1rem;">
                        <input type="checkbox" data-config-key="enableLevelSystem"> 启用等级系统
                    </label>
                    <div>
                        <button class="btn btn-primary" data-save-config>💾 保存底部</button>
                    </div>
                </div>
            </div>

            <!-- ===== 8. 弹幕 ===== -->
            <div class="admin-panel" id="panel-danmaku">
                <div class="panel-card">
                    <h2>💬 弹幕设置</h2>
                    <div class="form-group">
                        <label class="form-label">弹幕列表（每行一条）</label>
                        <textarea class="form-textarea tall" data-config-key="danmakuList" data-type="array" placeholder="欢迎来到奈奈的博客~&#10;喵~"></textarea>
                        <div class="form-hint">每行一条弹幕文本，会在首页随机飘过</div>
                    </div>
                    <button class="btn btn-primary" data-save-config>💾 保存弹幕</button>
                </div>
            </div>

            <!-- ===== 9. 评论 ===== -->
            <div class="admin-panel" id="panel-comments">
                <div class="panel-card">
                    <h2>💬 Gitalk 评论</h2>
                    <div class="form-hint" style="margin-bottom:1rem;">基于 GitHub Issue 的评论系统，需先在 GitHub 注册 OAuth App</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Client ID</label>
                            <input type="text" class="form-input" data-config-key="gitalkConfig.clientID" placeholder="OAuth App Client ID">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Client Secret</label>
                            <input type="text" class="form-input" data-config-key="gitalkConfig.clientSecret" placeholder="OAuth App Client Secret">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">仓库（repo）</label>
                            <input type="text" class="form-input" data-config-key="gitalkConfig.repo" placeholder="your-blog-comments">
                        </div>
                        <div class="form-group">
                            <label class="form-label">所有者（owner）</label>
                            <input type="text" class="form-input" data-config-key="gitalkConfig.owner" placeholder="GitHub 用户名">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">管理员（每行一个）</label>
                        <textarea class="form-textarea" data-config-key="gitalkConfig.admin" data-type="array" placeholder="your-github-username"></textarea>
                    </div>
                    <button class="btn btn-primary" data-save-config>💾 保存评论配置</button>
                </div>
            </div>

            <!-- ===== 10. AI煤球 ===== -->
            <div class="admin-panel" id="panel-ai">
                <div class="panel-card">
                    <h2>🐱 AI 煤球</h2>
                    <div class="form-hint" style="margin-bottom:1rem;">基于 Gemini 的聊天助手配置</div>
                    <div class="form-group">
                        <label class="form-label">模型 ID</label>
                        <input type="text" class="form-input" data-config-key="geminiConfig.modelId" placeholder="gemini-2.5-flash-lite">
                    </div>
                    <div class="form-group">
                        <label class="form-label">系统提示词</label>
                        <textarea class="form-textarea tall" data-config-key="geminiConfig.systemPrompt" placeholder="你现在是一只傲娇可爱的暹罗猫..."></textarea>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">最大输出 Tokens</label>
                            <input type="number" class="form-input" data-config-key="geminiConfig.maxOutputTokens" data-type="number" placeholder="800">
                        </div>
                        <div class="form-group">
                            <label class="form-label">温度（0-2）</label>
                            <input type="number" class="form-input" data-config-key="geminiConfig.temperature" data-type="number" step="0.1" min="0" max="2" placeholder="0.8">
                        </div>
                    </div>
                    <button class="btn btn-primary" data-save-config>💾 保存 AI 配置</button>
                </div>
            </div>

        </section>
    </div>
</div>

<!-- 管理后台专用脚本（footer.php 未引入，这里单独引入） -->
<script src="/assets/js/settings.js" defer></script>

<?php require __DIR__ . '/../includes/footer.php';
