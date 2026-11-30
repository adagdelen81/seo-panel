<?php
// includes/tabs/tab_tasks.php
// Kanban görünümü: Faz şeridi + Durum sütunları (Model C)
?>

<?php
// ── VERİ HAZIRLAMA ───────────────────────────────────────────────
$filteredTasks = $tasks;
if (isset($_GET['status']) && $_GET['status'] !== '') {
    $filteredTasks = array_filter($tasks, fn($t) => $t['status'] === $_GET['status']);
}
if (isset($_GET['cat']) && $_GET['cat'] !== '') {
    $filteredTasks = array_filter($filteredTasks, fn($t) => $t['category_id'] == $_GET['cat']);
}

// Kanban sütunları — 3 temel durum gösterilir; iptal edildi kenara alınır
$kanbanCols = [
    'beklemede'   => ['label' => 'Yapılacak',   'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',       'color' => 'slate'],
    'ilerliyor'   => ['label' => 'Devam Ediyor', 'icon' => 'M13 10V3L4 14h7v7l9-11h-7z',                        'color' => 'blue'],
    'durduruldu'  => ['label' => 'Beklemede',    'icon' => 'M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z',    'color' => 'amber'],
    'tamamlandı'  => ['label' => 'Tamamlandı',   'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z',   'color' => 'emerald'],
];
// iptal edildi + bilinmeyenler → ek sütun gerekirse göster
$extraStatuses = array_diff(array_keys(array_count_values(array_column($tasks, 'status'))), array_keys($kanbanCols));

// Faz haritası
$phaseMap  = [];
foreach ($phases as $ph) { $phaseMap[$ph['id']] = $ph; }

// Milestone → Faz grupla
$msInPhase = []; // phase_id => [milestones]
$msNoPhase = []; // faz ataması olmayan milestones
foreach ($milestones as $ms) {
    if (!empty($ms['phase_id']) && isset($phaseMap[$ms['phase_id']])) {
        $msInPhase[$ms['phase_id']][] = $ms;
    } else {
        $msNoPhase[] = $ms;
    }
}

// Görevleri milestone_id bazlı grupla
$tasksByMilestone = [];
$noMilestoneTasks = [];
foreach ($filteredTasks as $task) {
    $msId = $task['milestone_id'] ?? null;
    if (!$msId || !isset($milestoneMap[$msId])) {
        $noMilestoneTasks[] = $task;
    } else {
        $tasksByMilestone[$msId][] = $task;
    }
}

// Faz tamamlanma oranı (görev bazlı)
function phaseDonePercent(array $phaseMilestones, array $tasksByMs): int {
    $total = $done = 0;
    foreach ($phaseMilestones as $ms) {
        $t = $tasksByMs[$ms['id']] ?? [];
        $total += count($t);
        $done  += count(array_filter($t, fn($x) => $x['status'] === 'tamamlandı'));
    }
    return $total > 0 ? (int)round($done / $total * 100) : 0;
}

// Renk sınıfları yardımcısı
function colColors(string $color): array {
    return match($color) {
        'blue'    => ['head' => 'bg-blue-50 border-blue-200',    'dot' => 'bg-blue-500',    'txt' => 'text-blue-700',    'badge' => 'bg-blue-100 text-blue-700'],
        'amber'   => ['head' => 'bg-amber-50 border-amber-200',  'dot' => 'bg-amber-400',   'txt' => 'text-amber-700',   'badge' => 'bg-amber-100 text-amber-700'],
        'emerald' => ['head' => 'bg-emerald-50 border-emerald-200','dot'=> 'bg-emerald-500', 'txt' => 'text-emerald-700', 'badge' => 'bg-emerald-100 text-emerald-700'],
        default   => ['head' => 'bg-slate-50 border-slate-200',  'dot' => 'bg-slate-400',   'txt' => 'text-slate-600',   'badge' => 'bg-slate-100 text-slate-600'],
    };
}
?>

