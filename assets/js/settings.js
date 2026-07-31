/**
 * settings.js - 管理后台逻辑
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 功能：
 *   - Tab 切换（10个 Tab：个人名片/背景/音乐/文章/公告/项目/底部/弹幕/评论/AI煤球）
 *   - 配置保存（POST /api/config.php）
 *   - 文章管理（列表/新建/编辑/删除，/api/posts.php）
 *   - 公告管理（保存/清空，/api/announcements.php）
 *   - 项目管理（增删改，/api/projects.php）
 *   - 照片墙管理（上传/删除，/api/photowall.php + /api/upload.php）
 *   - 催更计数器查看（/api/urge-server.php）
 *   - 文件上传预览
 *
 * 仅在管理后台页面（存在 #admin-app）加载与初始化。
 */
(function () {
    'use strict';

    function $(s, c) { return (c || document).querySelector(s); }
    function $all(s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); }
    function on(el, ev, fn, opts) { if (el) el.addEventListener(ev, fn, opts || false); }

    /* 复用 main.js 的工具，缺失则自备 */
    function apiFetch(url, options) {
        if (window.HaYenai && window.HaYenai.apiFetch) return window.HaYenai.apiFetch(url, options);
        options = options || {};
        var merged = {
            method: options.method || 'GET',
            headers: Object.assign({ 'Accept': 'application/json' }, options.headers || {}),
            credentials: 'same-origin'
        };
        if (options.body && typeof options.body !== 'string') {
            merged.body = JSON.stringify(options.body);
            merged.headers['Content-Type'] = 'application/json';
        } else if (options.body) {
            merged.body = options.body;
        }
        return fetch(url, merged).then(function (res) {
            var ct = res.headers.get('content-type') || '';
            if (ct.indexOf('application/json') >= 0) return res.json();
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.text();
        });
    }
    function showToast(msg, type, dur) {
        if (window.HaYenai && window.HaYenai.showToast) return window.HaYenai.showToast(msg, type, dur);
        // 兜底
        var c = $('#toast-container') || (function () {
            var d = document.createElement('div'); d.id = 'toast-container'; d.className = 'toast-container';
            document.body.appendChild(d); return d;
        })();
        var t = document.createElement('div');
        t.className = 'toast ' + (type || 'info');
        t.textContent = msg; c.appendChild(t);
        setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, dur || 3000);
    }
    function setLoading(btn, loading, loadingText) {
        if (!btn) return;
        if (loading) {
            btn.dataset.originText = btn.textContent;
            btn.textContent = loadingText || '处理中...';
            btn.disabled = true;
        } else {
            btn.textContent = btn.dataset.originText || btn.textContent;
            btn.disabled = false;
        }
    }
    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    /* ========== Tab 切换 ========== */
    function initTabs() {
        var tabs = $all('.admin-tab');
        var panels = $all('.admin-panel');
        if (tabs.length === 0) return;

        tabs.forEach(function (tab) {
            on(tab, 'click', function () {
                var target = tab.dataset.tab || tab.getAttribute('data-tab');
                tabs.forEach(function (t) { t.classList.remove('active'); });
                panels.forEach(function (p) { p.classList.remove('active'); });
                tab.classList.add('active');
                var panel = $('#panel-' + target) || $('[data-panel="' + target + '"]');
                if (panel) panel.classList.add('active');
                // 记忆当前 Tab
                try { localStorage.setItem('admin-active-tab', target); } catch (e) {}
                // 触发对应模块的懒加载
                triggerTabInit(target);
            });
        });

        // 恢复上次 Tab
        var last;
        try { last = localStorage.getItem('admin-active-tab'); } catch (e) {}
        if (last) {
            var t = $('.admin-tab[data-tab="' + last + '"]');
            if (t) t.click();
        }
    }

    /* 按需初始化对应 Tab 的数据 */
    var tabInited = {};
    function triggerTabInit(name) {
        if (tabInited[name]) return;
        tabInited[name] = true;
        try {
            switch (name) {
                case 'posts':         loadPostsList(); break;
                case 'announcements': loadAnnouncements(); break;
                case 'projects':      loadProjectsList(); break;
                case 'photowall':     loadPhotowall(); break;
                case 'urge':          loadUrgeCounter(); break;
            }
        } catch (e) {}
    }

    /* ========== 配置表单通用保存 ========== */
    function collectConfig(form) {
        var data = {};
        $all('[data-config-key]', form).forEach(function (el) {
            var key = el.dataset.configKey;
            var val;
            if (el.type === 'checkbox') {
                val = el.checked;
            } else if (el.type === 'number' || el.dataset.type === 'number') {
                val = el.value === '' ? 0 : Number(el.value);
            } else if (el.dataset.type === 'array' || el.dataset.type === 'json') {
                // 文本域按行/JSON 解析
                var raw = el.value.trim();
                if (el.dataset.type === 'array') {
                    val = raw ? raw.split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean) : [];
                } else {
                    try { val = JSON.parse(raw); } catch (e) { val = raw; }
                }
            } else {
                val = el.value;
            }
            // 支持嵌套 key: icpConfig.name
            if (key.indexOf('.') >= 0) {
                var parts = key.split('.');
                var obj = data[parts[0]] = data[parts[0]] || (Array.isArray(window.SITE_CONFIG[parts[0]]) ? [] : {});
                if (typeof obj !== 'object' || obj === null) obj = data[parts[0]] = {};
                obj[parts[1]] = val;
            } else {
                data[key] = val;
            }
        });
        return data;
    }

    function saveConfig(data, btn) {
        setLoading(btn, true);
        apiFetch('/api/config.php', { method: 'POST', body: data }).then(function (res) {
            if (res && (res.success !== false)) {
                showToast('保存成功喵~', 'success');
                // 合并到全局配置并广播热更新
                if (window.SITE_CONFIG) {
                    Object.assign(window.SITE_CONFIG, data);
                }
                try {
                    window.dispatchEvent(new CustomEvent('site-config-updated', { detail: data }));
                } catch (e) {}
            } else {
                showToast(res && res.message ? res.message : '保存失败', 'error');
            }
        }).catch(function (e) {
            showToast('保存失败：' + (e.message || e), 'error');
        }).finally(function () { setLoading(btn, false); });
    }

    function initConfigForms() {
        // 所有带 data-save-config 的按钮
        $all('[data-save-config]').forEach(function (btn) {
            on(btn, 'click', function () {
                var form = btn.closest('form') || btn.closest('.admin-panel');
                if (!form) { showToast('未找到表单', 'error'); return; }
                var data = collectConfig(form);
                saveConfig(data, btn);
            });
        });
        // 加载已有配置回填
        if (window.SITE_CONFIG) fillConfigForms(window.SITE_CONFIG);
    }

    function fillConfigForms(cfg) {
        $all('[data-config-key]').forEach(function (el) {
            var key = el.dataset.configKey;
            var val = cfg;
            key.split('.').forEach(function (p) { val = val && val[p]; });
            if (val === undefined || val === null) return;
            if (el.type === 'checkbox') {
                el.checked = !!val;
            } else if (el.dataset.type === 'array') {
                el.value = Array.isArray(val) ? val.join('\n') : String(val);
            } else if (el.dataset.type === 'json') {
                el.value = typeof val === 'string' ? val : JSON.stringify(val, null, 2);
            } else {
                el.value = val;
            }
        });
    }

    /* ========== 文章管理 ========== */
    function loadPostsList() {
        var list = $('#posts-list');
        if (!list) return;
        list.innerHTML = '<div class="loading-spinner" style="margin:1rem auto"></div>';
        apiFetch('/api/posts.php').then(function (res) {
            var data = (res && res.data) || res || [];
            if (!Array.isArray(data)) data = [];
            list.innerHTML = '';
            if (data.length === 0) {
                list.innerHTML = '<p style="color:var(--text-muted);text-align:center;padding:1rem">暂无文章</p>';
                return;
            }
            data.forEach(function (post) {
                var item = document.createElement('div');
                item.className = 'admin-list-item';
                item.innerHTML =
                    '<span style="flex:1">' + esc(post.title || post.slug || '无标题') + '</span>' +
                    '<button class="btn btn-ghost" data-edit="' + esc(post.id || post.slug) + '">编辑</button>' +
                    '<button class="btn btn-danger" data-del="' + esc(post.id || post.slug) + '">删除</button>';
                list.appendChild(item);
            });
            // 绑定编辑/删除
            $all('[data-edit]', list).forEach(function (b) {
                on(b, 'click', function () { editPost(b.getAttribute('data-edit')); });
            });
            $all('[data-del]', list).forEach(function (b) {
                on(b, 'click', function () { deletePost(b.getAttribute('data-del'), list); });
            });
        }).catch(function (e) {
            list.innerHTML = '<p style="color:var(--c-rose);text-align:center;padding:1rem">加载失败：' + esc(e.message || e) + '</p>';
        });
    }

    function editPost(id) {
        var form = $('#post-edit-form');
        if (!form) { showToast('未找到编辑表单', 'error'); return; }
        apiFetch('/api/posts.php?id=' + encodeURIComponent(id)).then(function (res) {
            var post = (res && res.data) || res || {};
            $('#post-id', form).value = post.id || post.slug || id;
            $('#post-slug', form).value = post.slug || '';
            $('#post-title', form).value = post.title || '';
            $('#post-content', form).value = post.content || '';
            form.style.display = 'block';
            form.scrollIntoView({ behavior: 'smooth' });
        }).catch(function (e) { showToast('加载文章失败', 'error'); });
    }

    function deletePost(id, list) {
        if (!confirm('确认删除这篇文章吗？')) return;
        apiFetch('/api/posts.php?id=' + encodeURIComponent(id), { method: 'DELETE' })
            .then(function (res) {
                if (res && res.success !== false) { showToast('已删除', 'success'); loadPostsList(); }
                else showToast(res && res.message || '删除失败', 'error');
            }).catch(function (e) { showToast('删除失败：' + (e.message || e), 'error'); });
    }

    function initPostsManager() {
        var saveBtn = $('#post-save-btn');
        var form = $('#post-edit-form');
        on(saveBtn, 'click', function () {
            if (!form) return;
            var data = {
                id: $('#post-id', form).value,
                slug: $('#post-slug', form).value,
                title: $('#post-title', form).value,
                content: $('#post-content', form).value
            };
            setLoading(saveBtn, true);
            apiFetch('/api/posts.php', { method: 'POST', body: data }).then(function (res) {
                if (res && res.success !== false) { showToast('保存成功', 'success'); form.style.display = 'none'; loadPostsList(); }
                else showToast(res && res.message || '保存失败', 'error');
            }).catch(function (e) { showToast('保存失败：' + (e.message || e), 'error'); })
              .finally(function () { setLoading(saveBtn, false); });
        });
        var newBtn = $('#post-new-btn');
        on(newBtn, 'click', function () {
            if (!form) return;
            form.style.display = 'block';
            form.reset();
            $('#post-id', form).value = '';
        });
    }

    /* ========== 公告管理 ========== */
    function loadAnnouncements() {
        var ta = $('#announcements-text');
        if (!ta) return;
        apiFetch('/api/announcements.php').then(function (res) {
            var data = (res && res.data) || res || '';
            ta.value = typeof data === 'string' ? data : (data.text || JSON.stringify(data, null, 2));
        }).catch(function () { /* 静默 */ });
    }
    function initAnnouncementsManager() {
        on($('#announcements-save-btn'), 'click', function () {
            var btn = this;
            var text = $('#announcements-text') ? $('#announcements-text').value : '';
            setLoading(btn, true);
            apiFetch('/api/announcements.php', { method: 'POST', body: { text: text } })
                .then(function (res) {
                    if (res && res.success !== false) showToast('公告已保存', 'success');
                    else showToast(res && res.message || '保存失败', 'error');
                }).catch(function (e) { showToast('保存失败：' + (e.message || e), 'error'); })
                .finally(function () { setLoading(btn, false); });
        });
        on($('#announcements-clear-btn'), 'click', function () {
            if (!confirm('确认清空公告吗？')) return;
            var btn = this;
            setLoading(btn, true);
            apiFetch('/api/announcements.php?action=clear', { method: 'POST' })
                .then(function (res) {
                    if (res && res.success !== false) {
                        showToast('已清空', 'success');
                        if ($('#announcements-text')) $('#announcements-text').value = '';
                    } else showToast(res && res.message || '清空失败', 'error');
                }).catch(function (e) { showToast('清空失败：' + (e.message || e), 'error'); })
                .finally(function () { setLoading(btn, false); });
        });
    }

    /* ========== 项目管理 ========== */
    function loadProjectsList() {
        var list = $('#projects-list');
        if (!list) return;
        list.innerHTML = '<div class="loading-spinner" style="margin:1rem auto"></div>';
        apiFetch('/api/projects.php').then(function (res) {
            var data = (res && res.data) || res || [];
            if (!Array.isArray(data)) data = [];
            list.innerHTML = '';
            if (data.length === 0) {
                list.innerHTML = '<p style="color:var(--text-muted);text-align:center;padding:1rem">暂无项目</p>';
                return;
            }
            data.forEach(function (p) {
                var item = document.createElement('div');
                item.className = 'admin-list-item';
                item.innerHTML =
                    '<span style="flex:1">' + esc(p.name || p.title || '未命名') + '</span>' +
                    '<button class="btn btn-ghost" data-edit="' + esc(p.id) + '">编辑</button>' +
                    '<button class="btn btn-danger" data-del="' + esc(p.id) + '">删除</button>';
                list.appendChild(item);
            });
            $all('[data-edit]', list).forEach(function (b) {
                on(b, 'click', function () { fillProjectForm(b.getAttribute('data-edit'), data); });
            });
            $all('[data-del]', list).forEach(function (b) {
                on(b, 'click', function () { deleteProject(b.getAttribute('data-del')); });
            });
        }).catch(function (e) {
            list.innerHTML = '<p style="color:var(--c-rose);text-align:center;padding:1rem">加载失败：' + esc(e.message || e) + '</p>';
        });
    }
    function fillProjectForm(id, list) {
        var p = list.filter(function (x) { return String(x.id) === String(id); })[0];
        if (!p) return;
        var form = $('#project-form');
        if (!form) return;
        $('#project-id', form).value = p.id || '';
        $('#project-name', form).value = p.name || p.title || '';
        $('#project-desc', form).value = p.desc || p.description || '';
        $('#project-link', form).value = p.link || p.url || '';
        form.style.display = 'block';
    }
    function deleteProject(id) {
        if (!confirm('确认删除这个项目吗？')) return;
        apiFetch('/api/projects.php?id=' + encodeURIComponent(id), { method: 'DELETE' })
            .then(function (res) {
                if (res && res.success !== false) { showToast('已删除', 'success'); loadProjectsList(); }
                else showToast(res && res.message || '删除失败', 'error');
            }).catch(function (e) { showToast('删除失败：' + (e.message || e), 'error'); });
    }
    function initProjectsManager() {
        var form = $('#project-form');
        var saveBtn = $('#project-save-btn');
        on(saveBtn, 'click', function () {
            var data = {
                id: $('#project-id', form).value || undefined,
                name: $('#project-name', form).value,
                desc: $('#project-desc', form).value,
                link: $('#project-link', form).value
            };
            setLoading(saveBtn, true);
            apiFetch('/api/projects.php', { method: 'POST', body: data }).then(function (res) {
                if (res && res.success !== false) { showToast('保存成功', 'success'); form.style.display = 'none'; form.reset(); loadProjectsList(); }
                else showToast(res && res.message || '保存失败', 'error');
            }).catch(function (e) { showToast('保存失败：' + (e.message || e), 'error'); })
              .finally(function () { setLoading(saveBtn, false); });
        });
        on($('#project-new-btn'), 'click', function () {
            form.style.display = 'block'; form.reset();
            $('#project-id', form).value = '';
        });
    }

    /* ========== 照片墙管理（上传预览 + 删除） ========== */
    function loadPhotowall() {
        var grid = $('#photowall-admin-grid');
        if (!grid) return;
        grid.innerHTML = '<div class="loading-spinner" style="margin:1rem auto"></div>';
        apiFetch('/api/photowall.php').then(function (res) {
            var data = (res && res.data) || res || [];
            if (!Array.isArray(data)) data = [];
            grid.innerHTML = '';
            if (data.length === 0) {
                grid.innerHTML = '<p style="color:var(--text-muted);grid-column:1/-1;text-align:center;padding:1rem">暂无照片</p>';
                return;
            }
            data.forEach(function (photo) {
                var item = document.createElement('div');
                item.className = 'photo-item';
                item.innerHTML =
                    '<img src="' + esc(photo.url || photo.path || '') + '" alt="" loading="lazy">' +
                    '<div class="photo-overlay"><span class="photo-caption">' + esc(photo.caption || '') +
                    '<br><button class="btn btn-danger" data-del="' + esc(photo.id) + '" style="margin-top:.25rem">删除</button></span></div>';
                grid.appendChild(item);
            });
            $all('[data-del]', grid).forEach(function (b) {
                on(b, 'click', function () { deletePhoto(b.getAttribute('data-del')); });
            });
        }).catch(function (e) {
            grid.innerHTML = '<p style="color:var(--c-rose);grid-column:1/-1;text-align:center;padding:1rem">加载失败</p>';
        });
    }
    function deletePhoto(id) {
        if (!confirm('确认删除这张照片吗？')) return;
        apiFetch('/api/photowall.php?id=' + encodeURIComponent(id), { method: 'DELETE' })
            .then(function (res) {
                if (res && res.success !== false) { showToast('已删除', 'success'); loadPhotowall(); }
                else showToast(res && res.message || '删除失败', 'error');
            }).catch(function (e) { showToast('删除失败：' + (e.message || e), 'error'); });
    }
    function initPhotowallManager() {
        var input = $('#photowall-upload-input');
        var preview = $('#photowall-upload-preview');
        var uploadBtn = $('#photowall-upload-btn');
        var captionInput = $('#photowall-caption');
        var currentFile = null;

        on(input, 'change', function () {
            var file = input.files && input.files[0];
            currentFile = file || null;
            if (preview) preview.innerHTML = '';
            if (!file) return;
            // 预览图片
            if (file.type.indexOf('image/') === 0) {
                var reader = new FileReader();
                reader.onload = function (e) {
                    var img = document.createElement('img');
                    img.className = 'upload-preview';
                    img.src = e.target.result;
                    preview.appendChild(img);
                };
                reader.readAsDataURL(file);
            }
        });

        on(uploadBtn, 'click', function () {
            if (!currentFile) { showToast('请先选择文件', 'info'); return; }
            var fd = new FormData();
            fd.append('file', currentFile);
            if (captionInput && captionInput.value) fd.append('caption', captionInput.value);
            setLoading(uploadBtn, true);
            fetch('/api/upload.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (res) { return res.json(); })
                .then(function (res) {
                    if (res && res.success !== false && (res.data || res.url)) {
                        showToast('上传成功', 'success');
                        if (preview) preview.innerHTML = '';
                        if (input) input.value = '';
                        if (captionInput) captionInput.value = '';
                        currentFile = null;
                        // 若返回了 url，则注册到照片墙
                        var url = (res.data && (res.data.url || res.data.path)) || res.url;
                        if (url) {
                            var cap = res.caption || (captionInput ? captionInput.value : '');
                            apiFetch('/api/photowall.php', {
                                method: 'POST', body: { url: url, caption: cap }
                            }).then(function () { loadPhotowall(); }).catch(function () {});
                        } else {
                            loadPhotowall();
                        }
                    } else {
                        showToast(res && res.message || '上传失败', 'error');
                    }
                }).catch(function (e) { showToast('上传失败：' + (e.message || e), 'error'); })
                .finally(function () { setLoading(uploadBtn, false); });
        });
    }

    /* ========== 催更计数器查看 ========== */
    function loadUrgeCounter() {
        var el = $('#urge-counter-value');
        if (!el) return;
        apiFetch('/api/urge-server.php').then(function (res) {
            var data = (res && res.data) || res || {};
            var count = data.count != null ? data.count : (data.urgeCount != null ? data.urgeCount : '--');
            el.textContent = count;
            var lastEl = $('#urge-last-time');
            if (lastEl && data.lastTime) lastEl.textContent = data.lastTime;
        }).catch(function () { el.textContent = '--'; });
    }

    /* ========== 通用文件上传预览（其它 Tab 复用） ========== */
    function initUploadPreview() {
        $all('input[type="file"][data-preview-target]').forEach(function (input) {
            on(input, 'change', function () {
                var file = input.files && input.files[0];
                var target = $(input.dataset.previewTarget);
                if (!target) return;
                target.innerHTML = '';
                if (!file) return;
                if (file.type.indexOf('image/') === 0) {
                    var r = new FileReader();
                    r.onload = function (e) {
                        var img = document.createElement('img');
                        img.className = 'upload-preview';
                        img.src = e.target.result;
                        target.appendChild(img);
                    };
                    r.readAsDataURL(file);
                }
            });
        });
    }

    /* ========== 初始化入口 ========== */
    function init() {
        // 仅在管理后台初始化
        if (!$('#admin-app') && !$('.admin-tabs')) return;
        initTabs();
        initConfigForms();
        initPostsManager();
        initAnnouncementsManager();
        initProjectsManager();
        initPhotowallManager();
        initUploadPreview();
        // 催更计数器若默认可见则立即加载
        if ($('#urge-counter-value')) loadUrgeCounter();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // 暴露给外部调试
    window.AdminSettings = {
        loadPostsList: loadPostsList,
        loadProjectsList: loadProjectsList,
        loadPhotowall: loadPhotowall,
        loadUrgeCounter: loadUrgeCounter,
        saveConfig: saveConfig
    };
})();
