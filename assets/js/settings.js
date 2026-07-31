/**
 * settings.js - 管理后台逻辑
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * 功能（与现有 API 对齐）：
 *   - Tab 切换（10个 Tab：个人名片/背景/音乐/文章/公告/项目/底部/弹幕/评论/AI煤球）
 *   - 配置保存（POST /api/config.php，返回 { success, config }）
 *   - 文章管理（列表/新建/编辑/删除，/api/posts.php，用 slug 标识）
 *   - 公告管理（POST 完整对象 / DELETE 清空，/api/announcements.php）
 *   - 项目管理（批量 POST { projects:[...] }，/api/projects.php；删除 DELETE ?id=）
 *   - 照片墙管理（上传 POST files[] / 删除 DELETE ?filename=，/api/photowall.php）
 *   - 催更计数器查看（GET /api/urge.php，返回 { count, lastUrgedAt }）
 *   - 文件上传预览
 *
 * 仅在管理后台页面（存在 #admin-app 或 .admin-tabs）初始化。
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

    /* 客户端项目缓存（批量保存需要） */
    var projectsCache = [];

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
                try { localStorage.setItem('admin-active-tab', target); } catch (e) {}
                triggerTabInit(target);
            });
        });

        var last;
        try { last = localStorage.getItem('admin-active-tab'); } catch (e) {}
        if (last) {
            var t = $('.admin-tab[data-tab="' + last + '"]');
            if (t) t.click();
        }
    }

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

    /* ========== 配置表单通用保存（POST /api/config.php 返回 { success, config }） ========== */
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
                var raw = el.value.trim();
                if (el.dataset.type === 'array') {
                    val = raw ? raw.split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean) : [];
                } else {
                    try { val = JSON.parse(raw); } catch (e) { val = raw; }
                }
            } else {
                val = el.value;
            }
            if (key.indexOf('.') >= 0) {
                var parts = key.split('.');
                var obj = data[parts[0]] = data[parts[0]] || {};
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
            if (res && res.success !== false) {
                showToast('保存成功喵~', 'success');
                if (window.SITE_CONFIG) Object.assign(window.SITE_CONFIG, data);
                try {
                    window.dispatchEvent(new CustomEvent('site-config-updated', { detail: data }));
                } catch (e) {}
            } else {
                showToast(res && res.error ? res.error : '保存失败', 'error');
            }
        }).catch(function (e) {
            showToast('保存失败：' + (e.message || e), 'error');
        }).finally(function () { setLoading(btn, false); });
    }

    function initConfigForms() {
        $all('[data-save-config]').forEach(function (btn) {
            on(btn, 'click', function () {
                var form = btn.closest('form') || btn.closest('.admin-panel');
                if (!form) { showToast('未找到表单', 'error'); return; }
                var data = collectConfig(form);
                saveConfig(data, btn);
            });
        });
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

    /* ========== 文章管理（/api/posts.php，用 slug 标识） ========== */
    function loadPostsList() {
        var list = $('#posts-list');
        if (!list) return;
        list.innerHTML = '<div class="loading-spinner" style="margin:1rem auto"></div>';
        // GET 直接返回文章数组
        apiFetch('/api/posts.php').then(function (data) {
            if (!Array.isArray(data)) data = [];
            list.innerHTML = '';
            if (data.length === 0) {
                list.innerHTML = '<p style="color:var(--text-muted);text-align:center;padding:1rem">暂无文章</p>';
                return;
            }
            data.forEach(function (post) {
                var slug = post.slug || post.id;
                var item = document.createElement('div');
                item.className = 'admin-list-item';
                item.innerHTML =
                    '<span style="flex:1">' + esc(post.title || slug || '无标题') + '</span>' +
                    '<button class="btn btn-ghost" data-edit="' + esc(slug) + '">编辑</button>' +
                    '<button class="btn btn-danger" data-del="' + esc(slug) + '">删除</button>';
                list.appendChild(item);
            });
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

    function editPost(slug) {
        var form = $('#post-edit-form');
        if (!form) { showToast('未找到编辑表单', 'error'); return; }
        // GET 单篇：?slug=xxx，直接返回文章对象
        apiFetch('/api/posts.php?slug=' + encodeURIComponent(slug)).then(function (post) {
            if (!post || post.error) { showToast('加载文章失败', 'error'); return; }
            $('#post-slug', form).value = post.slug || slug;
            $('#post-title', form).value = post.title || '';
            $('#post-description', form).value = post.description || '';
            $('#post-content', form).value = post.content || '';
            $('#post-cover', form).value = post.cover || '';
            form.style.display = 'block';
            form.scrollIntoView({ behavior: 'smooth' });
        }).catch(function () { showToast('加载文章失败', 'error'); });
    }

    function deletePost(slug, list) {
        if (!confirm('确认删除这篇文章吗？')) return;
        // DELETE ?slug=xxx
        apiFetch('/api/posts.php?slug=' + encodeURIComponent(slug), { method: 'DELETE' })
            .then(function (res) {
                if (res && res.success !== false) { showToast('已删除', 'success'); loadPostsList(); }
                else showToast(res && res.error ? res.error : '删除失败', 'error');
            }).catch(function (e) { showToast('删除失败：' + (e.message || e), 'error'); });
    }

    function initPostsManager() {
        var saveBtn = $('#post-save-btn');
        var form = $('#post-edit-form');
        on(saveBtn, 'click', function () {
            if (!form) return;
            var slug = $('#post-slug', form).value;
            var data = {
                slug: slug,
                title: $('#post-title', form).value,
                description: $('#post-description', form).value,
                content: $('#post-content', form).value,
                cover: $('#post-cover', form).value
            };
            setLoading(saveBtn, true);
            // 已有 slug → PUT 更新；否则 POST 新建
            var url = slug ? ('/api/posts.php?slug=' + encodeURIComponent(slug)) : '/api/posts.php';
            var method = slug ? 'PUT' : 'POST';
            apiFetch(url, { method: method, body: data }).then(function (res) {
                if (res && res.success !== false) {
                    showToast(slug ? '更新成功' : '新建成功', 'success');
                    form.style.display = 'none';
                    loadPostsList();
                } else {
                    showToast(res && res.error ? res.error : '保存失败', 'error');
                }
            }).catch(function (e) { showToast('保存失败：' + (e.message || e), 'error'); })
              .finally(function () { setLoading(saveBtn, false); });
        });
        var newBtn = $('#post-new-btn');
        on(newBtn, 'click', function () {
            if (!form) return;
            form.style.display = 'block';
            form.reset();
        });
    }

    /* ========== 公告管理（POST 完整对象 / DELETE 清空） ========== */
    function loadAnnouncements() {
        var form = $('#announcement-form');
        if (!form) return;
        // GET 直接返回公告对象
        apiFetch('/api/announcements.php').then(function (ann) {
            if (!ann || ann.error) return;
            var set = function (id, val) { var el = $('#' + id, form); if (el) el.value = val != null ? val : ''; };
            var setChk = function (id, val) { var el = $('#' + id, form); if (el) el.checked = !!val; };
            set('ann-content', ann.content);
            set('ann-link', ann.link);
            set('ann-style', ann.style);
            set('ann-color-from', ann.colorFrom);
            set('ann-color-to', ann.colorTo);
            set('ann-scheduled-at', ann.scheduledAt);
            setChk('ann-enabled', ann.enabled);
            setChk('ann-scheduled-enabled', ann.scheduledEnabled);
        }).catch(function () { /* 静默 */ });
    }
    function initAnnouncementsManager() {
        on($('#announcements-save-btn'), 'click', function () {
            var btn = this;
            var form = $('#announcement-form');
            if (!form) return;
            var data = {
                content: $('#ann-content', form).value,
                link: $('#ann-link', form).value,
                style: $('#ann-style', form).value,
                colorFrom: $('#ann-color-from', form).value,
                colorTo: $('#ann-color-to', form).value,
                scheduledAt: $('#ann-scheduled-at', form).value,
                enabled: !!$('#ann-enabled', form).checked,
                scheduledEnabled: !!$('#ann-scheduled-enabled', form).checked
            };
            setLoading(btn, true);
            apiFetch('/api/announcements.php', { method: 'POST', body: data })
                .then(function (res) {
                    if (res && res.success !== false) showToast('公告已保存', 'success');
                    else showToast(res && res.error ? res.error : '保存失败', 'error');
                }).catch(function (e) { showToast('保存失败：' + (e.message || e), 'error'); })
                .finally(function () { setLoading(btn, false); });
        });
        on($('#announcements-clear-btn'), 'click', function () {
            if (!confirm('确认清空公告吗？')) return;
            var btn = this;
            setLoading(btn, true);
            // 清空用 DELETE 方法
            apiFetch('/api/announcements.php', { method: 'DELETE' })
                .then(function (res) {
                    if (res && res.success !== false) {
                        showToast('已清空', 'success');
                        loadAnnouncements();
                    } else showToast(res && res.error ? res.error : '清空失败', 'error');
                }).catch(function (e) { showToast('清空失败：' + (e.message || e), 'error'); })
                .finally(function () { setLoading(btn, false); });
        });
    }

    /* ========== 项目管理（批量 POST { projects:[...] } / DELETE ?id=） ========== */
    function loadProjectsList() {
        var list = $('#projects-list');
        if (!list) return;
        list.innerHTML = '<div class="loading-spinner" style="margin:1rem auto"></div>';
        // GET 直接返回项目数组
        apiFetch('/api/projects.php').then(function (data) {
            if (!Array.isArray(data)) data = [];
            projectsCache = data; // 缓存用于批量保存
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
                on(b, 'click', function () { fillProjectForm(b.getAttribute('data-edit')); });
            });
            $all('[data-del]', list).forEach(function (b) {
                on(b, 'click', function () { deleteProject(b.getAttribute('data-del')); });
            });
        }).catch(function (e) {
            list.innerHTML = '<p style="color:var(--c-rose);text-align:center;padding:1rem">加载失败</p>';
        });
    }
    function fillProjectForm(id) {
        var p = projectsCache.filter(function (x) { return String(x.id) === String(id); })[0];
        if (!p) return;
        var form = $('#project-form');
        if (!form) return;
        $('#project-id', form).value = p.id || '';
        $('#project-name', form).value = p.name || '';
        $('#project-desc', form).value = p.description || '';
        $('#project-icon', form).value = p.icon || '';
        $('#project-github', form).value = p.githubUrl || p.github_url || '';
        $('#project-tags', form).value = Array.isArray(p.tags) ? p.tags.join(', ') : (p.tags || '');
        form.style.display = 'block';
    }
    function deleteProject(id) {
        if (!confirm('确认删除这个项目吗？')) return;
        // DELETE ?id=xxx（API 支持单条删除）
        apiFetch('/api/projects.php?id=' + encodeURIComponent(id), { method: 'DELETE' })
            .then(function (res) {
                if (res && res.success !== false) { showToast('已删除', 'success'); loadProjectsList(); }
                else showToast(res && res.error ? res.error : '删除失败', 'error');
            }).catch(function (e) { showToast('删除失败：' + (e.message || e), 'error'); });
    }
    function initProjectsManager() {
        var form = $('#project-form');
        var saveBtn = $('#project-save-btn');
        on(saveBtn, 'click', function () {
            if (!form) return;
            var id = $('#project-id', form).value;
            var proj = {
                name: $('#project-name', form).value,
                description: $('#project-desc', form).value,
                icon: $('#project-icon', form).value,
                githubUrl: $('#project-github', form).value,
                tags: $('#project-tags', form).value.split(',').map(function (s) { return s.trim(); }).filter(Boolean)
            };
            // 更新缓存：已有则替换，否则新增
            var idx = projectsCache.findIndex(function (x) { return String(x.id) === String(id); });
            if (idx >= 0) { proj.id = id; projectsCache[idx] = proj; }
            else { projectsCache.push(proj); }
            setLoading(saveBtn, true);
            // 批量保存：POST { projects: [...] }
            apiFetch('/api/projects.php', { method: 'POST', body: { projects: projectsCache } })
                .then(function (res) {
                    if (res && res.success !== false) {
                        showToast('保存成功', 'success');
                        form.style.display = 'none';
                        loadProjectsList();
                    } else showToast(res && res.error ? res.error : '保存失败', 'error');
                }).catch(function (e) { showToast('保存失败：' + (e.message || e), 'error'); })
                .finally(function () { setLoading(saveBtn, false); });
        });
        on($('#project-new-btn'), 'click', function () {
            if (!form) return;
            form.style.display = 'block';
            form.reset();
            $('#project-id', form).value = '';
        });
    }

    /* ========== 照片墙管理（POST files[] / DELETE ?filename=，/api/photowall.php） ========== */
    function loadPhotowall() {
        var grid = $('#photowall-admin-grid');
        if (!grid) return;
        grid.innerHTML = '<div class="loading-spinner" style="margin:1rem auto"></div>';
        // GET 直接返回数组 [{ filename, url, type, size, createdAt }]
        apiFetch('/api/photowall.php').then(function (data) {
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
                    '<img src="' + esc(photo.url || '') + '" alt="" loading="lazy">' +
                    '<div class="photo-overlay"><span class="photo-caption">' + esc(photo.filename || '') +
                    '<br><button class="btn btn-danger" data-del="' + esc(photo.filename || '') + '" style="margin-top:.25rem">删除</button></span></div>';
                grid.appendChild(item);
            });
            $all('[data-del]', grid).forEach(function (b) {
                on(b, 'click', function () { deletePhoto(b.getAttribute('data-del')); });
            });
        }).catch(function () {
            grid.innerHTML = '<p style="color:var(--c-rose);grid-column:1/-1;text-align:center;padding:1rem">加载失败</p>';
        });
    }
    function deletePhoto(filename) {
        if (!confirm('确认删除这张照片吗？')) return;
        // DELETE ?filename=xxx
        apiFetch('/api/photowall.php?filename=' + encodeURIComponent(filename), { method: 'DELETE' })
            .then(function (res) {
                if (res && res.success !== false) { showToast('已删除', 'success'); loadPhotowall(); }
                else showToast(res && res.error ? res.error : '删除失败', 'error');
            }).catch(function (e) { showToast('删除失败：' + (e.message || e), 'error'); });
    }
    function initPhotowallManager() {
        var input = $('#photowall-upload-input');
        var preview = $('#photowall-upload-preview');
        var uploadBtn = $('#photowall-upload-btn');

        on(input, 'change', function () {
            var files = input.files;
            if (preview) preview.innerHTML = '';
            if (!files || files.length === 0) return;
            // 预览第一张
            if (files[0].type.indexOf('image/') === 0) {
                var reader = new FileReader();
                reader.onload = function (e) {
                    var img = document.createElement('img');
                    img.className = 'upload-preview';
                    img.src = e.target.result;
                    if (preview) preview.appendChild(img);
                };
                reader.readAsDataURL(files[0]);
            }
        });

        on(uploadBtn, 'click', function () {
            var files = input && input.files;
            if (!files || files.length === 0) { showToast('请先选择文件', 'info'); return; }
            var fd = new FormData();
            // 字段名 files[]，支持多文件
            for (var i = 0; i < files.length; i++) {
                fd.append('files[]', files[i]);
            }
            setLoading(uploadBtn, true);
            // 上传到 /api/photowall.php（不是 upload.php）
            fetch('/api/photowall.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (res) { return res.json(); })
                .then(function (res) {
                    if (res && res.success !== false) {
                        var uploaded = (res.uploaded || []).length;
                        var errors = (res.errors || []).length;
                        showToast('上传成功 ' + uploaded + ' 个' + (errors ? '，失败 ' + errors + ' 个' : ''), 'success');
                        if (preview) preview.innerHTML = '';
                        if (input) input.value = '';
                        loadPhotowall();
                    } else {
                        showToast(res && res.error ? res.error : '上传失败', 'error');
                    }
                }).catch(function (e) { showToast('上传失败：' + (e.message || e), 'error'); })
                .finally(function () { setLoading(uploadBtn, false); });
        });
    }

    /* ========== 催更计数器查看（GET /api/urge.php，返回 { count, lastUrgedAt }） ========== */
    function loadUrgeCounter() {
        var el = $('#urge-counter-value');
        if (!el) return;
        apiFetch('/api/urge.php').then(function (data) {
            if (!data || data.error) { el.textContent = '--'; return; }
            el.textContent = data.count != null ? data.count : '--';
            var lastEl = $('#urge-last-time');
            if (lastEl && data.lastUrgedAt) lastEl.textContent = data.lastUrgedAt;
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
        if ($('#urge-counter-value')) loadUrgeCounter();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    window.AdminSettings = {
        loadPostsList: loadPostsList,
        loadProjectsList: loadProjectsList,
        loadPhotowall: loadPhotowall,
        loadUrgeCounter: loadUrgeCounter,
        saveConfig: saveConfig
    };
})();