<!-- ── ÜST ARAÇ ÇUBUĞU ─────────────────────────────────────────── -->
<div class="flex flex-wrap items-center gap-2 mb-5">

    <?php if ($showCompanyTasks): ?>
    <a href="?id=<?= $projectId ?>&tab=company_tasks"
        class="inline-flex items-center gap-2 text-xs font-semibold px-2.5 py-1.5 rounded-full border transition-all bg-white text-slate-500 border-slate-200 hover:border-brand-300 hover:text-brand-600"
        title="Firma görevlerine geç">
        <span class="relative inline-flex w-8 h-4 rounded-full bg-slate-200 flex-shrink-0">
            <span class="absolute top-0.5 left-0.5 w-3 h-3 bg-white rounded-full shadow-sm transition-transform translate-x-0"></span>
            <span class="absolute inset-0 rounded-full animate-ping bg-brand-400 opacity-20"></span>
        </span>
        Firma Görevleri
    </a>
    <?php endif; ?>

    <!-- Kategori filtresi -->
    <?php if (!empty($categories)): ?>
    <select id="kanbanCatFilter" onchange="applyKanbanFilter()"
        class="text-xs border border-slate-200 rounded-full px-3 py-1.5 bg-white text-slate-600 hover:border-brand-300 focus:outline-none focus:ring-2 focus:ring-brand-300 cursor-pointer">
        <option value="">Tüm Kategoriler (<?= count($filteredTasks) ?>)</option>
        <?php foreach ($categories as $cat):
            $catCount = count(array_filter($filteredTasks, fn($t) => $t['category_id'] == $cat['id']));
            $sel = ($_GET['cat'] ?? '') == $cat['id'] ? 'selected' : '';
        ?>
        <option value="<?= $cat['id'] ?>" <?= $sel ?>><?= htmlspecialchars($cat['name']) ?> (<?= $catCount ?>)</option>
        <?php endforeach; ?>
    </select>
    <?php endif; ?>

    <!-- Görünüm toggle: Liste ↔ Kanban -->
    <div class="ml-auto flex items-center gap-1 bg-slate-100 rounded-full p-0.5">
        <a href="?id=<?= $projectId ?>&tab=tasks&view=list<?= isset($_GET['cat']) ? '&cat='.$_GET['cat'] : '' ?>"
            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-xs font-medium transition-colors <?= ($_GET['view'] ?? '') === 'list' ? 'bg-white text-slate-700 shadow-sm' : 'text-slate-500 hover:text-slate-700' ?>">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
            Liste
        </a>
        <a href="?id=<?= $projectId ?>&tab=tasks&view=board<?= isset($_GET['cat']) ? '&cat='.$_GET['cat'] : '' ?>"
            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-xs font-medium transition-colors <?= ($_GET['view'] ?? 'board') !== 'list' ? 'bg-white text-slate-700 shadow-sm' : 'text-slate-500 hover:text-slate-700' ?>">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/></svg>
            Pano
        </a>
    </div>
</div>

<?php if (empty($filteredTasks)): ?>
<div class="text-center py-20">
    <svg class="w-16 h-16 text-slate-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
    <p class="text-slate-500 text-lg">Henüz görev bulunmuyor</p>
    <p class="text-slate-400 text-sm mt-1">Yeni bir görev ekleyerek başlayın</p>
</div>
<?php elseif (($_GET['view'] ?? 'board') === 'list'): ?>

<?php // ── LİSTE GÖRÜNÜMÜ (eski tab_tasks_list_backup.php mantığı) ── ?>
<?php include __DIR__ . '/tab_tasks_list_backup.php'; // Yedek dosya — liste mod ?>

<?php else: ?>
<?php // ── KANBAN / PANO GÖRÜNÜMÜ ─────────────────────────────── ?>

<div class="space-y-6" id="kanbanWrap">

