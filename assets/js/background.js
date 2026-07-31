/**
 * background.js - 背景轮播
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 从配置读取背景图片列表，定时切换（淡入淡出），
 * 支持背景模糊 / 暗化 / 渐变模式。
 *
 * 依赖：window.SITE_CONFIG（header.php 输出）
 */
(function () {
    'use strict';

    function $(s, c) { return (c || document).querySelector(s); }

    function getConfig() {
        return window.SITE_CONFIG || {};
    }

    function isVideo(url) {
        var lower = String(url || '').toLowerCase();
        return lower.endsWith('.mp4') || lower.endsWith('.webm') || lower.endsWith('.ogg');
    }

    /**
     * 渲染背景层
     * @param {HTMLElement} container  #bg-slider 容器
     * @param {Array} items  背景项 [{url, type}]
     */
    function renderSlides(container, items) {
        container.innerHTML = '';
        items.forEach(function (item, i) {
            var slide = document.createElement('div');
            slide.className = 'bg-slide' + (i === 0 ? ' active' : '');
            if (item.type === 'video') {
                var v = document.createElement('video');
                v.src = item.url;
                v.autoplay = true; v.loop = true; v.muted = true; v.playsInline = true;
                v.style.width = '100%'; v.style.height = '100%';
                v.style.objectFit = 'cover';
                v.preload = 'auto';
                slide.appendChild(v);
            } else {
                slide.style.backgroundImage = 'url(' + item.url + ')';
            }
            container.appendChild(slide);
        });
    }

    function applyEffects(container, blur, dim) {
        if (blur > 0) {
            container.style.filter = 'blur(' + blur + 'px)';
            // 模糊后边缘会透，稍微放大补偿
            container.style.transform = 'scale(1.05)';
        }
        if (dim > 0) {
            var overlay = document.createElement('div');
            overlay.className = 'bg-dim-overlay';
            overlay.style.cssText = 'position:absolute;inset:0;background:rgba(0,0,0,' + dim + ');pointer-events:none;';
            container.appendChild(overlay);
        }
    }

    function startSlider(container, items, interval) {
        if (items.length <= 1) return;
        var index = 0;
        var slides = container.querySelectorAll('.bg-slide');
        // visibility 优化：仅当前与相邻可见，避免多层叠加卡顿
        function updateVisibility() {
            slides.forEach(function (el, i) {
                var near = Math.abs(i - index) <= 1;
                var wrap = (i === 0 && index === slides.length - 1) || (i === slides.length - 1 && index === 0);
                el.style.visibility = (near || wrap) ? 'visible' : 'hidden';
            });
        }
        updateVisibility();
        return setInterval(function () {
            slides[index] && slides[index].classList.remove('active');
            index = (index + 1) % items.length;
            slides[index] && slides[index].classList.add('active');
            updateVisibility();
        }, Math.max(3000, interval || 10000));
    }

    function init() {
        var cfg = getConfig();

        // 渐变背景模式：不用图片轮播
        if (cfg.useGradient) {
            document.body.classList.add('gradient-mode');
            return;
        }

        var container = $('#bg-slider');
        if (!container) return;

        var rawBgs = cfg.bgImages || [];
        if (!Array.isArray(rawBgs) || rawBgs.length === 0) return;

        // 解析类型
        var items = rawBgs.map(function (url) {
            return { url: url, type: isVideo(url) ? 'video' : 'image' };
        });

        renderSlides(container, items);

        // 应用模糊 / 暗度
        applyEffects(container, cfg.bgBlur || 0, cfg.bgDim || 0);

        // 自动轮播
        var bgToggle = cfg.bgToggle !== false;
        var bgInterval = cfg.bgInterval || 10000;
        var timer = null;
        if (bgToggle) {
            timer = startSlider(container, items, bgInterval);
        }

        // 配置热更新：收到新配置时重新渲染
        window.addEventListener('site-config-applied', function (e) {
            var newCfg = (e && e.detail) || window.SITE_CONFIG || {};
            if (newCfg.useGradient) {
                if (timer) { clearInterval(timer); timer = null; }
                container.innerHTML = '';
                document.body.classList.add('gradient-mode');
                return;
            }
            document.body.classList.remove('gradient-mode');

            var newBgs = newCfg.bgImages || [];
            // 列表变化才重渲染
            if (JSON.stringify(newBgs) !== JSON.stringify(rawBgs)) {
                rawBgs = newBgs;
                items = rawBgs.map(function (url) {
                    return { url: url, type: isVideo(url) ? 'video' : 'image' };
                });
                if (timer) { clearInterval(timer); timer = null; }
                renderSlides(container, items);
                applyEffects(container, newCfg.bgBlur || 0, newCfg.bgDim || 0);
                if (newCfg.bgToggle !== false) {
                    timer = startSlider(container, items, newCfg.bgInterval || 10000);
                }
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
