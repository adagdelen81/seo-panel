<?php
// includes/tabs/tab_tasks.php
// Sadece görev listesi render
?>

<!-- Status Filter -->
<div class="flex flex-wrap gap-2 mb-6">
    <?php if ($showCompanyTasks): ?>
    <a href="?id=<?= $projectId ?>&tab=company_tasks"
        class="inline-flex items-center gap-2 text-xs font-semibold px-2.5 py-1.5 rounded-full border transition-all duration-200 bg-white text-slate-500 border-slate-200 hover:border-brand-300 hover:text-brand-600"
        title="Firma görevlerine geç">
        <span class="relative inline-flex w-8 h-4 rounded-full bg-slate-200 transition-colors duration-200 flex-shrink-0">
            <span class="absolute top-0.5 left-0.5 w-3 h-3 bg-white rounded-full shadow-sm transition-transform duration-200 translate-x-0"></span>
            <span class="absolute inset-0 rounded-full animate-ping bg-brand-400 opacity-20"></span>
        </span>
        Firma Görevleri
    </a>
    <?php endif; ?>
    <a href="?id=<?= $projectId ?>&tab=tasks" class="px-3 py-1.5 text-xs font-medium rounded-full border transition-colors <?= !isset($_GET['status']) ? 'bg-brand-600 text-white border-brand-600' : 'text-slate-600 border-slate-200 hover:border-brand-300' ?>">Tümü (<?= count($tasks) ?>)</a>
    <?php
    $statusCounts = [];
    foreach ($tasks as $t) { $statusCounts[$t['status']] = ($statusCounts[$t['status']] ?? 0) + 1; }
    foreach ($statusOptions as $s):
        $count = $statusCounts[$s] ?? 0;
        $active = ($_GET['status'] ?? '') === $s;
    ?>
    <a href="?id=<?= $projectId ?>&tab=tasks&status=<?= urlencode($s) ?>" class="px-3 py-1.5 text-xs font-medium rounded-full border transition-colors capitalize <?= $active ? 'bg-brand-600 text-white border-brand-600' : 'text-slate-600 border-slate-200 hover:border-brand-300' ?>"><?= $s ?> (<?= $count ?>)</a>
    <?php endforeach; ?>
</div>

<?php
$filteredTasks = $tasks;
if (isset($_GET['status']) && $_GET['status'] !== '') {
    $filteredTasks = array_filter($tasks, fn($t) => $t['status'] === $_GET['status']);
}

// Milestone'ları ASC sırala (tarih bazlı gruplama için)
// Gorevleri milestone_id kolonuna gore grupla
$tasksByMilestone = []; // milestone_id => [tasks]
$noMilestoneTasks = []; // milestone_id NULL gorevler
// $milestoneMap project.php tarafından tanımlanır

// Faz haritası ve gruplama
$phaseMap  = [];
foreach ($phases as $ph) { $phaseMap[$ph['id']] = $ph; }
$msInPhase = []; // phase_id => [milestones]
$msNoPhase = []; // faz ataması olmayan milestones
foreach ($milestones as $ms) {
    if (!empty($ms['phase_id']) && isset($phaseMap[$ms['phase_id']])) {
        $msInPhase[$ms['phase_id']][] = $ms;
    } else {
        $msNoPhase[] = $ms;
    }
}

foreach ($filteredTasks as $task) {
    $msId = $task['milestone_id'] ?? null;
    if (!$msId || !isset($milestoneMap[$msId])) {
        $noMilestoneTasks[] = $task;
    } else {
        $tasksByMilestone[$msId][] = $task;
    }
}

// Milestone'ları milestones (DESC = en yeni üstte) sırasıyla göster
// Her milestone altındaki görevler sort_order/created_at sırasında
?>

<?php if (empty($filteredTasks)): ?>
<div class="text-center py-20">
    <svg class="w-16 h-16 text-slate-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
    <p class="text-slate-500 text-lg">Henüz görev bulunmuyor</p>
    <p class="text-slate-400 text-sm mt-1">Yeni bir görev ekleyerek başlayın</p>
</div>
<?php else: ?>

<!-- Task Table + Milestones -->
<?php
// Görev tablosu colspan sayısı
$colCount = 12; // handle + title + dönem + kapsam + durum + öncelik + kategori + hedef tarih + tamamlanma + son kontrol + atanan + actions
?>

<?php if (!empty($milestones)): ?>
<!-- MİLESTONE GRUPLU GÖRÜNÜM -->
<?php
// Görev satırı render fonksiyonu
?>

<div id="taskTableWrap" class="space-y-3">