<?php
// ── YARDIMCI: Bir milestone için Kanban kartlarını render et ──
function renderKanbanMilestone(array $ms, array $msTasks, array $kanbanCols, bool $isSeoTeam, bool $isAdmin, array $user, array $statusOptions, array $statusColors, array $statusDots, array $attachmentCounts, array $targetPages, bool $isPeriodik, array $statusLabels, array $statusInlineStyles, array $statusDotColors, array $categories): void {
    $msId       = $ms['id'];
    $totalT     = count($msTasks);
    $doneT      = count(array_filter($msTasks, fn($t) => $t['status'] === 'tamamlandı'));
    $pct        = $totalT > 0 ? (int)round($doneT / $totalT * 100) : 0;
    $isDone     = !empty($ms['is_done']);
    ?>
    <!-- Milestone satırı başlığı -->
    <div class="ms-kanban-block rounded-xl border border-slate-200 overflow-hidden mb-3" id="ms-block-<?= $msId ?>">
        <div class="flex items-center gap-2 px-4 py-2.5 cursor-pointer select-none"
             style="background:#3b82f6"
             onclick="toggleKanbanMs(<?= $msId ?>)">
            <?php if ($isDone): ?>
            <svg class="w-4 h-4 text-emerald-300 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" class="ms-check-path"/></svg>
            <?php else: ?>
            <span class="w-4 h-4 flex-shrink-0 animate-spin" style="animation-duration:2s">
                <svg class="w-4 h-4 text-white/60" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
            </span>
            <?php endif; ?>
            <span class="font-semibold text-white text-sm flex-1 truncate"><?= htmlspecialchars($ms['title']) ?></span>
            <?php if (!empty($ms['due_date'])): ?>
            <span class="text-xs text-white/60 flex-shrink-0 hidden sm:flex items-center gap-1">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <?= date('d.m.Y', strtotime($ms['due_date'])) ?>
            </span>
            <?php endif; ?>
            <!-- Progress -->
            <div class="flex items-center gap-2 flex-shrink-0">
                <span class="text-xs text-white/70"><?= $doneT ?>/<?= $totalT ?></span>
                <?php if ($totalT > 0): ?>
                <div class="w-20 h-1.5 bg-white/20 rounded-full overflow-hidden">
                    <div class="h-full bg-emerald-400 rounded-full transition-all" style="width:<?= $pct ?>%"></div>
                </div>
                <span class="text-xs text-white/80 font-semibold"><?= $pct ?>%</span>
                <?php endif; ?>
            </div>
            <svg id="ms-chevron-<?= $msId ?>" class="w-4 h-4 text-white/50 flex-shrink-0 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
        </div>

        <!-- Kanban Sütunları -->
        <div id="ms-kanban-cols-<?= $msId ?>" class="p-3 bg-white">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <?php foreach ($kanbanCols as $statusKey => $col):
                    $colTasks = array_filter($msTasks, fn($t) => $t['status'] === $statusKey);
                    $cc       = colColors($col['color']);
                ?>
                <div class="kanban-col rounded-lg border <?= $cc['head'] ?> flex flex-col min-h-[80px]"
                     data-ms-id="<?= $msId ?>" data-status="<?= $statusKey ?>">
                    <!-- Sütun başlığı -->
                    <div class="flex items-center gap-1.5 px-3 py-2 border-b <?= $cc['head'] ?>">
                        <span class="w-2 h-2 rounded-full <?= $cc['dot'] ?> flex-shrink-0"></span>
                        <span class="text-xs font-semibold <?= $cc['txt'] ?> flex-1"><?= $col['label'] ?></span>
                        <?php if (count($colTasks) > 0): ?>
                        <span class="text-xs font-bold <?= $cc['badge'] ?> px-1.5 py-0.5 rounded-full"><?= count($colTasks) ?></span>
                        <?php endif; ?>
                    </div>
                    <!-- Kartlar -->
                    <div class="p-2 space-y-2 flex-1 kanban-cards" data-ms-id="<?= $msId ?>" data-status="<?= $statusKey ?>">
                        <?php foreach ($colTasks as $task):
                            $isMyTask   = ($task['assignee_id'] == $user['id']);
                            $attCount   = $attachmentCounts[$task['id']] ?? 0;
                            $catColor   = $task['category_color'] ?? '#94a3b8';
                            $catName    = $task['category_name'] ?? '';
                            $catSubName = $task['subcategory_name'] ?? '';
                            $dur        = $task['duration_minutes'] ?? null;
                            $durLabel   = $dur ? ($dur >= 60 ? round($dur/60,1).'sa' : $dur.'dk') : '';
                            $prio       = $task['priority'] ?? '';
                            $prioColors = ['acil' => 'text-red-600 bg-red-50', 'yüksek' => 'text-orange-600 bg-orange-50', 'normal' => 'text-slate-500 bg-slate-50', 'düşük' => 'text-green-600 bg-green-50'];
                            $prioClass  = $prioColors[$prio] ?? 'text-slate-400 bg-slate-50';
                        ?>
                        <!-- Görev kartı -->
                        <div class="kanban-card bg-white rounded-lg border border-slate-200 shadow-sm hover:shadow-md hover:border-brand-300 transition-all cursor-pointer p-2.5 group"
                             data-id="<?= $task['id'] ?>"
                             onclick="openTaskModal(<?= $task['id'] ?>)">
                            <!-- Kategori şeridi -->
                            <?php if ($catName): ?>
                            <div class="flex items-center gap-1 mb-1.5">
                                <span class="w-2 h-2 rounded-full flex-shrink-0" style="background:<?= htmlspecialchars($catColor) ?>"></span>
                                <span class="text-xs text-slate-500 truncate"><?= htmlspecialchars($catName) ?><?= $catSubName ? ' · '.$catSubName : '' ?></span>
                            </div>
                            <?php endif; ?>

                            <!-- Başlık -->
                            <p class="text-xs font-medium text-slate-800 leading-snug mb-2"><?= htmlspecialchars($task['title']) ?></p>

                            <!-- Alt bilgiler -->
                            <div class="flex flex-wrap items-center gap-1 mt-auto">
                                <?php if ($isMyTask): ?>
                                <span class="text-xs text-brand-700 bg-brand-50 px-1.5 py-0.5 rounded-full font-medium">Benim</span>
                                <?php elseif ($task['assignee_name']): ?>
                                <span class="text-xs text-slate-500 bg-slate-50 px-1.5 py-0.5 rounded-full truncate max-w-[70px]" title="<?= htmlspecialchars($task['assignee_name']) ?>"><?= htmlspecialchars($task['assignee_name']) ?></span>
                                <?php endif; ?>

                                <?php if ($prio && $prio !== 'normal'): ?>
                                <span class="text-xs <?= $prioClass ?> px-1.5 py-0.5 rounded-full"><?= ucfirst($prio) ?></span>
                                <?php endif; ?>

                                <?php if ($task['work_month']): ?>
                                <span class="text-xs text-violet-600 bg-violet-50 px-1.5 py-0.5 rounded-full"><?= $task['work_month'] ?>. Ay</span>
                                <?php endif; ?>

                                <?php if ($attCount > 0): ?>
                                <span class="text-xs text-slate-400 flex items-center gap-0.5">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                    <?= $attCount ?>
                                </span>
                                <?php endif; ?>

                                <?php if ($durLabel): ?>
                                <span class="text-xs text-slate-400 flex items-center gap-0.5 ml-auto">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0"/></svg>
                                    <?= $durLabel ?>
                                </span>
                                <?php endif; ?>

                                <!-- Okunmamış yorum badge -->
                                <span class="unread-badge hidden items-center gap-0.5 text-xs font-bold text-white bg-blue-600 px-1.5 py-0.5 rounded-full" id="unread-badge-<?= $task['id'] ?>">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                    <span class="badge-count"></span>
                                </span>
                            </div>
                        </div>
                        <?php endforeach; ?>

                        <?php if (empty($colTasks)): ?>
                        <div class="text-center py-4 text-xs text-slate-300 italic">—</div>
                        <?php endif; ?>

                        <?php if ($isSeoTeam && $statusKey === 'beklemede'): ?>
                        <button onclick="event.stopPropagation(); openAddTaskModal(<?= $msId ?>)"
                            class="w-full text-xs text-slate-400 hover:text-brand-600 hover:bg-brand-50 border border-dashed border-slate-200 hover:border-brand-300 rounded-lg py-2 transition-colors flex items-center justify-center gap-1 mt-1">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            Görev ekle
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; // kanbanCols ?>
            </div>
        </div>
    </div>
    <?php
}
?>

