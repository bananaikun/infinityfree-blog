<?php
/**
 * 音乐中心页面 music/index.php
 *
 * 三个 Tab：歌词 / 我的歌单 / 播放队列
 * 网易云扫码登录区域（二维码容器）
 * 歌词显示区域（当前播放歌词高亮，由 music.js 渲染到 .lyrics-panel）
 * 歌单列表区域（点击加载歌单歌曲，渲染到 #playlist-list）
 * 播放队列区域（当前播放列表，由 music.js 渲染到 .playlist）
 * 底部播放控制栏（#player-play-btn 等，music.js 已绑定）
 * 登录后显示用户信息（头像、昵称、VIP状态，渲染到 #music-user-info）
 *
 * JS 逻辑由 assets/js/music.js 处理，本页面只负责 HTML 结构。
 */

// 链式引入 config.php -> db.php -> helpers.php
require_once __DIR__ . '/../includes/helpers.php';

$page_title = '音乐';
$page_class = 'music';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-container music-page">

    <!-- ========== 顶部：扫码登录 / 用户信息 ========== -->
    <section class="glass-card music-login-card" aria-label="网易云登录">
        <!-- 未登录时显示二维码 -->
        <div id="music-login-area" class="music-login-area">
            <div class="music-login-hint">
                <h3>网易云扫码登录</h3>
                <p>使用网易云 APP 扫描下方二维码，解锁我的歌单与 VIP 歌曲</p>
            </div>
            <!-- 二维码容器：music.js 生成二维码后注入此处 -->
            <div id="qrcode-container" class="qrcode-container" aria-label="登录二维码">
                <div class="qrcode-placeholder">点击下方按钮生成二维码</div>
            </div>
            <div class="music-login-actions">
                <button type="button" id="music-login-btn" class="music-action-btn">生成登录二维码</button>
                <button type="button" id="music-refresh-qr-btn" class="music-action-btn music-action-btn-ghost" hidden>刷新二维码</button>
            </div>
            <p id="music-login-status" class="music-login-status" aria-live="polite"></p>
        </div>

        <!-- 登录成功后显示用户信息（music.js 控制显隐） -->
        <div id="music-user-info" class="music-user-info" hidden>
            <img id="music-user-avatar" class="music-user-avatar" alt="用户头像" src="">
            <div class="music-user-meta">
                <span id="music-user-name" class="music-user-name"></span>
                <span id="music-user-vip" class="music-user-vip" hidden>VIP</span>
            </div>
            <button type="button" id="music-logout-btn" class="music-action-btn music-action-btn-ghost">退出登录</button>
        </div>
    </section>

    <!-- ========== 主体：三 Tab ========== -->
    <section class="glass-card music-main-card" aria-label="音乐中心">

        <!-- Tab 按钮 -->
        <div class="music-tabs" id="music-tabs" role="tablist">
            <button type="button" class="music-tab-btn active" data-tab="lyric"    role="tab" aria-selected="true">歌词</button>
            <button type="button" class="music-tab-btn"        data-tab="playlist" role="tab" aria-selected="false">我的歌单</button>
            <button type="button" class="music-tab-btn"        data-tab="queue"    role="tab" aria-selected="false">播放队列</button>
        </div>

        <!-- Tab 面板 -->
        <div class="music-tab-panels">

            <!-- 歌词面板：music.js 渲染 .lyric-line 并高亮当前行 -->
            <div class="music-tab-panel active" data-panel="lyric" role="tabpanel">
                <div class="lyrics-panel" aria-label="当前播放歌词">
                    <div class="lyric-line lyric-empty">暂无播放，歌词将在播放后显示</div>
                </div>
            </div>

            <!-- 我的歌单面板：music.js 加载歌单列表注入 #playlist-list -->
            <div class="music-tab-panel" data-panel="playlist" role="tabpanel" hidden>
                <div class="playlist-list-hint">
                    <p>登录网易云后可加载你的歌单，点击歌单即可加载歌曲到播放队列。</p>
                </div>
                <div id="playlist-list" class="playlist-list" aria-label="我的歌单">
                    <!-- 歌单卡片由 music.js 动态生成 -->
                    <div class="playlist-list-empty">未登录或歌单为空</div>
                </div>
            </div>

            <!-- 播放队列面板：music.js 渲染 .playlist 与 .playlist-item -->
            <div class="music-tab-panel" data-panel="queue" role="tabpanel" hidden>
                <div class="playlist" aria-label="播放队列">
                    <div class="playlist-item playlist-empty" style="justify-content:center;">播放队列为空</div>
                </div>
            </div>

        </div>
    </section>

    <!-- ========== 底部播放控制栏 ========== -->
    <section class="glass-card music-control-bar" aria-label="播放控制">
        <!-- 左侧：封面与歌曲信息 -->
        <div class="music-control-info">
            <div id="player-cover" class="player-cover"></div>
            <div class="player-meta">
                <span id="player-title" class="player-title">未播放</span>
                <span id="player-artist" class="player-artist"></span>
            </div>
        </div>

        <!-- 中间：播放控制按钮 -->
        <div class="music-control-buttons">
            <button type="button" id="player-prev-btn"  class="player-btn" aria-label="上一首" title="上一首">
                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 6h2v12H6V6zm3.5 6l8.5 6V6l-8.5 6z"/></svg>
            </button>
            <button type="button" id="player-play-btn"  class="player-btn player-play-btn" aria-label="播放/暂停" title="播放/暂停">
                <svg class="icon-play"  viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
                <svg class="icon-pause" viewBox="0 0 24 24" fill="currentColor"><path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/></svg>
            </button>
            <button type="button" id="player-next-btn"  class="player-btn" aria-label="下一首" title="下一首">
                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 18l8.5-6L6 6v12zM16 6v12h2V6h-2z"/></svg>
            </button>
            <button type="button" id="player-mode-btn"  class="player-btn" aria-label="切换播放模式" title="切换播放模式">
                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M7 7h10v3l4-4-4-4v3H5v6h2V7zm10 10H7v-3l-4 4 4 4v-3h12v-6h-2v4z"/></svg>
            </button>
        </div>

        <!-- 进度条：music.js 绑定 .progress-bar 点击跳转 -->
        <div class="music-control-progress">
            <span id="player-current-time" class="player-time">00:00</span>
            <div class="progress-bar" role="slider" aria-label="播放进度">
                <div class="progress-filled"></div>
            </div>
            <span id="player-duration" class="player-time">00:00</span>
        </div>

        <!-- 右侧：音量 -->
        <div class="music-control-volume">
            <svg class="volume-icon" viewBox="0 0 24 24" fill="currentColor"><path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0014 7.97v8.05c1.48-.73 2.5-2.25 2.5-4.02z"/></svg>
            <input type="range" id="player-volume" class="volume-slider" min="0" max="1" step="0.01" aria-label="音量">
        </div>
    </section>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
