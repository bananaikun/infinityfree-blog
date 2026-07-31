/**
 * danmaku.js - 弹幕背景
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 从配置读取弹幕列表，创建从右向左滚动的弹幕元素，
 * 随机垂直位置 / 速度 / 颜色。
 *
 * 依赖：window.SITE_CONFIG.danmakuList（header.php 输出）
 */
(function () {
    'use strict';

    function $(s, c) { return (c || document).querySelector(s); }

    // 弹幕可选颜色（亮色模式下偏柔和，暗色更暗）
    var COLORS_LIGHT = [
        'rgba(255, 255, 255, 0.35)',
        'rgba(99, 102, 241, 0.4)',
        'rgba(168, 85, 247, 0.4)',
        'rgba(236, 72, 153, 0.4)',
        'rgba(34, 211, 238, 0.4)'
    ];
    var COLORS_DARK = [
        'rgba(255, 255, 255, 0.12)',
        'rgba(129, 140, 248, 0.18)',
        'rgba(192, 132, 252, 0.18)',
        'rgba(244, 114, 182, 0.18)',
        'rgba(34, 211, 238, 0.18)'
    ];

    var COUNT = 15;          // 弹幕数量
    var MIN_TOP = 10;        // 最低垂直位置（百分比）
    var MAX_TOP = 90;        // 最高垂直位置
    var MIN_DURATION = 25;   // 最短滚动时长（秒）
    var MAX_DURATION = 45;   // 最长滚动时长
    var MAX_DELAY = 20;      // 最大延迟（秒）

    function rand(min, max) { return Math.random() * (max - min) + min; }
    function pick(arr) { return arr[Math.floor(Math.random() * arr.length)]; }

    function getDanmakuList() {
        var cfg = window.SITE_CONFIG || {};
        var list = cfg.danmakuList || [];
        if (!Array.isArray(list) || list.length === 0) {
            // 默认兜底弹幕
            list = ['在干嘛呢？', '前方高能反应！', 'BUG 修复进度 99%', '今天背单词了吗？', '写算法中', '睡大觉中'];
        }
        return list;
    }

    function getColors() {
        var theme = document.documentElement.getAttribute('data-theme') || 'light';
        return theme === 'dark' ? COLORS_DARK : COLORS_LIGHT;
    }

    function createDanmaku(container, text, colors) {
        var el = document.createElement('div');
        el.className = 'danmaku-item';
        el.textContent = text;
        el.style.top = rand(MIN_TOP, MAX_TOP) + '%';
        el.style.color = pick(colors);
        el.style.fontSize = rand(0.9, 1.4).toFixed(2) + 'rem';
        el.style.animationDuration = rand(MIN_DURATION, MAX_DURATION).toFixed(2) + 's';
        el.style.animationDelay = rand(0, MAX_DELAY).toFixed(2) + 's';
        el.style.opacity = rand(0.5, 1).toFixed(2);
        container.appendChild(el);
        return el;
    }

    function init() {
        var container = $('#danmaku-container');
        if (!container) return;
        // 手机端不渲染弹幕（CSS 已隐藏，这里也跳过节省性能）
        if (window.matchMedia && window.matchMedia('(max-width: 768px)').matches) return;

        var list = getDanmakuList();
        if (list.length === 0) return;

        var colors = getColors();
        container.innerHTML = '';

        for (var i = 0; i < COUNT; i++) {
            createDanmaku(container, pick(list), colors);
        }

        // 主题切换时重渲染颜色
        window.addEventListener('theme-changed', function () {
            var newColors = getColors();
            var items = container.querySelectorAll('.danmaku-item');
            items.forEach(function (el) { el.style.color = pick(newColors); });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