<?php
// ── FAZ BLOKLARI ─────────────────────────────────────────────────
foreach ($phases as $phase):
    $phaseMilestones = $msInPhase[$phase['id']] ?? [];
    $phasePct        = phaseDonePercent($phaseMilestones, $tasksByMilestone);
    $phaseId         = (int)$phase['id'];
    $phaseMsCount    = count($phaseMilestones);
    $phaseDone       = count(array_filter($phaseMilestones, fn($m) => !empty($m['is_done'])));
?>
<!-- FAZ BLOĞU -->
<div class="phase-block" id="phase-block-<?= $phaseId ?>" data-phase-id="<?= $phaseId ?>">
    <!-- Faz Başlık Şeridi -->
    <div class="flex items-center gap-2 px-4 py-3 rounded-xl mb-3 cursor-pointer select-none group"
         style="background:linear-gradient(135deg,#eef2ff 0%,#f0f9ff 100%)"
         onclick="togglePhase(<?= $phaseId ?>)">
        <?php if ($isSeoTeam): ?>
        <div class="phase-drag-handle cursor-grab p-1 text-indigo-300 hover:text-indigo-600 flex-shrink-0" onclick="event.stopPropagation()">
            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="5" r="1.5"/><circle cx="15" cy="5" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="15" cy="19" r="1.5"/></svg>
        </div>
        <?php endif; ?>
        <svg class="w-4 h-4 text-indigo-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>
        <span class="text-sm font-bold text-indigo-900 flex-1 truncate"><?= htmlspecialchars($phase['title']) ?></span>
        <!-- İstatistikler -->
        <div class="flex items-center gap-3 flex-shrink-0">
            <span class="text-xs text-indigo-400"><?= $phaseDone ?>/<?= $phaseMsCount ?> milestone</span>
            <?php if ($phaseMsCount > 0): ?>
            <div class="hidden sm:flex items-center gap-2">
                <div class="w-24 h-1.5 bg-indigo-100 rounded-full overflow-hidden">
                    <div class="h-full bg-emerald-400 rounded-full transition-all" style="width:<?= $phasePct ?>%"></div>
                </div>
                <span class="text-xs text-indigo-600 font-semibold"><?= $phasePct ?>%</span>
            </div>
            <?php endif; ?>
        </div>
        <!-- Faz aksiyonları -->
        <?php if ($isSeoTeam): ?>
        <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity" onclick="event.stopPropagation()">
            <button onclick="openCreateMilestoneForPhase(<?= $phaseId ?>)" class="p-1 text-indigo-300 hover:text-indigo-700 rounded transition-colors" title="Milestone ekle">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            </button>
            <button onclick="openEditPhaseModal(<?= $phaseId ?>, '<?= addslashes(htmlspecialchars($phase['title'])) ?>')" class="p-1 text-indigo-300 hover:text-indigo-700 rounded transition-colors" title="Düzenle">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </button>
            <button onclick="deletePhase(<?= $phaseId ?>)" class="p-1 text-indigo-300 hover:text-red-500 rounded transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            </button>
        </div>
        <?php endif; ?>
        <!-- Toggle oku -->
        <svg id="phase-chev-<?= $phaseId ?>" class="w-4 h-4 text-indigo-400 flex-shrink-0 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
    </div>

    <!-- Faz içindeki Milestone'lar (Kanban) -->
    <div id="phase-ms-<?= $phaseId ?>" class="hidden ml-4 border-l-2 border-indigo-100 pl-4 space-y-3 pb-2">
        <?php if (empty($phaseMilestones)): ?>
        <p class="text-xs text-slate-400 italic py-2">Bu fazda milestone yok</p>
        <?php endif; ?>
        <?php foreach ($phaseMilestones as $ms):
            $msTasks = $tasksByMilestone[$ms['id']] ?? [];
            renderKanbanMilestone($ms, $msTasks, $kanbanCols, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $attachmentCounts, $targetPages, $isPeriodik, $statusLabels, $statusInlineStyles, $statusDotColors, $categories ?? []);
        endforeach; ?>
    </div>
