<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$user = currentUser();
$isSeoTeam = in_array($user['role'] ?? '', ['admin', 'staff']);
$isAdmin   = ($user['role'] ?? '') === 'admin';
$roleLabels = ['admin'=>'Yönetici','staff'=>'SEO Personeli','company_owner'=>'Firma Yetkilisi','company_member'=>'Firma Personeli'];
?>

<!-- ── ANA NAVBAR ──────────────────────────────────────────────── -->
<nav class="fixed top-0 left-0 right-0 z-50 bg-white border-b border-slate-200" style="height:56px">
    <div class="flex items-center h-full px-4 gap-4">

        <!-- Logo -->
        <a href="dashboard.php" class="flex items-center gap-2 flex-shrink-0">
            <div class="w-7 h-7 bg-brand-600 rounded-lg flex items-center justify-center">
                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                </svg>
            </div>
            <span class="font-bold text-slate-900 text-sm hidden sm:block">SEO Panel</span>
        </a>

        <div class="w-px h-5 bg-slate-200 flex-shrink-0"></div>

        <!-- Ana menü öğeleri -->
        <div class="flex items-center gap-1 flex-1 min-w-0">

            <!-- Projeler -->
            <a href="dashboard.php"
               class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm font-medium transition-colors <?= $currentPage === 'dashboard.php' ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-100' ?>">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                <span>Projeler</span>
            </a>

            <?php if ($isSeoTeam): ?>
            <!-- Yönetim dropdown -->
            <div class="relative" id="mgmtDropdownWrap">
                <?php $mgmtActive = in_array($currentPage, ['settings.php','templates.php','categories.php','users.php','user_activity.php','backup.php']); ?>
                <button onclick="toggleNavDropdown('mgmtDropdown')"
                    class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm font-medium transition-colors <?= $mgmtActive ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-100' ?>">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span>Yönetim</span>
                    <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div id="mgmtDropdown" class="hidden absolute left-0 top-full mt-1 w-48 bg-white rounded-xl border border-slate-200 shadow-lg overflow-hidden py-1 z-50">
                    <a href="settings.php" class="flex items-center gap-2.5 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 <?= $currentPage==='settings.php'?'text-brand-700 bg-brand-50':'' ?>">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/></svg>
                        Ayarlar
                    </a>
                    <a href="templates.php" class="flex items-center gap-2.5 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 <?= $currentPage==='templates.php'?'text-brand-700 bg-brand-50':'' ?>">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                        Şablonlar
                    </a>
                    <a href="categories.php" class="flex items-center gap-2.5 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 <?= $currentPage==='categories.php'?'text-brand-700 bg-brand-50':'' ?>">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                        Kategoriler
                    </a>
                    <?php if ($isAdmin): ?>
                    <div class="h-px bg-slate-100 my-1"></div>
                    <a href="users.php" class="flex items-center gap-2.5 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 <?= $currentPage==='users.php'?'text-brand-700 bg-brand-50':'' ?>">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        Kullanıcılar
                    </a>
                    <a href="user_activity.php" class="flex items-center gap-2.5 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 <?= $currentPage==='user_activity.php'?'text-brand-700 bg-brand-50':'' ?>">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        Aktiviteler
                    </a>
                    <a href="backup.php" class="flex items-center gap-2.5 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        Yedek Al
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Sağ: Bildirimler + Kullanıcı -->
        <div class="flex items-center gap-2 flex-shrink-0">

            <?php if (!empty($sidebarProject)): ?>
            <!-- Mesaj ikonu -->
            <button id="msgBellBtn" onclick="toggleMsgPanel()" class="relative p-1.5 text-slate-400 hover:text-brand-600 rounded-lg hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                </svg>
                <span id="msgBadge" class="absolute -top-0.5 -right-0.5 min-w-[16px] h-4 bg-red-500 text-white text-[9px] font-bold rounded-full items-center justify-center px-1" style="display:none">0</span>
            </button>

            <!-- Bildirim zili -->
            <button id="notifBellBtn" onclick="toggleNotifPanel()" class="relative p-1.5 text-slate-400 hover:text-brand-600 rounded-lg hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                </svg>
                <span id="notifBadge" class="absolute -top-0.5 -right-0.5 min-w-[16px] h-4 bg-red-500 text-white text-[9px] font-bold rounded-full items-center justify-center px-1" style="display:none">0</span>
            </button>
            <?php endif; ?>

            <!-- Kullanıcı dropdown -->
            <div class="relative" id="userDropdownWrap">
                <button onclick="toggleNavDropdown('userDropdown')"
                    class="flex items-center gap-2 px-2 py-1.5 rounded-lg hover:bg-slate-100 transition-colors">
                    <div class="w-7 h-7 rounded-full bg-brand-100 flex items-center justify-center text-brand-700 text-xs font-bold flex-shrink-0">
                        <?= mb_strtoupper(mb_substr($user['name'] ?? 'U', 0, 1)) ?>
                    </div>
                    <span class="text-sm font-medium text-slate-700 hidden md:block max-w-[120px] truncate"><?= htmlspecialchars($user['name'] ?? '') ?></span>
                    <svg class="w-3.5 h-3.5 text-slate-400 hidden md:block" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div id="userDropdown" class="hidden absolute right-0 top-full mt-1 w-48 bg-white rounded-xl border border-slate-200 shadow-lg overflow-hidden py-1 z-50">
                    <div class="px-3 py-2 border-b border-slate-100">
                        <p class="text-xs font-semibold text-slate-800 truncate"><?= htmlspecialchars($user['name'] ?? '') ?></p>
                        <p class="text-xs text-slate-400"><?= $roleLabels[$user['role']] ?? '' ?></p>
                    </div>
                    <a href="logout.php" class="flex items-center gap-2.5 px-3 py-2 text-sm text-red-600 hover:bg-red-50 mt-1">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                        Çıkış Yap
                    </a>
                </div>
            </div>
        </div>
    </div>
