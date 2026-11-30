<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$user = currentUser();
?>
<aside id="sidebar" class="fixed inset-y-0 left-0 z-40 w-64 bg-white border-r border-slate-200 transform transition-transform duration-200 ease-in-out lg:translate-x-0 -translate-x-full">
    <div class="flex flex-col h-full">
        <div class="flex items-center gap-3 px-6 h-16 border-b border-slate-100">
            <div class="w-8 h-8 bg-brand-600 rounded-lg flex items-center justify-center">
                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                </svg>
            </div>
            <span class="font-semibold text-slate-900 text-lg">SEO Panel</span>
        </div>

        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
            <!-- Projeler linki -->
            <a href="dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= $currentPage === 'dashboard.php' ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-100' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                Projeler
            </a>

            <!-- Proje alt menüsü — project.php'deyken $sidebarProject set edilmişse göster -->
            <?php if (!empty($sidebarProject)): ?>
            <div class="mt-1 mb-1">
                <!-- Proje adı başlık -->
                <div class="flex items-center gap-2 px-3 py-1.5 mt-1">
                    <svg class="w-3.5 h-3.5 text-slate-300 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wide truncate"><?= htmlspecialchars($sidebarProject['name']) ?></span>
                </div>
                <!-- Sekmeler -->
                <?php foreach ($sidebarProject['tabs'] as $tab):
                    $isActive = ($activeTab ?? '') === $tab['slug'];
                    $url = 'project.php?id=' . $sidebarProject['id'] . '&tab=' . $tab['slug'];
                ?>
                <a href="<?= $url ?>" class="flex items-center gap-2.5 pl-7 pr-3 py-2 rounded-lg text-sm font-medium transition-colors <?= $isActive ? 'bg-brand-50 text-brand-700' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-700' ?>">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="<?= $tab['icon'] ?>"/></svg>
                    <?= htmlspecialchars($tab['label']) ?>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if ($user && in_array($user['role'], ['admin','staff'])): ?>
            <a href="settings.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= $currentPage === 'settings.php' ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-100' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                Ayarlar
            </a>
            <a href="templates.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= $currentPage === 'templates.php' ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-100' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                Şablonlar
            </a>
            <?php endif; ?>
            <?php if ($user && in_array($user['role'], ['admin', 'staff'])): ?>
            <a href="categories.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= $currentPage === 'categories.php' ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-100' ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                Kategoriler
            </a>
            <?php endif; ?>
            <?php if ($user && $user['role'] === 'admin'): ?>
            <?php $usersOpen = in_array($currentPage, ['users.php', 'user_activity.php']); ?>
            <div>
                <button onclick="toggleSidebarGroup('usersGroup')"
                    class="w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors <?= $usersOpen ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-100' ?>">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                    <span class="flex-1 text-left">Kullanıcılar</span>
                    <svg id="usersGroupChevron" class="w-4 h-4 flex-shrink-0 transition-transform <?= $usersOpen ? 'rotate-180' : '' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div id="usersGroup" class="<?= $usersOpen ? '' : 'hidden' ?> mt-0.5 ml-4 pl-3 border-l border-slate-200 space-y-0.5">
                    <a href="users.php" class="flex items-center gap-2 px-2 py-1.5 rounded-lg text-xs font-medium transition-colors <?= $currentPage === 'users.php' ? 'bg-brand-50 text-brand-700' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-700' ?>">
                        <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        Kullanıcı Listesi
                    </a>
                    <a href="user_activity.php" class="flex items-center gap-2 px-2 py-1.5 rounded-lg text-xs font-medium transition-colors <?= $currentPage === 'user_activity.php' ? 'bg-brand-50 text-brand-700' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-700' ?>">
                        <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        Aktiviteler
                    </a>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($user && $user['role'] === 'admin'): ?>
            <a href="backup.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors text-slate-600 hover:bg-emerald-50 hover:text-emerald-700 mt-1">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                Yedek Al
            </a>
            <?php endif; ?>
        </nav>

        <div class="px-3 py-4 border-t border-slate-100">
            <div class="flex items-center gap-3 px-3 py-2">
                <div class="w-8 h-8 rounded-full bg-brand-100 flex items-center justify-center text-brand-700 text-sm font-semibold">
                    <?= mb_strtoupper(mb_substr($user['name'] ?? 'U', 0, 1)) ?>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-slate-900 truncate"><?= htmlspecialchars($user['name'] ?? '') ?></p>
                    <?php
                    $sidebarRoleLabels = ['admin'=>'Yönetici','staff'=>'SEO Personeli','company_owner'=>'Firma Yetkilisi','company_member'=>'Firma Personeli'];
                    ?>
                    <p class="text-xs text-slate-500 truncate"><?= $sidebarRoleLabels[$user['role']] ?? htmlspecialchars($user['role'] ?? '') ?></p>
                </div>
                <a href="logout.php" class="text-slate-400 hover:text-red-500 transition-colors" title="Çıkış Yap">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                </a>
            </div>
        </div>
    </div>
