/**
 * music.js - 音乐播放器
 * 从原 Next.js 博客迁移到 InfinityFree
 *
 * MusicPlayer 类：
 *   - 播放列表管理 / 播放暂停 / 进度条 / 歌词同步
 *   - 播放模式（列表循环 / 单曲循环 / 随机）
 *   - 音量控制 + localStorage 持久化
 *   - 从 /api/music.php 与 /api/music-playlist.php 拉取数据
 *   - 网易云扫码登录（qr-key / qr-create / qr-check）
 *   - 登录状态验证（/api/login-status.php）
 *   - 浮动播放器 + 首页底部歌词栏
 *
 * 依赖：window.SITE_CONFIG（header.php 输出）
 */
(function () {
    'use strict';

    /* ========== 工具函数 ========== */
    function $(s, c) { return (c || document).querySelector(s); }
    function $all(s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); }
    function on(el, ev, fn, opts) { if (el) el.addEventListener(ev, fn, opts || false); }
    function off(el, ev, fn, opts) { if (el) el.removeEventListener(ev, fn, opts || false); }

    function apiFetch(url, options) {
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
            if (ct.indexOf('application/json') >= 0) {
                return res.json().then(function (data) {
                    if (!res.ok) {
                        var e = new Error(data.message || data.error || ('HTTP ' + res.status));
                        e.data = data; e.status = res.status; throw e;
                    }
                    return data;
                });
            }
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.text();
        });
    }

    /* ========== LRC 歌词解析 ========== */
    function parseLRC(text) {
        var lines = [];
        if (!text) return lines;
        var arr = String(text).split(/\r?\n/);
        var re = /\[(\d{1,2}):(\d{1,2})(?:[.:](\d{1,3}))?\]/g;
        arr.forEach(function (line) {
            re.lastIndex = 0;
            var m;
            var content = line;
            var times = [];
            while ((m = re.exec(line)) !== null) {
                var min = parseInt(m[1], 10);
                var sec = parseInt(m[2], 10);
                var ms = m[3] ? parseInt(m[3].padEnd(3, '0'), 10) : 0;
                times.push(min * 60 + sec + ms / 1000);
            }
            if (times.length === 0) return;
            content = line.replace(re, '').trim();
            times.forEach(function (t) {
                lines.push({ time: t, text: content });
            });
        });
        lines.sort(function (a, b) { return a.time - b.time; });
        return lines;
    }

    /* ========== 歌曲字段标准化（API 返回 name/lrc，内部统一为 title/lyric） ========== */
    function normalizeSong(s) {
        if (!s) return null;
        return {
            id: String(s.id || ''),
            title: s.name || s.title || '未知歌曲',
            artist: s.artist || '',
            cover: s.cover || '',
            url: s.url || '',
            lyric: s.lrc || s.lyric || ''
        };
    }

    /* ========== localStorage 持久化键 ========== */
    var STORE_KEY = 'hayenai-music-state-v1';

    function loadStore() {
        try { return JSON.parse(localStorage.getItem(STORE_KEY)) || {}; }
        catch (e) { return {}; }
    }
    function saveStore(state) {
        try { localStorage.setItem(STORE_KEY, JSON.stringify(state)); } catch (e) {}
    }

    /* ========== 播放模式 ========== */
    var PLAY_MODES = { LIST: 'list', SINGLE: 'single', RANDOM: 'random' };

    /* ========== MusicPlayer 类 ========== */
    function MusicPlayer(opts) {
        opts = opts || {};
        this.config = window.SITE_CONFIG || {};
        this.audio = new Audio();
        this.audio.preload = 'auto';
        this.audio.crossOrigin = 'anonymous';

        // 播放列表
        this.playlist = [];
        this.currentIndex = -1;
        this.currentSong = null;
        this.lyrics = [];
        this.currentLyricIndex = -1;

        // 播放模式与音量
        this.playMode = opts.playMode || this.config.musicPlayMode || PLAY_MODES.SINGLE;
        this.volume = (typeof this.config.musicVolume === 'number') ? this.config.musicVolume : 1;

        // 状态
        this.isPlaying = false;
        this.isLoading = false;
        this.isFloatingHidden = false;

        // 持久化状态
        this.store = loadStore();
        this._restoreState();

        this._bindAudioEvents();
        this._bindUI();
    }

    /* ---------- 状态持久化 ---------- */
    MusicPlayer.prototype._restoreState = function () {
        var s = this.store;
        if (s.playMode) this.playMode = s.playMode;
        if (typeof s.volume === 'number') {
            this.volume = s.volume;
            this.audio.volume = s.volume;
        } else {
            this.audio.volume = this.volume;
        }
        // 播放列表暂不从本地恢复歌曲对象（url 可能过期），只保留 cloudMusicIds
    };
    MusicPlayer.prototype._persist = function () {
        this.store.playMode = this.playMode;
        this.store.volume = this.volume;
        this.store.currentIndex = this.currentIndex;
        this.store.playlistIds = this.playlist.map(function (s) { return s.id; });
        saveStore(this.store);
    };

    /* ---------- 播放列表管理 ---------- */
    MusicPlayer.prototype.add = function (song, playNow) {
        if (!song || !song.id) return;
        // 去重
        var exist = this.playlist.findIndex(function (s) { return s.id === song.id; });
        if (exist < 0) this.playlist.push(song);
        this._persist();
        this._renderPlaylist();
        if (playNow) this.playById(song.id);
    };
    MusicPlayer.prototype.remove = function (index) {
        if (index < 0 || index >= this.playlist.length) return;
        var isCurrent = index === this.currentIndex;
        this.playlist.splice(index, 1);
        if (index < this.currentIndex) {
            this.currentIndex--;
        } else if (index === this.currentIndex) {
            if (this.currentIndex >= this.playlist.length) this.currentIndex = 0;
            if (this.playlist.length === 0) {
                this.currentSong = null;
                this.audio.pause();
                this.audio.removeAttribute('src');
            } else {
                this._loadCurrent(true);
            }
        }
        this._persist();
        this._renderPlaylist();
    };
    MusicPlayer.prototype.clear = function () {
        this.playlist = [];
        this.currentIndex = -1;
        this.currentSong = null;
        this.audio.pause();
        this.audio.removeAttribute('src');
        this._persist();
        this._renderPlaylist();
        this._updateFloatingUI();
    };

    /* ---------- 播放控制 ---------- */
    MusicPlayer.prototype.playById = function (id) {
        var idx = this.playlist.findIndex(function (s) { return s.id === id; });
        if (idx >= 0) { this.currentIndex = idx; this._loadCurrent(true); }
    };
    MusicPlayer.prototype.playIndex = function (index) {
        if (index < 0 || index >= this.playlist.length) return;
        this.currentIndex = index;
        this._loadCurrent(true);
    };
    MusicPlayer.prototype.play = function () {
        if (!this.currentSong) { this.next(); return; }
        var p = this.audio.play();
        if (p && p.then) p.catch(function () {});
    };
    MusicPlayer.prototype.pause = function () { this.audio.pause(); };
    MusicPlayer.prototype.togglePlay = function () {
        if (this.audio.paused) this.play();
        else this.pause();
    };
    MusicPlayer.prototype.next = function () {
        if (this.playlist.length === 0) return;
        if (this.playMode === PLAY_MODES.RANDOM) {
            this.currentIndex = Math.floor(Math.random() * this.playlist.length);
        } else {
            this.currentIndex = (this.currentIndex + 1) % this.playlist.length;
        }
        this._loadCurrent(true);
    };
    MusicPlayer.prototype.prev = function () {
        if (this.playlist.length === 0) return;
        if (this.playMode === PLAY_MODES.RANDOM) {
            this.currentIndex = Math.floor(Math.random() * this.playlist.length);
        } else {
            this.currentIndex = (this.currentIndex - 1 + this.playlist.length) % this.playlist.length;
        }
        this._loadCurrent(true);
    };

    /* ---------- 播放模式 ---------- */
    MusicPlayer.prototype.setMode = function (mode) {
        if ([PLAY_MODES.LIST, PLAY_MODES.SINGLE, PLAY_MODES.RANDOM].indexOf(mode) < 0) return;
        this.playMode = mode;
        this._persist();
        this._renderPlaylist();
    };
    MusicPlayer.prototype.cycleMode = function () {
        var order = [PLAY_MODES.LIST, PLAY_MODES.SINGLE, PLAY_MODES.RANDOM];
        var idx = order.indexOf(this.playMode);
        this.setMode(order[(idx + 1) % order.length]);
        return this.playMode;
    };

    /* ---------- 音量 ---------- */
    MusicPlayer.prototype.setVolume = function (v) {
        v = Math.max(0, Math.min(1, v));
        this.volume = v;
        this.audio.volume = v;
        this._persist();
    };

    /* ---------- 跳转 ---------- */
    MusicPlayer.prototype.seek = function (time) {
        if (!isNaN(this.audio.duration)) this.audio.currentTime = time;
    };

    /* ---------- 加载当前歌曲 ---------- */
    MusicPlayer.prototype._loadCurrent = function (autoPlay) {
        var self = this;
        if (this.currentIndex < 0 || this.currentIndex >= this.playlist.length) return;
        var song = this.playlist[this.currentIndex];
        this.currentSong = song;
        this.isLoading = true;
        this._updateFloatingUI();

        // 若缺少 url，则从 API 拉取
        var loadPromise;
        if (song.url) {
            loadPromise = Promise.resolve(song);
        } else {
            loadPromise = this.fetchSong(song.id).then(function (data) {
                Object.assign(song, data);
                return song;
            }).catch(function () { return song; });
        }

        loadPromise.then(function (s) {
            if (!s.url) {
                self.isLoading = false;
                self._updateFloatingUI();
                // 跳过无版权歌曲
                if (self.playlist.length > 1) setTimeout(function () { self.next(); }, 300);
                return;
            }
            self.audio.src = s.url;
            self.audio.load();
            self.lyrics = parseLRC(s.lyric);
            self.currentLyricIndex = -1;
            self._renderLyrics();
            if (autoPlay || (self.config.musicAutoPlay && !self._autoplayBlocked)) {
                var p = self.audio.play();
                if (p && p.then) {
                    p.then(function () { self._autoplayBlocked = false; })
                     .catch(function () { self._autoplayBlocked = true; });
                }
            }
            self.isLoading = false;
            self._updateFloatingUI();
            self._renderPlaylist();
        });
    };

    /* ---------- audio 事件绑定 ---------- */
    MusicPlayer.prototype._bindAudioEvents = function () {
        var self = this;
        on(this.audio, 'play', function () { self.isPlaying = true; self._updateFloatingUI(); });
        on(this.audio, 'pause', function () { self.isPlaying = false; self._updateFloatingUI(); });
        on(this.audio, 'ended', function () {
            if (self.playMode === PLAY_MODES.SINGLE) { self.audio.currentTime = 0; self.play(); }
            else { self.next(); }
        });
        on(this.audio, 'timeupdate', function () {
            self._updateProgress();
            self._updateLyric();
        });
        on(this.audio, 'error', function () {
            self.isLoading = false;
            self.isPlaying = false;
            self._updateFloatingUI();
        });
        on(this.audio, 'waiting', function () { self.isLoading = true; self._updateFloatingUI(); });
        on(this.audio, 'canplay', function () { self.isLoading = false; self._updateFloatingUI(); });
    };

    /* ---------- 进度更新 ---------- */
    MusicPlayer.prototype._updateProgress = function () {
        var cur = this.audio.currentTime || 0;
        var dur = this.audio.duration || 0;
        var pct = dur > 0 ? (cur / dur) * 100 : 0;

        // 完整播放器进度条
        var fill = $('.progress-fill');
        if (fill) fill.style.width = pct + '%';
        var curEl = $('.progress-current');
        if (curEl) curEl.textContent = formatTime(cur);
        var durEl = $('.progress-duration');
        if (durEl) durEl.textContent = dur > 0 ? formatTime(dur) : '--:--';

        // 浮动播放器进度条
        var fProg = $('#floating-progress');
        if (fProg) fProg.style.width = pct + '%';
    };
    function formatTime(sec) {
        sec = Math.floor(sec || 0);
        var m = Math.floor(sec / 60);
        var s = sec % 60;
        return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
    }

    /* ---------- 歌词更新 ---------- */
    MusicPlayer.prototype._updateLyric = function () {
        if (this.lyrics.length === 0) return;
        var t = this.audio.currentTime || 0;
        var idx = -1;
        for (var i = 0; i < this.lyrics.length; i++) {
            if (this.lyrics[i].time <= t) idx = i;
            else break;
        }
        if (idx === this.currentLyricIndex) return;
        this.currentLyricIndex = idx;

        // 歌词面板高亮 + 滚动
        var lines = $all('.lyric-line');
        lines.forEach(function (el, i) {
            el.classList.toggle('active', i === idx);
        });
        var activeLine = lines[idx];
        var panel = $('.lyrics-panel');
        if (activeLine && panel) {
            var top = activeLine.offsetTop - panel.clientHeight / 2 + activeLine.clientHeight / 2;
            panel.scrollTop = top;
        }

        // 浮动播放器歌词 + 底部歌词栏
        var text = idx >= 0 ? this.lyrics[idx].text : '';
        var fLyric = $('#floating-lyric');
        if (fLyric) fLyric.textContent = text;
        var barText = $('#lyric-bar-text');
        if (barText) {
            barText.textContent = text || (this.currentSong ? this.currentSong.title : '');
        }
    };

    MusicPlayer.prototype._renderLyrics = function () {
        var panel = $('.lyrics-panel');
        if (!panel) return;
        panel.innerHTML = '';
        if (this.lyrics.length === 0) {
            var empty = document.createElement('div');
            empty.className = 'lyric-line';
            empty.textContent = '暂无歌词';
            panel.appendChild(empty);
            return;
        }
        this.lyrics.forEach(function (l) {
            var el = document.createElement('div');
            el.className = 'lyric-line';
            el.textContent = l.text || '♪';
            panel.appendChild(el);
        });
    };

    MusicPlayer.prototype._renderPlaylist = function () {
        var list = $('.playlist');
        if (!list) return;
        list.innerHTML = '';
        if (this.playlist.length === 0) {
            var empty = document.createElement('div');
            empty.className = 'playlist-item';
            empty.style.justifyContent = 'center';
            empty.textContent = '播放列表为空';
            list.appendChild(empty);
            return;
        }
        var self = this;
        this.playlist.forEach(function (song, i) {
            var item = document.createElement('div');
            item.className = 'playlist-item' + (i === self.currentIndex ? ' active' : '');
            item.innerHTML =
                '<span class="playlist-item-index">' + (i + 1) + '</span>' +
                '<span class="playlist-item-title">' + esc(song.title || '未知歌曲') + '</span>' +
                '<span class="playlist-item-artist">' + esc(song.artist || '') + '</span>';
            on(item, 'click', function () { self.playIndex(i); });
            list.appendChild(item);
        });
    };

    /* ---------- 浮动播放器 UI ---------- */
    MusicPlayer.prototype._updateFloatingUI = function () {
        var fp = $('#floating-player');
        if (!fp) return;
        // 首页隐藏浮动播放器（由页面决定，这里只在有歌曲时显示）
        var isHome = document.body.classList.contains('page-home') || location.pathname === '/' || location.pathname === '/index.php';
        var shouldShow = !isHome && this.currentSong && !this.isFloatingHidden;
        fp.classList.toggle('visible', !!shouldShow);
        fp.setAttribute('aria-hidden', shouldShow ? 'false' : 'true');

        if (!this.currentSong) return;

        // 封面
        var cover = $('#floating-cover');
        if (cover) {
            if (this.currentSong.cover) cover.style.backgroundImage = 'url(' + this.currentSong.cover + ')';
            cover.classList.toggle('paused', !this.isPlaying);
        }
        // 标题
        var title = $('#floating-title');
        if (title) title.textContent = this.currentSong.title || '未知歌曲';
        // 播放按钮状态
        var playBtn = $('#floating-play-btn');
        if (playBtn) playBtn.classList.toggle('playing', this.isPlaying);

        // 歌词栏显示
        var bar = $('#lyric-bar');
        if (bar) bar.classList.toggle('visible', !!this.currentSong);
    };

    /* ---------- UI 绑定 ---------- */
    MusicPlayer.prototype._bindUI = function () {
        var self = this;
        // 浮动播放器按钮
        on($('#floating-play-btn'), 'click', function (e) { e.stopPropagation(); self.togglePlay(); });
        on($('#floating-next-btn'), 'click', function (e) { e.stopPropagation(); self.next(); });

        // 完整播放器按钮（若存在）
        on($('#player-play-btn'), 'click', function () { self.togglePlay(); });
        on($('#player-next-btn'), 'click', function () { self.next(); });
        on($('#player-prev-btn'), 'click', function () { self.prev(); });
        on($('#player-mode-btn'), 'click', function () {
            var mode = self.cycleMode();
            var label = { list: '列表循环', single: '单曲循环', random: '随机播放' }[mode] || mode;
            if (window.HaYenai && window.HaYenai.showToast) window.HaYenai.showToast(label, 'info', 1500);
        });

        // 进度条点击跳转
        var bar = $('.progress-bar');
        if (bar) {
            on(bar, 'click', function (e) {
                var rect = bar.getBoundingClientRect();
                var pct = (e.clientX - rect.left) / rect.width;
                if (self.audio.duration) self.audio.currentTime = pct * self.audio.duration;
            });
        }
        // 音量
        var vol = $('.volume-slider');
        if (vol) {
            vol.value = self.volume;
            on(vol, 'input', function () { self.setVolume(parseFloat(vol.value)); });
        }
    };

    /* ========== API：获取单首歌曲（/api/music.php?ids= 返回数组，取首项） ========== */
    MusicPlayer.prototype.fetchSong = function (id) {
        return apiFetch('/api/music.php?ids=' + encodeURIComponent(id)).then(function (data) {
            if (!Array.isArray(data) || data.length === 0) throw new Error('获取歌曲失败');
            return normalizeSong(data[0]);
        });
    };

    /* ========== API：获取歌单（返回 { id, name, cover, tracks:[...] }） ========== */
    MusicPlayer.prototype.fetchPlaylist = function (id) {
        var url = '/api/music-playlist.php';
        if (id) url += '?id=' + encodeURIComponent(id);
        return apiFetch(url).then(function (data) {
            if (data && data.tracks) {
                data.tracks = data.tracks.map(normalizeSong).filter(Boolean);
                return data;
            }
            throw new Error('获取歌单失败');
        });
    };

    /* ========== 从配置的 cloudMusicIds 初始化（批量获取） ========== */
    MusicPlayer.prototype.initFromConfig = function () {
        var self = this;
        var ids = this.config.cloudMusicIds || [];
        if (ids.length === 0) return Promise.resolve();
        // 批量拉取所有歌曲详情（/api/music.php?ids=id1,id2,id3）
        apiFetch('/api/music.php?ids=' + ids.map(encodeURIComponent).join(',')).then(function (data) {
            if (!Array.isArray(data)) return;
            data.forEach(function (s) {
                var song = normalizeSong(s);
                // 仅保留可播放的歌曲（url 非空）
                if (song && song.url) self.playlist.push(song);
            });
            self._renderPlaylist();
            if (self.playlist.length > 0 && self.currentIndex < 0) {
                self.currentIndex = 0;
                self._loadCurrent(!!self.config.musicAutoPlay);
            }
        }).catch(function () {
            // 批量失败则占位
            ids.forEach(function (id) {
                self.playlist.push({
                    id: id, title: '歌曲 ' + id + '（加载失败）',
                    artist: '', url: '', cover: '', lyric: ''
                });
            });
            self._renderPlaylist();
        });
        return Promise.resolve();
    };

    /* ========== 网易云扫码登录 ========== */
    MusicPlayer.prototype.startQRLogin = function () {
        var self = this;
        return apiFetch('/api/qr-key.php').then(function (res) {
            var key = (res && res.data && (res.data.unikey || res.data.key)) || (res && res.unikey) || (res && res.key);
            if (!key) throw new Error('获取二维码 key 失败');
            return self._createQRCode(key).then(function (qrUrl) {
                return { key: key, qrUrl: qrUrl };
            });
        });
    };
    MusicPlayer.prototype._createQRCode = function (key) {
        return apiFetch('/api/qr-create.php?key=' + encodeURIComponent(key)).then(function (res) {
            if (res && res.data && res.data.qrimg) return res.data.qrimg;
            if (res && res.data && res.data.qrurl) return res.data.qrurl;
            if (res && res.qrimg) return res.qrimg;
            if (res && res.qrurl) return res.qrurl;
            throw new Error('生成二维码失败');
        });
    };
    MusicPlayer.prototype.checkQRStatus = function (key) {
        // 返回 { code, message, cookie?, profile? }
        // code: 800 失效 / 801 等待扫码 / 802 已扫码待确认 / 803 已确认登录成功
        return apiFetch('/api/qr-check.php?key=' + encodeURIComponent(key)).then(function (res) {
            if (res && res.data) return res.data;
            return res || {};
        });
    };
    MusicPlayer.prototype.pollQRLogin = function (key, onUpdate, timeout) {
        var self = this;
        var start = Date.now();
        timeout = timeout || 120000;
        return new Promise(function (resolve, reject) {
            function poll() {
                if (Date.now() - start > timeout) { reject(new Error('二维码已过期')); return; }
                self.checkQRStatus(key).then(function (info) {
                    var code = info.code;
                    if (onUpdate) onUpdate(info);
                    if (code === 803) { resolve(info); return; }
                    if (code === 800) { reject(new Error('二维码已失效')); return; }
                    setTimeout(poll, 2000);
                }).catch(function (e) {
                    // 网络错误也继续轮询，但记录
                    setTimeout(poll, 3000);
                });
            }
            poll();
        });
    };

    /* ========== 登录状态验证 ========== */
    MusicPlayer.prototype.checkLoginStatus = function () {
        return apiFetch('/api/login-status.php').then(function (res) {
            if (res && res.data) return res.data;
            return res || {};
        });
    };

    /* ========== 工具：HTML 转义 ========== */
    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    /* ========== 实例化与初始化 ========== */
    var player = null;
    function boot() {
        if (player) return player;
        player = new MusicPlayer();
        window.HaYenaiMusic = player;
        // 默认从配置初始化播放列表
        player.initFromConfig();
        return player;
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    /* 暴露构造函数（供测试或自定义使用） */
    window.MusicPlayer = MusicPlayer;
})();