<?php if (!empty($noMilestoneTasks)): ?>
<!-- Milestone Atanmamış Görevler -->
<div class="milestone-block mb-2 mt-2">
    <div class="flex items-center gap-3 px-4 py-2.5 bg-slate-100 border border-slate-200 rounded-t-xl">
        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Milestone Atanmamış</span>
        <span class="text-xs bg-slate-200 text-slate-600 px-2 py-0.5 rounded-full"><?= count($noMilestoneTasks) ?></span>
    </div>
    <div class="bg-white border border-t-0 border-slate-200 rounded-b-xl overflow-hidden">
        <div class="overflow-x-auto">
        <table class="w-full text-sm task-table" data-milestone="0">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-200">
                    <th class="w-8 px-3 py-2.5"></th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider">Görev</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Dönem</th>
                    <th class="px-1 py-2.5 w-6"></th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-32">Kapsam</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-36">Durum</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Öncelik</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Kategori</th>
                    <th class="hidden text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-24">Hedeflenen Tarih</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Tamamlanma Tarihi</th>
                    <th class="text-center px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-20">Son Kontrol</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Atanan</th>
                    <th class="w-20 px-3 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 no-ms-sortable" data-milestone-id="0">
                <?php foreach ($noMilestoneTasks as $task): ?>
                <?php renderTaskRow($task, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik, $statusLabels, $statusInlineStyles, $statusDotColors); ?>
                <tr class="task-detail hidden" id="detail-<?= $task['id'] ?>">
                    <td colspan="12" class="px-0 py-0">
                        <div class="bg-slate-50/80 border-t border-slate-100 px-6 py-5">
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div>
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Açıklama</h4>
                                    <div id="desc-view-<?= $task['id'] ?>"
                                        onclick="event.stopPropagation(); toggleDescEdit(<?= $task['id'] ?>)"
                                        class="text-sm text-slate-700 leading-relaxed min-h-[2rem] cursor-text rounded-lg px-2 py-1 -mx-2 hover:bg-slate-100/70 transition-colors group"
                                        title="Düzenlemek için tıkla">
                                        <?= $task['description'] ? nl2br(htmlspecialchars($task['description'])) : '<span class="text-slate-400 italic">Açıklama eklemek için tıkla...</span>' ?>
                                    </div>
                                    <div id="desc-edit-<?= $task['id'] ?>" class="hidden" onclick="event.stopPropagation()">
                                        <textarea id="desc-textarea-<?= $task['id'] ?>" rows="4"
                                            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg resize-y focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"
                                            onkeydown="if(event.key==='Escape'){toggleDescEdit(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveDescription(<?= $task['id'] ?>)}"
                                        ><?= htmlspecialchars($task['description'] ?? '') ?></textarea>
                                        <div class="flex gap-2 mt-1.5 items-center">
                                            <button onclick="saveDescription(<?= $task['id'] ?>)"
                                                class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">Kaydet</button>
                                            <button onclick="toggleDescEdit(<?= $task['id'] ?>)"
                                                class="text-xs text-slate-500 hover:text-slate-700 px-3 py-1.5 rounded-lg border border-slate-200 hover:border-slate-300 transition-colors">İptal</button>
                                            <span class="text-xs text-slate-400 ml-1">Ctrl+Enter ile kaydet, Esc ile iptal</span>
                                        </div>
                                    </div>
                                    <div class="mt-3 flex flex-wrap gap-4 text-xs text-slate-500">
                                        <span>Oluşturulma: <?= date('d.m.Y H:i', strtotime($task['created_at'])) ?></span>
                                    </div>
                                    <!-- Ekler -->
                                    <div class="mt-4">
                                        <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3">Ekler</h4>
                                        <div id="attachments-<?= $task['id'] ?>" class="space-y-2">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div class="mt-3 flex items-center gap-2">
                                            <button onclick="event.stopPropagation(); openAttachFileModal(<?= $task['id'] ?>)"
                                                class="inline-flex items-center gap-1.5 text-xs text-brand-600 hover:text-brand-700 font-medium px-2.5 py-1.5 rounded-lg border border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                                Dosya Yükle
                                            </button>
                                            <?php if ($isSeoTeam): ?>
                                            <button onclick="event.stopPropagation(); openAttachLinkModal(<?= $task['id'] ?>)"
                                                class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 font-medium px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                                Bağlantı Ekle
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <!-- Görev Verileri (Sağ Kolon) -->
                                <div onclick="event.stopPropagation()">
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3 flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5 text-brand-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                        Görev Verileri
                                    </h4>
                                    <!-- Maddeler -->
                                    <div class="mb-4">
                                        <div class="flex items-center justify-between mb-1.5">
                                            <span class="text-xs font-medium text-slate-500">Maddeler</span>
                                            <button onclick="showItemInput(<?= $task['id'] ?>)" class="text-xs text-brand-600 hover:text-brand-700 font-medium flex items-center gap-0.5">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> Ekle
                                            </button>
                                        </div>
                                        <div id="task-items-<?= $task['id'] ?>" class="space-y-1">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div id="item-input-<?= $task['id'] ?>" class="hidden mt-2">
                                            <textarea id="item-textarea-<?= $task['id'] ?>" rows="2" placeholder="Madde ekle (her satır ayrı madde)..."
                                                class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-400 resize-none"
                                                onkeydown="if(event.key==='Escape'){hideItemInput(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveTaskItems(<?= $task['id'] ?>)}"></textarea>
                                            <div class="flex gap-1.5 mt-1">
                                                <button onclick="saveTaskItems(<?= $task['id'] ?>)" class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-2.5 py-1 rounded-lg">Kaydet</button>
                                                <button onclick="hideItemInput(<?= $task['id'] ?>)" class="text-xs text-slate-500 px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-50">İptal</button>
                                                <span class="text-xs text-slate-400 self-center">Ctrl+Enter</span>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Notlar -->
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <span class="text-xs font-medium text-slate-500">Notlar</span>
                                            <button onclick="showNoteInput(<?= $task['id'] ?>)" class="text-xs text-brand-600 hover:text-brand-700 font-medium flex items-center gap-0.5">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> Ekle
                                            </button>
                                        </div>
                                        <div id="task-notes-<?= $task['id'] ?>" class="space-y-2">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div id="note-input-<?= $task['id'] ?>" class="hidden mt-2">
                                            <textarea id="note-textarea-<?= $task['id'] ?>" rows="3" placeholder="Not ekle..."
                                                class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-400 resize-none"
                                                onkeydown="if(event.key==='Escape'){hideNoteInput(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveTaskNote(<?= $task['id'] ?>)}"></textarea>
                                            <div class="flex gap-1.5 mt-1">
                                                <button onclick="saveTaskNote(<?= $task['id'] ?>)" class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-2.5 py-1 rounded-lg">Kaydet</button>
                                                <button onclick="hideNoteInput(<?= $task['id'] ?>)" class="text-xs text-slate-500 px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-50">İptal</button>
                                                <span class="text-xs text-slate-400 self-center">Ctrl+Enter</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <!-- Yorumlar -->
                                <div class="col-span-2 mt-2 pt-4 border-t border-slate-100">
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3 flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                        Yorumlar
                                    </h4>
                                    <div id="comments-<?= $task['id'] ?>" class="space-y-3 mb-3 bg-slate-50 rounded-xl p-3 min-h-[60px]">
                                        <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                    </div>
                                    <div class="flex flex-col gap-2 mt-2" onclick="event.stopPropagation()">
                                        <textarea id="comment-input-<?= $task['id'] ?>" rows="2"
                                            placeholder="Yorum yazın..."
                                            class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg resize-none focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"></textarea>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <label class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 cursor-pointer px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                                Dosya Ekle
                                                <input type="file" class="hidden comment-file-input" data-task-id="<?= $task['id'] ?>" multiple accept="image/*,video/*,.pdf">
                                            </label>
                                            <div id="comment-files-<?= $task['id'] ?>" class="flex flex-wrap gap-1"></div>
                                            <button onclick="submitComment(<?= $task['id'] ?>)"
                                                class="ml-auto inline-flex items-center gap-1.5 text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                                                Gönder
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
<?php endif; // noMilestoneTasks ?>