</nav>

<!-- Mesaj paneli -->
<?php if (!empty($sidebarProject)): ?>
<div id="msgPanel" class="hidden fixed right-4 z-50 w-80 bg-white rounded-2xl border border-slate-200 shadow-xl overflow-hidden" style="top:60px">
    <div class="flex items-center px-4 py-3 border-b border-slate-100">
        <p class="text-sm font-semibold text-slate-800">Okunmamış Mesajlar</p>
    </div>
    <div id="msgList" class="max-h-80 overflow-y-auto divide-y divide-slate-50">
        <div class="px-4 py-6 text-center text-xs text-slate-300">Yükleniyor...</div>
    </div>
</div>

<!-- Bildirim paneli -->
<div id="notifPanel" class="hidden fixed right-4 z-50 w-80 bg-white rounded-2xl border border-slate-200 shadow-xl overflow-hidden" style="top:60px">
    <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100">
        <p class="text-sm font-semibold text-slate-800">Bildirimler</p>
        <button onclick="markAllRead()" class="text-xs text-brand-600 hover:text-brand-700 font-medium">Tümünü okundu işaretle</button>
    </div>
    <div id="notifList" class="max-h-80 overflow-y-auto divide-y divide-slate-50">
        <div class="px-4 py-6 text-center text-xs text-slate-300">Yükleniyor...</div>
    </div>
</div>
<?php endif; ?>