</aside>

<div class="lg:ml-64 min-h-screen flex flex-col relative overflow-x-hidden">

    <!-- ── FLASH BANT ─────────────────────────────────────────── -->
    <?php if (!empty($sidebarProject)): ?>
    <div id="flashBand" class="w-full text-sm px-5 py-3 flex items-center gap-3 select-none border-b border-slate-200"
         style="min-height:48px;background:#f1f5f9;color:#475569">
        <svg class="w-3.5 h-3.5 flex-shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0"/>
        </svg>
        <span id="flashBandText" class="flex-1 truncate text-slate-600">Yükleniyor...</span>
    </div>
    <script>
    // Flash bant verilerini yükle ve döngüye sok
    (function initFlashBand() {
        var projectId = <?= (int)($sidebarProject['id'] ?? 0) ?>;
        if (!projectId) return;
        var items = [];
        var idx   = 0;
        var textEl = document.getElementById('flashBandText');

        function decodeHtml(str) {
            var txt = document.createElement('textarea');
            txt.innerHTML = str;
            return txt.value;
        }

        var typeIcons = {
            'task_added':       '✚',
            'task_done':        '✓',
            'task_status':      '↻',
            'task_description': '✎',
            'task_item_added':  '◉',
            'task_note_added':  '📝',
            'milestone_done':   '🏁',
            'task_comment':     '💬',
        };

        function show() {
            if (!items.length || !textEl) return;
            var n     = items[idx % items.length];
            var icon  = typeIcons[n.type] || '•';
            textEl.style.opacity = '0';
            setTimeout(function() {
                var title = decodeHtml(n.title || '');
                var body  = decodeHtml(n.body  || '');
                var user  = n.user_name ? ' (' + decodeHtml(n.user_name) + ')' : '';
                textEl.textContent = icon + ' ' + formatTimeAgo(n.created_at) + ' — ' + title + (body ? ': ' + body : '') + user;
                textEl.style.opacity = '1';
            }, 200);
            idx++;
        }

        function formatTimeAgo(ts) {
            var d = new Date(ts.replace(' ', 'T'));
            var diff = Math.floor((Date.now() - d.getTime()) / 1000);
            if (diff < 60) return 'Az önce';
            if (diff < 3600) return Math.floor(diff/60) + ' dk önce';
            if (diff < 86400) return Math.floor(diff/3600) + ' sa önce';
            return Math.floor(diff/86400) + ' gün önce';
        }

        fetch('api/notifications.php?project_id=' + projectId + '&limit=15')
            .then(function(r) { return r.json(); })
            .then(function(data) {
                items = data.notifications || [];
                if (items.length) {
                    show();
                    setInterval(show, 5000);
                } else if (textEl) {
                    textEl.textContent = 'Henüz aktivite yok';
                }
            }).catch(function() {
                if (textEl) textEl.textContent = '';
            });
    })();
    </script>
    <style>
    #flashBandText { transition: opacity .2s ease; }
    </style>
    <?php endif; ?>

    <!-- ── İKONLAR (mesaj + zil) ───────────────────────────────── -->
    <?php if (!empty($sidebarProject)): ?>
    <div class="absolute top-0 right-5 z-50 flex items-center gap-3" id="notifBellWrap" style="height:48px">

        <!-- Mesaj ikonu -->
        <button id="msgBellBtn" onclick="toggleMsgPanel()"
            class="relative text-slate-400 hover:text-brand-600 transition-colors">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                    d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
            </svg>
            <span id="msgBadge" class="absolute -top-1 -right-1 min-w-[16px] h-4 bg-red-500 text-white text-[9px] font-bold rounded-full items-center justify-center px-1" style="display:none">0</span>
        </button>

        <!-- Mesaj paneli -->
        <div id="msgPanel" class="hidden absolute right-10 top-12 w-80 bg-white rounded-2xl border border-slate-200 shadow-xl overflow-hidden z-50">
            <div class="flex items-center px-4 py-3 border-b border-slate-100">
                <p class="text-sm font-semibold text-slate-800">Okunmamış Mesajlar</p>
            </div>
            <div id="msgList" class="max-h-80 overflow-y-auto divide-y divide-slate-50">
                <div class="px-4 py-6 text-center text-xs text-slate-300">Yükleniyor...</div>
            </div>
        </div>

        <!-- Bildirim zili -->
        <button id="notifBellBtn" onclick="toggleNotifPanel()"
            class="relative text-slate-500 hover:text-brand-600 transition-colors">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                    d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
            </svg>
            <span id="notifBadge" class="absolute -top-1 -right-1 min-w-[16px] h-4 bg-red-500 text-white text-[9px] font-bold rounded-full items-center justify-center px-1" style="display:none">0</span>
        </button>

        <!-- Bildirim paneli -->
        <div id="notifPanel" class="hidden absolute right-0 top-12 w-80 bg-white rounded-2xl border border-slate-200 shadow-xl overflow-hidden z-50">
            <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100">
                <p class="text-sm font-semibold text-slate-800">Bildirimler</p>
                <button onclick="markAllRead()" class="text-xs text-brand-600 hover:text-brand-700 font-medium">Tümünü okundu işaretle</button>
            </div>
            <div id="notifList" class="max-h-80 overflow-y-auto divide-y divide-slate-50">
                <div class="px-4 py-6 text-center text-xs text-slate-300">Yükleniyor...</div>
            </div>
        </div>
    </div>

    <script>
    var __notifProjectId = <?= (int)($sidebarProject['id'] ?? 0) ?>;
    var __notifOpen = false;
    var __msgOpen   = false;

    // ── Mesaj paneli ─────────────────────────────────────────────
    function toggleMsgPanel() {
        __msgOpen = !__msgOpen;
        document.getElementById('msgPanel').classList.toggle('hidden', !__msgOpen);
        if (__msgOpen) {
            __notifOpen = false;
            document.getElementById('notifPanel').classList.add('hidden');
            loadMsgPanel();
        }
    }

    function loadMsgPanel() {
        if (!__notifProjectId) return;
        var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        var list = document.getElementById('msgList');
        fetch('api/task_comments.php?unread_counts=1&project_id=' + __notifProjectId, {
            headers: { 'X-CSRF-Token': csrf }
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            var counts  = data.counts || {};
            var titles  = data.tasks  || {};
            var entries = Object.entries(counts).filter(function(e) { return e[1] > 0; });
            if (!entries.length) {
                list.innerHTML = '<div class="px-4 py-6 text-center text-xs text-slate-400">Okunmamış mesaj yok</div>';
                return;
            }
            list.innerHTML = entries.map(function(e) {
                var tid   = e[0];
                var count = e[1];
                var title = titles[tid] || ('Görev #' + tid);
                return '<a href="?id=' + __notifProjectId + '&tab=tasks&open_task=' + tid + '" class="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 transition-colors">'
                    + '<span class="flex-shrink-0 w-7 h-7 bg-blue-700 text-white text-xs font-bold rounded-full flex items-center justify-center">' + count + '</span>'
                    + '<p class="text-xs font-medium text-slate-800 truncate min-w-0">' + title + '</p>'
                    + '</a>';
            }).join('');
        })
        .catch(function() {
            list.innerHTML = '<div class="px-4 py-6 text-center text-xs text-slate-400">Yüklenemedi</div>';
        });
    }

    function updateMsgBadge(counts) {
        var total = Object.values(counts).reduce(function(s, v) { return s + v; }, 0);
        var badge = document.getElementById('msgBadge');
        var btn   = document.getElementById('msgBellBtn');
        if (!badge) return;
        if (total > 0) {
            badge.textContent = total;
            badge.style.display = 'flex';
            if (btn) { btn.classList.add('text-blue-700'); btn.classList.remove('text-slate-400'); }
        } else {
            badge.style.display = 'none';
            if (btn) { btn.classList.remove('text-blue-700'); btn.classList.add('text-slate-400'); }
        }
    }

    // 30sn mesaj badge polling
    (function pollMsg() {
        if (!__notifProjectId) return;
        var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        function check() {
            fetch('api/task_comments.php?unread_counts=1&project_id=' + __notifProjectId, {
                headers: { 'X-CSRF-Token': csrf }
            })
            .then(function(r) { return r.json(); })
            .then(function(d) { if (d.counts) updateMsgBadge(d.counts); })
            .catch(function() {});
        }
        check();
        setInterval(check, 30000);
    })();

    function toggleNotifPanel() {
        __notifOpen = !__notifOpen;
        document.getElementById('notifPanel').classList.toggle('hidden', !__notifOpen);
        if (__notifOpen) {
            __msgOpen = false;
            document.getElementById('msgPanel').classList.add('hidden');
            loadNotifications();
        }
    }

    document.addEventListener('click', function(e) {
        var wrap = document.getElementById('notifBellWrap');
        if (wrap && !wrap.contains(e.target)) {
            __notifOpen = false;
            var panel = document.getElementById('notifPanel');
            if (panel) panel.classList.add('hidden');
        }
    });

    function loadNotifications() {
        fetch('api/notifications.php?project_id=' + __notifProjectId + '&limit=20')
            .then(function(r) { return r.json(); })
            .then(function(data) {
                renderNotifications(data.notifications || []);
                updateBadge(data.unread_count || 0);
            });
    }

    function renderNotifications(items) {
        var list = document.getElementById('notifList');
        if (!items.length) {
            list.innerHTML = '<div class="px-4 py-6 text-center text-xs text-slate-300">Henüz bildirim yok</div>';
            return;
        }
        var typeIcons = {
            task_added:       {color:'text-blue-500',  bg:'bg-blue-50',    icon:'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'},
            task_done:        {color:'text-emerald-500',bg:'bg-emerald-50', icon:'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0'},
            issue_added:      {color:'text-red-500',   bg:'bg-red-50',     icon:'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'},
            issue_updated:    {color:'text-amber-500', bg:'bg-amber-50',   icon:'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'},
            metric_updated:   {color:'text-violet-500',bg:'bg-violet-50',  icon:'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6'},
            page_added:       {color:'text-sky-500',   bg:'bg-sky-50',     icon:'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101'},
            contract_updated: {color:'text-indigo-500',bg:'bg-indigo-50',  icon:'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'},
        };
        list.innerHTML = items.map(function(n) {
            var meta = typeIcons[n.type] || {color:'text-slate-400',bg:'bg-slate-50',icon:'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0'};
            var d = new Date(n.created_at.replace(' ','T'));
            var diff = Math.floor((Date.now()-d.getTime())/1000);
            var ago = diff<60?'Az önce':diff<3600?Math.floor(diff/60)+' dk önce':diff<86400?Math.floor(diff/3600)+' sa önce':Math.floor(diff/86400)+' gün önce';
            return '<div class="flex gap-3 px-4 py-3 hover:bg-slate-50 cursor-pointer ' + (n.is_read=='0'?'bg-brand-50/40':'') + '" onclick="markRead('+n.id+')">'
                + '<div class="w-8 h-8 rounded-xl '+meta.bg+' flex-shrink-0 flex items-center justify-center">'
                + '<svg class="w-4 h-4 '+meta.color+'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="'+meta.icon+'"/></svg></div>'
                + '<div class="flex-1 min-w-0">'
                + '<p class="text-xs font-semibold text-slate-700 leading-snug">' + n.title + '</p>'
                + (n.body ? '<p class="text-xs text-slate-400 truncate mt-0.5">' + n.body + '</p>' : '')
                + '<p class="text-xs text-slate-300 mt-1">' + ago + (n.actor_name ? ' · ' + n.actor_name : '') + '</p>'
                + '</div>'
                + (n.is_read=='0' ? '<div class="w-2 h-2 bg-brand-500 rounded-full mt-1.5 flex-shrink-0"></div>' : '')
                + '</div>';
        }).join('');
    }

    function updateBadge(count) {
        var badge = document.getElementById('notifBadge');
        if (!badge) return;
        var prev = parseInt(badge.textContent) || 0;
        if (count > 0) {
            if (count > prev) playChime();
            badge.textContent = count;
            badge.style.display = 'flex';
        } else {
            badge.style.display = 'none';
        }
    }

    function playChime() {
        try {
            var ctx = new (window.AudioContext || window.webkitAudioContext)();
            [880, 1108].forEach(function(freq, i) {
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.connect(gain); gain.connect(ctx.destination);
                osc.type = 'sine'; osc.frequency.value = freq;
                gain.gain.setValueAtTime(0, ctx.currentTime + i * 0.18);
                gain.gain.linearRampToValueAtTime(0.08, ctx.currentTime + i * 0.18 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + i * 0.18 + 0.4);
                osc.start(ctx.currentTime + i * 0.18);
                osc.stop(ctx.currentTime + i * 0.18 + 0.4);
            });
        } catch(e) {}
    }

    function markRead(id) {
        apiRequest('api/notifications.php', 'POST', {action:'mark_read', id:id, project_id:__notifProjectId});
        var el = event.currentTarget;
        if (el) {
            el.classList.remove('bg-brand-50/40');
            var dot = el.querySelector('.bg-brand-500.rounded-full');
            if (dot) dot.remove();
        }
        var badge = document.getElementById('notifBadge');
        if (badge && !badge.classList.contains('hidden')) {
            var c = parseInt(badge.textContent) - 1;
            updateBadge(Math.max(0, c));
        }
    }

    function markAllRead() {
        apiRequest('api/notifications.php', 'POST', {action:'mark_read', project_id:__notifProjectId})
            .then(function() { loadNotifications(); });
    }

    // Sayfa yüklenince badge güncelle
    document.addEventListener('DOMContentLoaded', function() {
        if (__notifProjectId) {
            fetch('api/notifications.php?project_id=' + __notifProjectId)
                .then(function(r) { return r.json(); })
                .then(function(d) { updateBadge(d.unread_count || 0); });
        }
    });
    function toggleSidebarGroup(id) {
        var el  = document.getElementById(id);
        var chv = document.getElementById(id + 'Chevron');
        if (!el) return;
        var hidden = el.classList.toggle('hidden');
        if (chv) chv.classList.toggle('rotate-180', !hidden);
    }
    </script>
    <?php endif; ?>

<script>
function toggleSidebarGroup(id) {
    var el  = document.getElementById(id);
    var chv = document.getElementById(id + 'Chevron');
    if (!el) return;
    var hidden = el.classList.toggle('hidden');
    if (chv) chv.classList.toggle('rotate-180', !hidden);
}
</script>

    <main class="flex-1 p-4 lg:p-8">