<?php
// ── FAZ GRUPLU MİLESTONE RENDER ─────────────────────────────────
// 1. FAZ BLOKLARI
foreach ($phases as $phase):
    $phaseMilestones = $msInPhase[$phase['id']] ?? [];
    $phaseMsCount    = count($phaseMilestones);
    $phaseMsDone     = count(array_filter($phaseMilestones, fn($m) => $m['is_done']));
    $phasePct        = $phaseMsCount > 0 ? round($phaseMsDone / $phaseMsCount * 100) : 0;
    $phaseId         = (int)$phase['id'];
    $phaseCollapsed  = !empty($phase['is_collapsed']);
?>
<div class="phase-block mb-6 rounded-2xl border border-indigo-100 p-3" id="phase-block-<?= $phaseId ?>" data-phase-id="<?= $phaseId ?>">
    <div class="flex items-center gap-2 px-4 py-3.5 rounded-xl select-none group mb-2 border border-indigo-100 cursor-pointer" style="background:linear-gradient(135deg,#eef2ff 0%,#f0f9ff 100%)" onclick="togglePhase(<?= $phaseId ?>)">
        <?php if ($isSeoTeam): ?>
        <div class="phase-drag-handle cursor-grab p-1 text-indigo-300 hover:text-indigo-600 flex-shrink-0 transition-colors" onclick="event.stopPropagation()">
            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="5" r="1.5"/><circle cx="15" cy="5" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="15" cy="19" r="1.5"/></svg>
        </div>
        <?php endif; ?>
        <svg class="w-4 h-4 text-indigo-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>
        <span class="text-sm font-bold text-indigo-900 flex-1 truncate"><?= htmlspecialchars($phase['title']) ?></span>
        <div class="flex items-center gap-2 flex-shrink-0">
            <span class="text-xs text-indigo-400 font-medium"><?= $phaseMsDone ?>/<?= $phaseMsCount ?> ms</span>
            <?php if ($phaseMsCount > 0): ?>
            <div class="w-20 h-1.5 bg-indigo-100 rounded-full overflow-hidden">
                <div class="h-full bg-emerald-400 rounded-full" style="width:<?= $phasePct ?>%"></div>
            </div>
            <span class="text-xs text-indigo-500 font-medium"><?= $phasePct ?>%</span>
            <?php endif; ?>
        </div>
        <div class="flex-shrink-0" onclick="event.stopPropagation(); togglePhase(<?= $phaseId ?>)">
            <div id="phase-toggle-btn-<?= $phaseId ?>" class="relative w-9 h-5 rounded-full transition-colors duration-200 bg-slate-200">
                <div id="phase-toggle-knob-<?= $phaseId ?>" class="absolute top-0.5 left-0.5 w-4 h-4 bg-white rounded-full shadow transition-transform duration-200"></div>
            </div>
        </div>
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
    </div>
    <div id="phase-ms-<?= $phaseId ?>" data-phase-ms-wrap="1" data-phase-id="<?= $phaseId ?>" class="hidden ml-4 border-l-2 border-indigo-200 pl-4 space-y-2 py-2">
        <?php if (empty($phaseMilestones)): ?>
        <p class="text-xs text-slate-400 italic py-2 pl-1">Bu fazda milestone yok</p>
        <?php endif; ?>
        <?php foreach ($phaseMilestones as $ms):
            $msTasks      = $tasksByMilestone[$ms['id']] ?? [];
            $totalMsTasks = count($msTasks);
            $doneMsTasks  = count(array_filter($msTasks, fn($t) => $t['status'] === 'tamamlandı'));
            $msDonePct    = $totalMsTasks > 0 ? round($doneMsTasks / $totalMsTasks * 100) : 0;
            $msDuration   = array_sum(array_filter(array_column($msTasks, 'duration_minutes')));
            $msDurLabel   = $msDuration > 0 ? ($msDuration >= 60 ? round($msDuration/60, 1) . ' sa' : $msDuration . ' dk') : null;
            $msId         = $ms['id'];
        ?>
        <div class="relative milestone-block" id="ms-block-<?= $msId ?>" data-ms-id="<?= $msId ?>">
            <div class="absolute -left-4 top-[22px] w-4 h-px bg-indigo-200"></div>
    <!-- Milestone başlık -->
    <div class="milestone-header flex items-center gap-2 px-3 py-2.5 rounded-t-xl select-none" style="background:#3b82f6">
        <div class="ms-drag-handle cursor-grab active:cursor-grabbing p-1 text-white/40 hover:text-white/80 flex-shrink-0" title="Sıralamak için sürükle">
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="7" r="1.5"/><circle cx="15" cy="7" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="17" r="1.5"/><circle cx="15" cy="17" r="1.5"/></svg>
        </div>
        <div class="flex-1 flex items-center gap-3 min-w-0 cursor-pointer" onclick="toggleMilestone(<?= $msId ?>)">
            <?php if (!empty($ms['is_done'])): ?>
            <!-- Tamamlandı: yeşil checkmark animasyonlu -->
            <span class="flex-shrink-0 relative w-5 h-5" title="Tamamlandı">
                <svg class="w-5 h-5 text-emerald-300" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" class="ms-check-path"/>
                </svg>
            </span>
            <?php else: ?>
            <!-- Devam ediyor: dönen spinner -->
            <span class="flex-shrink-0 w-5 h-5 animate-spin" title="Devam ediyor" style="animation-duration:2s">
                <svg class="w-5 h-5 text-white/70" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
            </span>
            <?php endif; ?>
            <span class="font-semibold text-white text-sm truncate"><?= htmlspecialchars($ms['title']) ?></span>
            <?php if (!empty($ms['due_date'])): ?>
            <span class="text-xs text-white/60 flex-shrink-0">
                <svg class="w-3 h-3 inline -mt-0.5 mr-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <?= date('d.m.Y', strtotime($ms['due_date'])) ?>
            </span>
            <?php endif; ?>
            <?php if ($totalMsTasks > 0): ?>
            <span class="text-xs text-white/90 font-medium flex-shrink-0"><?= $doneMsTasks ?>/<?= $totalMsTasks ?></span>
            <div class="w-20 bg-white/20 rounded-full h-1.5 flex-shrink-0">
                <div class="bg-white rounded-full h-1.5 transition-all" style="width:<?= $msDonePct ?>%"></div>
            </div>
            <span class="text-xs text-white/70 flex-shrink-0">%<?= $msDonePct ?></span>
            <?php endif; ?>
            <?php if ($msDurLabel): ?>
            <span class="text-xs text-white/70 flex-shrink-0 flex items-center gap-0.5">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0"/></svg>
                <?= $msDurLabel ?>
            </span>
            <?php endif; ?>
            <span class="ms-unread-badge hidden items-center gap-1 text-xs font-bold text-white bg-blue-700 px-1.5 py-0.5 rounded-full animate-pulse flex-shrink-0" id="ms-unread-<?= $msId ?>"><svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg><span class="ms-badge-count"></span></span>
        </div>
        <div class="flex items-center gap-2 flex-shrink-0">
            <?php if ($isSeoTeam): ?>
            <button onclick="event.stopPropagation(); toggleMilestoneDone(<?= $msId ?>, <?= empty($ms['is_done']) ? 'true' : 'false' ?>)" id="ms-done-btn-<?= $msId ?>"
                class="p-1 <?= !empty($ms['is_done']) ? 'text-emerald-300 hover:text-white' : 'text-white/50 hover:text-emerald-300' ?> rounded transition-colors" title="<?= !empty($ms['is_done']) ? 'Tamamlandıyı Geri Al' : 'Tamamlandı olarak işaretle' ?>">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
            </button>
            <button onclick="event.stopPropagation(); openEditMilestoneModal(<?= htmlspecialchars(json_encode($ms)) ?>)"
                class="p-1 text-white/70 hover:text-white rounded transition-colors" title="Düzenle">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </button>
            <button onclick="event.stopPropagation(); openCreateTask(<?= $msId ?>)"
                class="p-1.5 text-white/80 hover:text-white rounded-lg hover:bg-white/20 transition-colors" title="Görev Ekle">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            </button>
            <button onclick="event.stopPropagation(); openCloneMilestoneModal(<?= $msId ?>, <?= htmlspecialchars(json_encode($ms['title'])) ?>)"
                class="p-1 text-white/70 hover:text-white rounded transition-colors" title="Milestone'ı Klonla">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
            </button>
            <button onclick="event.stopPropagation(); openBulkTargetPageModal(<?= $msId ?>)"
                class="p-1 text-white/70 hover:text-white rounded transition-colors" title="Toplu Hedef Sayfa Değiştir">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
            </button>
            <button onclick="event.stopPropagation(); if(confirm('Bu milestone\'ı silmek istediğinize emin misiniz?')) deleteMilestone(<?= $msId ?>)"
                class="p-1 text-white/70 hover:text-red-200 rounded transition-colors" title="Sil">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            </button>
            <?php endif; ?>
            <!-- Toggle switch -->
            <button onclick="toggleMilestone(<?= $msId ?>)" title="Görevleri Göster/Gizle"
                class="relative inline-flex items-center w-9 h-5 rounded-full transition-colors duration-200 focus:outline-none ms-toggle-btn" id="toggle-btn-<?= $msId ?>"
                style="background:rgba(255,255,255,0.3)">
                <span class="inline-block w-3.5 h-3.5 bg-white rounded-full shadow transform transition-transform duration-200 ms-toggle-knob translate-x-4" id="toggle-knob-<?= $msId ?>"></span>
            </button>
        </div>
    </div>

    <!-- Milestone açıklaması -->
    <?php if ($ms['description']): ?>
    <div class="milestone-desc hidden bg-brand-50 border-x border-brand-200 px-5 py-3" id="ms-desc-<?= $msId ?>">
        <p class="text-sm text-brand-800 leading-relaxed"><?= nl2br(htmlspecialchars($ms['description'])) ?></p>
    </div>
    <?php endif; ?>

    <!-- Görev tablosu -->
    <div class="bg-white border border-slate-200 rounded-b-xl overflow-hidden hidden" id="ms-tasks-<?= $msId ?>" data-done="<?= $ms['is_done'] ? 1 : 0 ?>">
        <div class="overflow-x-auto">
        <table class="w-full text-sm task-table" data-milestone="<?= $msId ?>">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-200">
                    <th class="w-8 px-3 py-2.5"></th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider">Görev</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Dönem</th>
                    <th class="px-1 py-2.5 w-6"></th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-32">Kapsam</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-36">Durum</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Öncelik</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-32">Kategori</th>
                    <th class="hidden text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-24">Hedeflenen Tarih</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Tamamlanma Tarihi</th>
                    <th class="text-center px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-20">Son Kontrol</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-32">Atanan</th>
                    <th class="w-20 px-3 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="task-list-body" id="taskList-<?= $msId ?>" data-milestone-id="<?= $msId ?>">
                <?php if (empty($msTasks)): ?>
                <tr class="ms-empty-placeholder" id="ms-empty-<?= $msId ?>">
                    <td colspan="12" class="px-5 py-4 text-sm text-slate-400 italic">Görevi buraya sürükleyin veya + butonunu kullanın</td>
                </tr>
                <?php endif; ?>
                <?php if (empty($ms['is_done'])): foreach ($msTasks as $task): ?>
                <?php renderTaskRow($task, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik, $statusLabels, $statusInlineStyles, $statusDotColors); ?>
                <!-- Detail row -->
                <tr class="task-detail hidden" id="detail-<?= $task['id'] ?>">
                    <td colspan="12" class="px-0 py-0">
                        <div class="bg-slate-50/80 border-t border-slate-100 px-6 py-5">
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div>
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Açıklama</h4>
                                    <div id="desc-view-<?= $task['id'] ?>"
                                        onclick="event.stopPropagation(); toggleDescEdit(<?= $task['id'] ?>)"
                                        class="text-sm text-slate-700 leading-relaxed min-h-[2rem] cursor-text rounded-lg px-2 py-1 -mx-2 hover:bg-slate-100/70 transition-colors group"
                                        title="Düzenlemek için tıkla">
                                        <?= $task['description'] ? nl2br(htmlspecialchars($task['description'])) : '<span class="text-slate-400 italic">Açıklama eklemek için tıkla...</span>' ?>
                                    </div>
                                    <div id="desc-edit-<?= $task['id'] ?>" class="hidden" onclick="event.stopPropagation()">
                                        <textarea id="desc-textarea-<?= $task['id'] ?>" rows="4"
                                            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg resize-y focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"
                                            onkeydown="if(event.key==='Escape'){toggleDescEdit(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveDescription(<?= $task['id'] ?>)}"
                                        ><?= htmlspecialchars($task['description'] ?? '') ?></textarea>
                                        <div class="flex gap-2 mt-1.5 items-center">
                                            <button onclick="saveDescription(<?= $task['id'] ?>)"
                                                class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">Kaydet</button>
                                            <button onclick="toggleDescEdit(<?= $task['id'] ?>)"
                                                class="text-xs text-slate-500 hover:text-slate-700 px-3 py-1.5 rounded-lg border border-slate-200 hover:border-slate-300 transition-colors">İptal</button>
                                            <span class="text-xs text-slate-400 ml-1">Ctrl+Enter ile kaydet, Esc ile iptal</span>
                                        </div>
                                    </div>
                                    <div class="mt-3 flex flex-wrap gap-4 text-xs text-slate-500">
                                        <span>Oluşturulma: <?= date('d.m.Y H:i', strtotime($task['created_at'])) ?></span>
                                    </div>
                                    <!-- Ekler -->
                                    <div class="mt-4">
                                        <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3">Ekler</h4>
                                        <div id="attachments-<?= $task['id'] ?>" class="space-y-2">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div class="mt-3 flex items-center gap-2">
                                            <button onclick="event.stopPropagation(); openAttachFileModal(<?= $task['id'] ?>)"
                                                class="inline-flex items-center gap-1.5 text-xs text-brand-600 hover:text-brand-700 font-medium px-2.5 py-1.5 rounded-lg border border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                                Dosya Yükle
                                            </button>
                                            <?php if ($isSeoTeam): ?>
                                            <button onclick="event.stopPropagation(); openAttachLinkModal(<?= $task['id'] ?>)"
                                                class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 font-medium px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                                Bağlantı Ekle
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <!-- Görev Verileri (Sağ Kolon) -->
                                <div onclick="event.stopPropagation()">
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3 flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5 text-brand-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                        Görev Verileri
                                    </h4>
                                    <!-- Maddeler -->
                                    <div class="mb-4">
                                        <div class="flex items-center justify-between mb-1.5">
                                            <span class="text-xs font-medium text-slate-500">Maddeler</span>
                                            <button onclick="showItemInput(<?= $task['id'] ?>)" class="text-xs text-brand-600 hover:text-brand-700 font-medium flex items-center gap-0.5">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> Ekle
                                            </button>
                                        </div>
                                        <div id="task-items-<?= $task['id'] ?>" class="space-y-1">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div id="item-input-<?= $task['id'] ?>" class="hidden mt-2">
                                            <textarea id="item-textarea-<?= $task['id'] ?>" rows="2" placeholder="Madde ekle (her satır ayrı madde)..."
                                                class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-400 resize-none"
                                                onkeydown="if(event.key==='Escape'){hideItemInput(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveTaskItems(<?= $task['id'] ?>)}"></textarea>
                                            <div class="flex gap-1.5 mt-1">
                                                <button onclick="saveTaskItems(<?= $task['id'] ?>)" class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-2.5 py-1 rounded-lg">Kaydet</button>
                                                <button onclick="hideItemInput(<?= $task['id'] ?>)" class="text-xs text-slate-500 px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-50">İptal</button>
                                                <span class="text-xs text-slate-400 self-center">Ctrl+Enter</span>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Notlar -->
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <span class="text-xs font-medium text-slate-500">Notlar</span>
                                            <button onclick="showNoteInput(<?= $task['id'] ?>)" class="text-xs text-brand-600 hover:text-brand-700 font-medium flex items-center gap-0.5">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> Ekle
                                            </button>
                                        </div>
                                        <div id="task-notes-<?= $task['id'] ?>" class="space-y-2">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div id="note-input-<?= $task['id'] ?>" class="hidden mt-2">
                                            <textarea id="note-textarea-<?= $task['id'] ?>" rows="3" placeholder="Not ekle..."
                                                class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-400 resize-none"
                                                onkeydown="if(event.key==='Escape'){hideNoteInput(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveTaskNote(<?= $task['id'] ?>)}"></textarea>
                                            <div class="flex gap-1.5 mt-1">
                                                <button onclick="saveTaskNote(<?= $task['id'] ?>)" class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-2.5 py-1 rounded-lg">Kaydet</button>
                                                <button onclick="hideNoteInput(<?= $task['id'] ?>)" class="text-xs text-slate-500 px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-50">İptal</button>
                                                <span class="text-xs text-slate-400 self-center">Ctrl+Enter</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <!-- Yorumlar -->
                                <div class="col-span-2 mt-2 pt-4 border-t border-slate-100">
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3 flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                        Yorumlar
                                    </h4>
                                    <div id="comments-<?= $task['id'] ?>" class="space-y-3 mb-3 bg-slate-50 rounded-xl p-3 min-h-[60px]">
                                        <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                    </div>
                                    <div class="flex flex-col gap-2 mt-2" onclick="event.stopPropagation()">
                                        <textarea id="comment-input-<?= $task['id'] ?>" rows="2"
                                            placeholder="Yorum yazın..."
                                            class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg resize-none focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"></textarea>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <label class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 cursor-pointer px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                                Dosya Ekle
                                                <input type="file" class="hidden comment-file-input" data-task-id="<?= $task['id'] ?>" multiple accept="image/*,video/*,.pdf">
                                            </label>
                                            <div id="comment-files-<?= $task['id'] ?>" class="flex flex-wrap gap-1"></div>
                                            <button onclick="submitComment(<?= $task['id'] ?>)"
                                                class="ml-auto inline-flex items-center gap-1.5 text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                                                Gönder
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
        </div>
    </div>
        </div><!-- /milestone-block (faz içi) -->
        <?php endforeach; // phase milestones ?>
    </div>
