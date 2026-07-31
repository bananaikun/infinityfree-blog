/**
 * main.js - 全局 JS 逻辑
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 功能：主题切换、移动端菜单、点击特效、启动画面、运行时长、fetch 封装、配置热更新
 * 依赖：header.php 已输出 window.SITE_CONFIG 与 window.SITE_BUILD_DATE
 */
(function () {
    'use strict';

    /* ========== 工具函数 ========== */
    function $(sel, ctx) { return (ctx || document).querySelector(sel); }
    function $all(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
    function on(el, ev, fn, opts) { if (el) el.addEventListener(ev, fn, opts || false); }

    /* ========== Toast 提示 ========== */
    function ensureToastContainer() {
        var c = $('#toast-container');
        if (!c) {
            c = document.createElement('div');
            c.id = 'toast-container';
            c.className = 'toast-container';
            document.body.appendChild(c);
        }
        return c;
    }
    function showToast(msg, type, duration) {
        var c = ensureToastContainer();
        var t = document.createElement('div');
        t.className = 'toast ' + (type || 'info');
        t.textContent = msg;
        c.appendChild(t);
        setTimeout(function () {
            t.style.opacity = '0';
            t.style.transform = 'translateX(20px)';
            t.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
            setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, 320);
        }, duration || 3000);
    }

    /* ========== 通用 fetch 封装（带错误处理） ========== */
    function apiFetch(url, options) {
        options = options || {};
        var defaults = {
            method: 'GET',
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        };
        var merged = {};
        for (var k in defaults) { if (defaults.hasOwnProperty(k)) merged[k] = defaults[k]; }
        for (var kk in options) { if (options.hasOwnProperty(kk)) merged[kk] = options[kk]; }
        if (merged.headers && defaults.headers) {
            for (var hk in defaults.headers) {
                if (!merged.headers.hasOwnProperty(hk)) merged.headers[hk] = defaults.headers[hk];
            }
        }
        return fetch(url, merged).then(function (res) {
            var ct = res.headers.get('content-type') || '';
            if (ct.indexOf('application/json') >= 0) {
                return res.json().then(function (data) {
                    if (!res.ok) {
                        var err = new Error(data.message || data.error || ('HTTP ' + res.status));
                        err.data = data;
                        err.status = res.status;
                        throw err;
                    }
                    return data;
                });
            }
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.text();
        });
    }

    /* ========== 主题切换（暗/亮模式，localStorage 持久化） ========== */
    function getStoredTheme() {
        try { return localStorage.getItem('theme'); } catch (e) { return null; }
    }
    function setStoredTheme(t) {
        try { localStorage.setItem('theme', t); } catch (e) {}
    }
    function applyTheme(t) {
        document.documentElement.setAttribute('data-theme', t);
        setStoredTheme(t);
        // 通知其它组件主题变化
        try {
            window.dispatchEvent(new CustomEvent('theme-changed', { detail: { theme: t } }));
        } catch (e) {}
    }
    function toggleTheme() {
        var cur = document.documentElement.getAttribute('data-theme') || 'light';
        var next = cur === 'dark' ? 'light' : 'dark';
        // 短暂遮罩动画
        var mask = $('#theme-transition-mask');
        if (mask) {
            mask.classList.add('active');
            setTimeout(function () { mask.classList.remove('active'); }, 400);
        }
        applyTheme(next);
    }
    function initThemeToggle() {
        var btn = $('#theme-toggle');
        on(btn, 'click', toggleTheme);
        var toolboxTheme = $('#toolbox-theme');
        on(toolboxTheme, 'click', toggleTheme);
    }

    /* ========== 导航栏滚动隐藏（PC） ========== */
    function initNavbarScroll() {
        var nav = $('#navbar');
        if (!nav) return;
        var lastY = 0, lastShow = true, raf = 0;
        on(window, 'scroll', function () {
            if (raf) return;
            raf = requestAnimationFrame(function () {
                raf = 0;
                var y = window.scrollY;
                if (y === lastY) return;
                var next = !(y > lastY ? y > 80 : false) || y <= 80;
                if (next !== lastShow) {
                    lastShow = next;
                    nav.classList.toggle('nav-hidden', !next);
                }
                lastY = y;
            });
        }, { passive: true });
    }

    /* ========== 手机端菜单展开/收起 ========== */
    function initMobileMenu() {
        var btn = $('#mobile-menu-btn');
        var menu = $('#mobile-menu');
        var closeBtn = $('#mobile-menu-close');
        if (!btn || !menu) return;

        function openMenu() {
            menu.classList.add('is-open');
            btn.classList.add('is-open');
            btn.setAttribute('aria-expanded', 'true');
            menu.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        }
        function closeMenu() {
            menu.classList.remove('is-open');
            btn.classList.remove('is-open');
            btn.setAttribute('aria-expanded', 'false');
            menu.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }
        on(btn, 'click', openMenu);
        on(closeBtn, 'click', closeMenu);
        // 点击菜单项后关闭
        $all('.mobile-nav-link', menu).forEach(function (link) {
            on(link, 'click', closeMenu);
        });
        // 点击遮罩关闭
        on(menu, 'click', function (e) {
            if (e.target === menu) closeMenu();
        });
        // ESC 关闭
        on(document, 'keydown', function (e) {
            if (e.key === 'Escape' && menu.classList.contains('is-open')) closeMenu();
        });
        // 暴露给外部
        window.closeMobileMenu = closeMenu;
    }

    /* ========== 点击特效（涟漪动画） ========== */
    function initClickEffect() {
        var container = $('#click-effect-container');
        if (!container) return;
        on(document, 'click', function (e) {
            // 排除交互元素
            var t = e.target;
            if (!t) return;
            if (t.closest('a, button, input, textarea, select, [role="button"], .no-ripple')) return;
            var ripple = document.createElement('div');
            ripple.className = 'click-ripple';
            ripple.style.left = e.clientX + 'px';
            ripple.style.top = e.clientY + 'px';
            container.appendChild(ripple);
            setTimeout(function () {
                if (ripple.parentNode) ripple.parentNode.removeChild(ripple);
            }, 650);
        });
    }

    /* ========== 启动画面淡出 ========== */
    function initSplashScreen() {
        var splash = $('#splash-screen');
        if (!splash) return;
        // 标记 html 已看过 splash，配合 header 里的样式
        document.documentElement.classList.add('splash-seen');
        setTimeout(function () {
            splash.classList.add('hidden');
            setTimeout(function () {
                if (splash.parentNode) splash.parentNode.removeChild(splash);
            }, 700);
        }, 1500);
    }

    /* ========== 运行时长计算（从 buildDate 开始） ========== */
    function parseBuildDate() {
        var raw = (window.SITE_BUILD_DATE) || (window.SITE_CONFIG && window.SITE_CONFIG.buildDate);
        if (!raw) return null;
        // 兼容 "2026-07-23T00:00" 这类没有时区的格式，按本地时间解析
        var d = new Date(raw);
        if (isNaN(d.getTime())) {
            // 尝试把 "T" 拆开，按本地时间构造
            var parts = String(raw).replace('T', ' ').split(/[\s:.-]/);
            if (parts.length >= 5) {
                d = new Date(+parts[0], +parts[1] - 1, +parts[2], +parts[3], +parts[4] || 0);
            }
        }
        return isNaN(d.getTime()) ? null : d;
    }
    function formatUptime(ms) {
        var s = Math.max(0, Math.floor(ms / 1000));
        var d = Math.floor(s / 86400);
        s -= d * 86400;
        var h = Math.floor(s / 3600);
        s -= h * 3600;
        var m = Math.floor(s / 60);
        s -= m * 60;
        var parts = [];
        if (d > 0) parts.push(d + '天');
        if (h > 0 || d > 0) parts.push(h + '时');
        parts.push(m + '分');
        parts.push(s + '秒');
        return parts.join(' ');
    }
    function initUptime() {
        var el = $('#site-uptime');
        if (!el) return;
        var start = parseBuildDate();
        if (!start) { el.textContent = '--'; return; }
        function update() {
            el.textContent = formatUptime(Date.now() - start.getTime());
        }
        update();
        setInterval(update, 1000);
    }

    /* ========== 全局工具箱 ========== */
    function initToolbox() {
        var backtop = $('#toolbox-backtop');
        on(backtop, 'click', function () {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
        var share = $('#toolbox-share');
        on(share, 'click', function () {
            if (navigator.share) {
                navigator.share({ title: document.title, url: location.href }).catch(function () {});
            } else if (navigator.clipboard) {
                navigator.clipboard.writeText(location.href).then(function () {
                    showToast('链接已复制', 'success');
                }, function () { showToast('复制失败', 'error'); });
            } else {
                showToast('当前环境不支持分享', 'info');
            }
        });
    }

    /* ========== 配置热更新（监听 site-config-updated 事件） ========== */
    function initConfigHotReload() {
        on(window, 'site-config-updated', function (e) {
            var detail = e && e.detail;
            if (detail && typeof detail === 'object') {
                // 合并到全局配置
                if (window.SITE_CONFIG) {
                    for (var k in detail) {
                        if (detail.hasOwnProperty(k)) window.SITE_CONFIG[k] = detail[k];
                    }
                } else {
                    window.SITE_CONFIG = detail;
                }
                showToast('站点配置已更新', 'success');
                // 通知其它模块
                try {
                    window.dispatchEvent(new CustomEvent('site-config-applied', { detail: window.SITE_CONFIG }));
                } catch (err) {}
                return;
            }
            // 没带 detail，则重新拉取（GET /api/config.php 直接返回配置对象）
            apiFetch('/api/config.php').then(function (data) {
                if (data && typeof data === 'object' && !data.error) {
                    window.SITE_CONFIG = data;
                    if (data.buildDate) window.SITE_BUILD_DATE = data.buildDate;
                    showToast('站点配置已刷新', 'success');
                    try {
                        window.dispatchEvent(new CustomEvent('site-config-applied', { detail: window.SITE_CONFIG }));
                    } catch (err) {}
                }
            }).catch(function () {
                // 静默失败，不打扰用户
            });
        });
    }

    /* ========== 暴露全局 API ========== */
    window.HaYenai = {
        $: $,
        $$: $all,
        on: on,
        apiFetch: apiFetch,
        showToast: showToast,
        applyTheme: applyTheme,
        toggleTheme: toggleTheme,
        getTheme: function () { return document.documentElement.getAttribute('data-theme') || 'light'; }
    };

    /* ========== 初始化 ========== */
    function init() {
        initThemeToggle();
        initNavbarScroll();
        initMobileMenu();
        initClickEffect();
        initSplashScreen();
        initUptime();
        initToolbox();
        initConfigHotReload();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