</div>
<?php endforeach; // phases ?>

<?php // ── FAZ ATANMAMIŞ MİLESTONE'LAR ───────────────────────── ?>
<?php if (!empty($msNoPhase)): ?>
<div class="mt-2">
    <?php if (!empty($phases)): ?>
    <div class="flex items-center gap-2 my-3">
        <div class="flex-1 h-px bg-slate-200"></div>
        <span class="text-xs text-slate-400 font-medium px-2">Faz Atanmamış</span>
        <div class="flex-1 h-px bg-slate-200"></div>
    </div>
    <?php endif; ?>
    <?php foreach ($msNoPhase as $ms):
        $msTasks = $tasksByMilestone[$ms['id']] ?? [];
        renderKanbanMilestone($ms, $msTasks, $kanbanCols, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $attachmentCounts, $targetPages, $isPeriodik, $statusLabels, $statusInlineStyles, $statusDotColors, $categories ?? []);
    endforeach; ?>
</div>
<?php endif; ?>

<?php // ── MİLESTONE ATANMAMIŞ GÖREVLER ─────────────────────── ?>
<?php if (!empty($noMilestoneTasks)): ?>
<div class="mt-4">
    <div class="flex items-center gap-2 mb-3">
        <div class="flex-1 h-px bg-slate-200"></div>
        <span class="text-xs text-slate-400 font-medium px-2">Milestone Atanmamış (<?= count($noMilestoneTasks) ?>)</span>
        <div class="flex-1 h-px bg-slate-200"></div>
    </div>
    <?php $fakeMs = ['id' => 0, 'title' => 'Atanmamış', 'is_done' => false, 'due_date' => null];
    renderKanbanMilestone($fakeMs, $noMilestoneTasks, $kanbanCols, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $attachmentCounts, $targetPages, $isPeriodik, $statusLabels, $statusInlineStyles, $statusDotColors, $categories ?? []); ?>
</div>
<?php endif; ?>