</div>
<?php endforeach; // phases ?>

<!-- FAZ ATANMAMIŞ -->
<?php if (!empty($msNoPhase)): ?>
<?php if (!empty($phases)): ?>
<div class="flex items-center gap-2 my-3">
    <div class="flex-1 h-px bg-slate-200"></div>
    <span class="text-xs text-slate-400 px-2">Faz Atanmamış</span>
    <div class="flex-1 h-px bg-slate-200"></div>
</div>
<?php endif; ?>
<div id="msNoPhaseWrap" data-phase-ms-wrap="1" data-phase-id="" class="space-y-2">
<?php foreach ($msNoPhase as $ms):
    $msTasks      = $tasksByMilestone[$ms['id']] ?? [];
    $totalMsTasks = count($msTasks);
    $doneMsTasks  = count(array_filter($msTasks, fn($t) => $t['status'] === 'tamamlandı'));
    $msDonePct    = $totalMsTasks > 0 ? round($doneMsTasks / $totalMsTasks * 100) : 0;
    $msDuration   = array_sum(array_filter(array_column($msTasks, 'duration_minutes')));
    $msDurLabel   = $msDuration > 0 ? ($msDuration >= 60 ? round($msDuration/60, 1) . ' sa' : $msDuration . ' dk') : null;
    $msId         = $ms['id'];