<!-- Proje sub-navbar -->
<?php if (!empty($sidebarProject)): ?>
<div class="fixed left-0 right-0 z-40 bg-white border-b border-slate-100 shadow-sm" style="top:56px">
    <div class="flex items-center gap-1 px-4 overflow-x-auto" style="height:44px;scrollbar-width:none">
        <a href="dashboard.php" class="flex items-center gap-1 px-2 py-1 text-slate-400 hover:text-slate-600 rounded transition-colors flex-shrink-0" title="Projelere Dön">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        </a>
        <div class="w-px h-4 bg-slate-200 flex-shrink-0"></div>
        <span class="text-xs font-semibold text-slate-500 px-2 flex-shrink-0 max-w-[140px] truncate"><?= htmlspecialchars($sidebarProject['name']) ?></span>
        <div class="w-px h-4 bg-slate-200 flex-shrink-0"></div>
        <?php foreach ($sidebarProject['tabs'] as $tab):
            $isActive = ($activeTab ?? '') === $tab['slug'];
            $url = 'project.php?id=' . $sidebarProject['id'] . '&tab=' . $tab['slug'];
        ?>
        <a href="<?= $url ?>"
           class="flex items-center gap-1.5 px-3 text-xs font-medium whitespace-nowrap transition-colors border-b-2 flex-shrink-0 <?= $isActive ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300' ?>"
           style="height:44px">
            <?= htmlspecialchars($tab['label']) ?>
        </a>
        <?php endforeach; ?>
        <!-- Aksiyon butonları — aktif sekmeye göre -->
        <?php if (!empty($sidebarProject) && isset($activeTab) && isset($isSeoTeam)): ?>
        <div class="flex items-center gap-1.5 ml-auto flex-shrink-0 pl-3">
            <?php if ($activeTab === 'tasks' && $isSeoTeam): ?>
            <button onclick="openCreatePhaseModal()" class="inline-flex items-center gap-1 bg-white border border-slate-200 hover:border-brand-300 text-slate-600 font-medium py-1 px-2.5 rounded-lg text-xs transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>
                Faz
            </button>
            <button onclick="openModal('createMilestoneModal')" class="inline-flex items-center gap-1 bg-white border border-slate-200 hover:border-brand-300 text-slate-600 font-medium py-1 px-2.5 rounded-lg text-xs transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/></svg>
                Milestone
            </button>
            <button onclick="openModal('createTaskModal')" class="inline-flex items-center gap-1 bg-brand-600 hover:bg-brand-700 text-white font-medium py-1 px-2.5 rounded-lg text-xs transition-colors shadow-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Yeni Görev
            </button>
            <?php elseif ($activeTab === 'company_tasks'): ?>
            <button onclick="openModal('createTaskModal')" class="inline-flex items-center gap-1 bg-brand-600 hover:bg-brand-700 text-white font-medium py-1 px-2.5 rounded-lg text-xs transition-colors shadow-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Yeni Görev
            </button>
            <?php elseif ($activeTab === 'pages' && $isSeoTeam): ?>
            <button onclick="openModal('createTargetPageModal')" class="inline-flex items-center gap-1 bg-brand-600 hover:bg-brand-700 text-white font-medium py-1 px-2.5 rounded-lg text-xs transition-colors shadow-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Hedef Sayfa
            </button>
            <?php elseif ($activeTab === 'issues' && $isSeoTeam): ?>
            <button onclick="openIssueModal('create')" class="inline-flex items-center gap-1 bg-red-600 hover:bg-red-700 text-white font-medium py-1 px-2.5 rounded-lg text-xs transition-colors shadow-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Sorun Ekle
            </button>
            <?php elseif ($activeTab === 'metrics' && $isSeoTeam): ?>
            <button onclick="openMetricModal()" class="inline-flex items-center gap-1 bg-brand-600 hover:bg-brand-700 text-white font-medium py-1 px-2.5 rounded-lg text-xs transition-colors shadow-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Veri Ekle
            </button>
            <?php elseif ($activeTab === 'notes'): ?>
            <button onclick="openNoteModal()" class="inline-flex items-center gap-1 bg-brand-600 hover:bg-brand-700 text-white font-medium py-1 px-2.5 rounded-lg text-xs transition-colors shadow-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Yeni Not
            </button>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Dropdown & notification JS -->
<script>
function toggleNavDropdown(id) {
    var all = ['mgmtDropdown', 'userDropdown'];
    all.forEach(function(d) {
        if (d !== id) document.getElementById(d)?.classList.add('hidden');
    });
    document.getElementById(id)?.classList.toggle('hidden');
}
document.addEventListener('click', function(e) {
    if (!e.target.closest('#mgmtDropdownWrap')) document.getElementById('mgmtDropdown')?.classList.add('hidden');
    if (!e.target.closest('#userDropdownWrap')) document.getElementById('userDropdown')?.classList.add('hidden');
    if (!e.target.closest('#msgBellBtn') && !e.target.closest('#msgPanel')) document.getElementById('msgPanel')?.classList.add('hidden');
    if (!e.target.closest('#notifBellBtn') && !e.target.closest('#notifPanel')) document.getElementById('notifPanel')?.classList.add('hidden');
});
</script>

<?php if (!empty($sidebarProject)): ?>
<script>
var __notifProjectId = <?= (int)($sidebarProject['id'] ?? 0) ?>;
var __notifOpen = false;
var __msgOpen   = false;
</script>
<?php else: ?>
<script>var __notifProjectId = 0;</script>
<?php endif; ?>

<?php if (!empty($sidebarProject)): ?>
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

<!-- İçerik alanı başlangıcı -->
<div class="min-h-screen flex flex-col" style="padding-top:<?= !empty($sidebarProject) ? '100px' : '56px' ?>">
<main class="flex-1 p-4 lg:p-6">