</div><!-- /kanbanWrap -->

<?php endif; // view board/list ?>

<!-- ── GÖREV DETAY MODAL ─────────────────────────────────────── -->
<div id="taskModal" class="fixed inset-0 z-50 hidden" onclick="closeTaskModal()">
    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm"></div>
    <div class="absolute inset-y-0 right-0 w-full max-w-2xl bg-white shadow-2xl flex flex-col" onclick="event.stopPropagation()">
        <!-- Modal başlık -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 flex-shrink-0">
            <h3 class="text-sm font-semibold text-slate-700">Görev Detayı</h3>
            <div class="flex items-center gap-2">
                <button id="taskModalEditBtn" onclick="" class="text-xs text-brand-600 hover:text-brand-700 font-medium px-3 py-1.5 rounded-lg border border-brand-200 hover:bg-brand-50 transition-colors hidden">
                    Düzenle
                </button>
                <button onclick="closeTaskModal()" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-100 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>
        <!-- Modal içerik — dinamik yükleme -->
        <div id="taskModalBody" class="flex-1 overflow-y-auto p-6">
            <div class="flex items-center justify-center h-32">
                <svg class="animate-spin w-6 h-6 text-brand-400" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
            </div>
        </div>
    </div>
</div>

<script>
// ── Faz collapse/expand ─────────────────────────────────────────
// (mevcut togglePhase fonksiyonu project.php JS'inde zaten var, burada Kanban versiyonu)
function toggleKanbanMs(msId) {
    const cols = document.getElementById('ms-kanban-cols-' + msId);
    const chev = document.getElementById('ms-chevron-' + msId);
    if (!cols) return;
    const isHidden = cols.classList.contains('hidden');
    cols.classList.toggle('hidden', !isHidden);
    if (chev) chev.style.transform = isHidden ? '' : 'rotate(-90deg)';
}

// ── Kategori filtresi ────────────────────────────────────────────
function applyKanbanFilter() {
    const cat = document.getElementById('kanbanCatFilter').value;
    const url = new URL(window.location.href);
    if (cat) url.searchParams.set('cat', cat);
    else url.searchParams.delete('cat');
    url.searchParams.set('view', 'board');
    window.location.href = url.toString();
}

// ── Görev Detay Modal ────────────────────────────────────────────
let _currentTaskId = null;
function openTaskModal(taskId) {
    _currentTaskId = taskId;
    document.getElementById('taskModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    document.getElementById('taskModalBody').innerHTML =
        '<div class="flex items-center justify-center h-32"><svg class="animate-spin w-6 h-6 text-brand-400" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg></div>';

    // Mevcut task detail HTML'ini row'dan al (eğer varsa)
    const detailEl = document.getElementById('detail-' + taskId);
    if (detailEl) {
        const inner = detailEl.querySelector('td > div');
        if (inner) {
            document.getElementById('taskModalBody').innerHTML = inner.innerHTML;
            initTaskDetail(taskId);
            return;
        }
    }
    // Yoksa API'den çek (aynı endpoint tasks_data gibi)
    fetch('api/task_detail.php?id=' + taskId)
        .then(r => r.text())
        .then(html => {
            document.getElementById('taskModalBody').innerHTML = html;
            initTaskDetail(taskId);
        })
        .catch(() => {
            document.getElementById('taskModalBody').innerHTML =
                '<p class="text-sm text-red-500 text-center py-8">Görev yüklenemedi.</p>';
        });
}

function closeTaskModal() {
    document.getElementById('taskModal').classList.add('hidden');
    document.body.style.overflow = '';
    _currentTaskId = null;
}

function initTaskDetail(taskId) {
    // Attachment, comment, item yükle — mevcut JS fonksiyonlarını çağır
    if (typeof loadAttachments === 'function') loadAttachments(taskId);
    if (typeof loadTaskItems === 'function') loadTaskItems(taskId);
    if (typeof loadTaskNotes === 'function') loadTaskNotes(taskId);
    if (typeof loadComments === 'function') loadComments(taskId);
}

// Milestone atanmamış görev ekleme için basit yönlendirme
function openAddTaskModal(msId) {
    // Mevcut addTaskModal fonksiyonunu kullan, milestone'u önceden seç
    if (typeof openAddTask === 'function') {
        openAddTask(msId);
    } else if (typeof document.getElementById('addTaskBtn') !== 'undefined') {
        document.getElementById('addTaskBtn')?.click();
    }
}

// Escape ile modal kapat
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeTaskModal();
});
</script>