?>
<div class="milestone-block mb-3" id="ms-block-<?= $msId ?>" data-ms-id="<?= $msId ?>">
    <!-- Milestone başlık -->
    <div class="milestone-header flex items-center gap-2 px-3 py-2.5 rounded-t-xl select-none" style="background:#3b82f6">
        <div class="ms-drag-handle cursor-grab active:cursor-grabbing p-1 text-white/40 hover:text-white/80 flex-shrink-0" title="Sıralamak için sürükle">
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="7" r="1.5"/><circle cx="15" cy="7" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="17" r="1.5"/><circle cx="15" cy="17" r="1.5"/></svg>
        </div>
        <div class="flex-1 flex items-center gap-3 min-w-0 cursor-pointer" onclick="toggleMilestone(<?= $msId ?>)">
            <?php if (!empty($ms['is_done'])): ?>
            <!-- Tamamlandı: yeşil checkmark animasyonlu -->
            <span class="flex-shrink-0 relative w-5 h-5" title="Tamamlandı">
                <svg class="w-5 h-5 text-emerald-300" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" class="ms-check-path"/>
                </svg>
            </span>
            <?php else: ?>
            <!-- Devam ediyor: dönen spinner -->
            <span class="flex-shrink-0 w-5 h-5 animate-spin" title="Devam ediyor" style="animation-duration:2s">
                <svg class="w-5 h-5 text-white/70" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
            </span>
            <?php endif; ?>
            <span class="font-semibold text-white text-sm truncate"><?= htmlspecialchars($ms['title']) ?></span>
            <?php if (!empty($ms['due_date'])): ?>
            <span class="text-xs text-white/60 flex-shrink-0">
                <svg class="w-3 h-3 inline -mt-0.5 mr-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <?= date('d.m.Y', strtotime($ms['due_date'])) ?>
            </span>
            <?php endif; ?>
            <?php if ($totalMsTasks > 0): ?>
            <span class="text-xs text-white/90 font-medium flex-shrink-0"><?= $doneMsTasks ?>/<?= $totalMsTasks ?></span>
            <div class="w-20 bg-white/20 rounded-full h-1.5 flex-shrink-0">
                <div class="bg-white rounded-full h-1.5 transition-all" style="width:<?= $msDonePct ?>%"></div>
            </div>
            <span class="text-xs text-white/70 flex-shrink-0">%<?= $msDonePct ?></span>
            <?php endif; ?>
            <?php if ($msDurLabel): ?>
            <span class="text-xs text-white/70 flex-shrink-0 flex items-center gap-0.5">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0"/></svg>
                <?= $msDurLabel ?>
            </span>
            <?php endif; ?>
            <span class="ms-unread-badge hidden items-center gap-1 text-xs font-bold text-white bg-blue-700 px-1.5 py-0.5 rounded-full animate-pulse flex-shrink-0" id="ms-unread-<?= $msId ?>"><svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg><span class="ms-badge-count"></span></span>
        </div>
        <div class="flex items-center gap-2 flex-shrink-0">
            <?php if ($isSeoTeam): ?>
            <button onclick="event.stopPropagation(); toggleMilestoneDone(<?= $msId ?>, <?= empty($ms['is_done']) ? 'true' : 'false' ?>)" id="ms-done-btn-<?= $msId ?>"
                class="p-1 <?= !empty($ms['is_done']) ? 'text-emerald-300 hover:text-white' : 'text-white/50 hover:text-emerald-300' ?> rounded transition-colors" title="<?= !empty($ms['is_done']) ? 'Tamamlandıyı Geri Al' : 'Tamamlandı olarak işaretle' ?>">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
            </button>
            <button onclick="event.stopPropagation(); openEditMilestoneModal(<?= htmlspecialchars(json_encode($ms)) ?>)"
                class="p-1 text-white/70 hover:text-white rounded transition-colors" title="Düzenle">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </button>
            <button onclick="event.stopPropagation(); openCreateTask(<?= $msId ?>)"
                class="p-1.5 text-white/80 hover:text-white rounded-lg hover:bg-white/20 transition-colors" title="Görev Ekle">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            </button>
            <button onclick="event.stopPropagation(); openCloneMilestoneModal(<?= $msId ?>, <?= htmlspecialchars(json_encode($ms['title'])) ?>)"
                class="p-1 text-white/70 hover:text-white rounded transition-colors" title="Milestone'ı Klonla">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
            </button>
            <button onclick="event.stopPropagation(); openBulkTargetPageModal(<?= $msId ?>)"
                class="p-1 text-white/70 hover:text-white rounded transition-colors" title="Toplu Hedef Sayfa Değiştir">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
            </button>
            <button onclick="event.stopPropagation(); if(confirm('Bu milestone\'ı silmek istediğinize emin misiniz?')) deleteMilestone(<?= $msId ?>)"
                class="p-1 text-white/70 hover:text-red-200 rounded transition-colors" title="Sil">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            </button>
            <?php endif; ?>
            <!-- Toggle switch -->
            <button onclick="toggleMilestone(<?= $msId ?>)" title="Görevleri Göster/Gizle"
                class="relative inline-flex items-center w-9 h-5 rounded-full transition-colors duration-200 focus:outline-none ms-toggle-btn" id="toggle-btn-<?= $msId ?>"
                style="background:rgba(255,255,255,0.3)">
                <span class="inline-block w-3.5 h-3.5 bg-white rounded-full shadow transform transition-transform duration-200 ms-toggle-knob translate-x-4" id="toggle-knob-<?= $msId ?>"></span>
            </button>
        </div>
    </div>

    <!-- Milestone açıklaması -->
    <?php if ($ms['description']): ?>
    <div class="milestone-desc hidden bg-brand-50 border-x border-brand-200 px-5 py-3" id="ms-desc-<?= $msId ?>">
        <p class="text-sm text-brand-800 leading-relaxed"><?= nl2br(htmlspecialchars($ms['description'])) ?></p>
    </div>
    <?php endif; ?>

    <!-- Görev tablosu -->
    <div class="bg-white border border-slate-200 rounded-b-xl overflow-hidden hidden" id="ms-tasks-<?= $msId ?>" data-done="<?= $ms['is_done'] ? 1 : 0 ?>">
        <div class="overflow-x-auto">
        <table class="w-full text-sm task-table" data-milestone="<?= $msId ?>">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-200">
                    <th class="w-8 px-3 py-2.5"></th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider">Görev</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Dönem</th>
                    <th class="px-1 py-2.5 w-6"></th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-32">Kapsam</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-36">Durum</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Öncelik</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-32">Kategori</th>
                    <th class="hidden text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-24">Hedeflenen Tarih</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Tamamlanma Tarihi</th>
                    <th class="text-center px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-20">Son Kontrol</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-32">Atanan</th>
                    <th class="w-20 px-3 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="task-list-body" id="taskList-<?= $msId ?>" data-milestone-id="<?= $msId ?>">
                <?php if (empty($msTasks)): ?>
                <tr class="ms-empty-placeholder" id="ms-empty-<?= $msId ?>">
                    <td colspan="12" class="px-5 py-4 text-sm text-slate-400 italic">Görevi buraya sürükleyin veya + butonunu kullanın</td>
                </tr>
                <?php endif; ?>
                <?php if (empty($ms['is_done'])): foreach ($msTasks as $task): ?>
                <?php renderTaskRow($task, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik, $statusLabels, $statusInlineStyles, $statusDotColors); ?>
                <!-- Detail row -->
                <tr class="task-detail hidden" id="detail-<?= $task['id'] ?>">
                    <td colspan="12" class="px-0 py-0">
                        <div class="bg-slate-50/80 border-t border-slate-100 px-6 py-5">
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div>
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Açıklama</h4>
                                    <div id="desc-view-<?= $task['id'] ?>"
                                        onclick="event.stopPropagation(); toggleDescEdit(<?= $task['id'] ?>)"
                                        class="text-sm text-slate-700 leading-relaxed min-h-[2rem] cursor-text rounded-lg px-2 py-1 -mx-2 hover:bg-slate-100/70 transition-colors group"
                                        title="Düzenlemek için tıkla">
                                        <?= $task['description'] ? nl2br(htmlspecialchars($task['description'])) : '<span class="text-slate-400 italic">Açıklama eklemek için tıkla...</span>' ?>
                                    </div>
                                    <div id="desc-edit-<?= $task['id'] ?>" class="hidden" onclick="event.stopPropagation()">
                                        <textarea id="desc-textarea-<?= $task['id'] ?>" rows="4"
                                            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg resize-y focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"
                                            onkeydown="if(event.key==='Escape'){toggleDescEdit(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveDescription(<?= $task['id'] ?>)}"
                                        ><?= htmlspecialchars($task['description'] ?? '') ?></textarea>
                                        <div class="flex gap-2 mt-1.5 items-center">
                                            <button onclick="saveDescription(<?= $task['id'] ?>)"
                                                class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">Kaydet</button>
                                            <button onclick="toggleDescEdit(<?= $task['id'] ?>)"
                                                class="text-xs text-slate-500 hover:text-slate-700 px-3 py-1.5 rounded-lg border border-slate-200 hover:border-slate-300 transition-colors">İptal</button>
                                            <span class="text-xs text-slate-400 ml-1">Ctrl+Enter ile kaydet, Esc ile iptal</span>
                                        </div>
                                    </div>
                                    <div class="mt-3 flex flex-wrap gap-4 text-xs text-slate-500">
                                        <span>Oluşturulma: <?= date('d.m.Y H:i', strtotime($task['created_at'])) ?></span>
                                    </div>
                                    <!-- Ekler -->
                                    <div class="mt-4">
                                        <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3">Ekler</h4>
                                        <div id="attachments-<?= $task['id'] ?>" class="space-y-2">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div class="mt-3 flex items-center gap-2">
                                            <button onclick="event.stopPropagation(); openAttachFileModal(<?= $task['id'] ?>)"
                                                class="inline-flex items-center gap-1.5 text-xs text-brand-600 hover:text-brand-700 font-medium px-2.5 py-1.5 rounded-lg border border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                                Dosya Yükle
                                            </button>
                                            <?php if ($isSeoTeam): ?>
                                            <button onclick="event.stopPropagation(); openAttachLinkModal(<?= $task['id'] ?>)"
                                                class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 font-medium px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                                Bağlantı Ekle
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <!-- Görev Verileri (Sağ Kolon) -->
                                <div onclick="event.stopPropagation()">
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3 flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5 text-brand-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                        Görev Verileri
                                    </h4>
                                    <!-- Maddeler -->
                                    <div class="mb-4">
                                        <div class="flex items-center justify-between mb-1.5">
                                            <span class="text-xs font-medium text-slate-500">Maddeler</span>
                                            <button onclick="showItemInput(<?= $task['id'] ?>)" class="text-xs text-brand-600 hover:text-brand-700 font-medium flex items-center gap-0.5">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> Ekle
                                            </button>
                                        </div>
                                        <div id="task-items-<?= $task['id'] ?>" class="space-y-1">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div id="item-input-<?= $task['id'] ?>" class="hidden mt-2">
                                            <textarea id="item-textarea-<?= $task['id'] ?>" rows="2" placeholder="Madde ekle (her satır ayrı madde)..."
                                                class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-400 resize-none"
                                                onkeydown="if(event.key==='Escape'){hideItemInput(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveTaskItems(<?= $task['id'] ?>)}"></textarea>
                                            <div class="flex gap-1.5 mt-1">
                                                <button onclick="saveTaskItems(<?= $task['id'] ?>)" class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-2.5 py-1 rounded-lg">Kaydet</button>
                                                <button onclick="hideItemInput(<?= $task['id'] ?>)" class="text-xs text-slate-500 px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-50">İptal</button>
                                                <span class="text-xs text-slate-400 self-center">Ctrl+Enter</span>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Notlar -->
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <span class="text-xs font-medium text-slate-500">Notlar</span>
                                            <button onclick="showNoteInput(<?= $task['id'] ?>)" class="text-xs text-brand-600 hover:text-brand-700 font-medium flex items-center gap-0.5">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> Ekle
                                            </button>
                                        </div>
                                        <div id="task-notes-<?= $task['id'] ?>" class="space-y-2">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div id="note-input-<?= $task['id'] ?>" class="hidden mt-2">
                                            <textarea id="note-textarea-<?= $task['id'] ?>" rows="3" placeholder="Not ekle..."
                                                class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-400 resize-none"
                                                onkeydown="if(event.key==='Escape'){hideNoteInput(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveTaskNote(<?= $task['id'] ?>)}"></textarea>
                                            <div class="flex gap-1.5 mt-1">
                                                <button onclick="saveTaskNote(<?= $task['id'] ?>)" class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-2.5 py-1 rounded-lg">Kaydet</button>
                                                <button onclick="hideNoteInput(<?= $task['id'] ?>)" class="text-xs text-slate-500 px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-50">İptal</button>
                                                <span class="text-xs text-slate-400 self-center">Ctrl+Enter</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <!-- Yorumlar -->
                                <div class="col-span-2 mt-2 pt-4 border-t border-slate-100">
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3 flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                        Yorumlar
                                    </h4>
                                    <div id="comments-<?= $task['id'] ?>" class="space-y-3 mb-3 bg-slate-50 rounded-xl p-3 min-h-[60px]">
                                        <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                    </div>
                                    <div class="flex flex-col gap-2 mt-2" onclick="event.stopPropagation()">
                                        <textarea id="comment-input-<?= $task['id'] ?>" rows="2"
                                            placeholder="Yorum yazın..."
                                            class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg resize-none focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"></textarea>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <label class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 cursor-pointer px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                                Dosya Ekle
                                                <input type="file" class="hidden comment-file-input" data-task-id="<?= $task['id'] ?>" multiple accept="image/*,video/*,.pdf">
                                            </label>
                                            <div id="comment-files-<?= $task['id'] ?>" class="flex flex-wrap gap-1"></div>
                                            <button onclick="submitComment(<?= $task['id'] ?>)"
                                                class="ml-auto inline-flex items-center gap-1.5 text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                                                Gönder
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
        </div>
    </div>
</div><!-- /milestone-block -->
<?php endforeach; // msNoPhase ?>
</div><!-- /msNoPhaseWrap -->
<?php endif; // msNoPhase ?>
<?php endif; // milestones ?>
<?php endif; // filteredTasks empty/else ?>
