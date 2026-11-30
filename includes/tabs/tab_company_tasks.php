<?php
// includes/tabs/tab_company_tasks.php
// project.php tarafından require ile yüklenir
// Erişilebilir değişkenler: $projectId, $project, $tasks, $milestones, $isSeoTeam, $user, ...
?>

<?php
$ctStatusFilter = $_GET['ct_status'] ?? '';
$filteredCTasks = $ctStatusFilter
    ? array_filter($companyTasks, fn($t) => $t['status'] === $ctStatusFilter)
    : $companyTasks;

// Milestone'a göre grupla
$ctByMilestone  = []; // milestone_id => [tasks]
$ctNoMilestone  = []; // milestone'suz
foreach ($filteredCTasks as $ct) {
    $msId = $ct['milestone_id'] ?? null;
    if ($msId && isset($ctMilestoneMap[$msId])) {
        $ctByMilestone[$msId][] = $ct;
    } else {
        $ctNoMilestone[] = $ct;
    }
}

$ctGroups = ['beklemede'=>[],'ilerliyor'=>[],'tamamlandı'=>[],'durduruldu'=>[],'iptal edildi'=>[]];
foreach ($companyTasks as $ct) {
    if (isset($ctGroups[$ct['status']])) $ctGroups[$ct['status']][] = $ct;
}
?>
<!-- Filtre bar -->
<div class="flex items-center gap-2 mb-5 flex-wrap">
    <?php
    $ctStatuses = [
        '' => ['label'=>'Tümü', 'count'=>count($companyTasks), 'color'=>'bg-slate-600 text-white border-slate-600'],
        'beklemede'   => ['label'=>'Beklemede',   'count'=>count($ctGroups['beklemede']),   'color'=>'bg-slate-100 text-slate-600 border-slate-200'],
        'ilerliyor'   => ['label'=>'İlerliyor',   'count'=>count($ctGroups['ilerliyor']),   'color'=>'bg-blue-100 text-blue-600 border-blue-200'],
        'tamamlandı'  => ['label'=>'Tamamlandı',  'count'=>count($ctGroups['tamamlandı']),  'color'=>'bg-emerald-100 text-emerald-600 border-emerald-200'],
        'durduruldu'  => ['label'=>'Durduruldu',  'count'=>count($ctGroups['durduruldu']),  'color'=>'bg-orange-100 text-orange-600 border-orange-200'],
    ];
    ?>
    <!-- Tab geçiş toggle -->
    <a href="?id=<?= $projectId ?>&tab=tasks"
        class="inline-flex items-center gap-2 text-xs font-semibold px-2.5 py-1.5 rounded-full border transition-all duration-200 bg-brand-50 text-brand-700 border-brand-300"
        title="Tüm proje görevlerini göster">
        <span class="relative inline-flex w-8 h-4 rounded-full bg-brand-600 transition-colors duration-200 flex-shrink-0">
            <span class="absolute top-0.5 left-0.5 w-3 h-3 bg-white rounded-full shadow-sm transition-transform duration-200 translate-x-4"></span>
        </span>
        Tüm Görevler
    </a>
    <?php foreach ($ctStatuses as $sv => $meta): ?>
    <?php if ($sv === '' || $meta['count'] > 0): ?>
    <a href="?id=<?= $projectId ?>&tab=company_tasks<?= $sv ? '&ct_status='.urlencode($sv) : '' ?><?= $ctShowAll ? '&ct_show_all=1' : '' ?>"
       class="px-3 py-1.5 text-xs font-medium rounded-full border transition-colors
       <?= $ctStatusFilter === $sv ? $meta['color'] : 'text-slate-500 border-slate-200 hover:border-slate-300' ?>">
        <?= $meta['label'] ?> (<?= $meta['count'] ?>)
    </a>
    <?php endif; ?>
    <?php endforeach; ?>
</div>

<!-- Görev tablosu — tasks sekmesiyle aynı format -->
<?php if (empty($filteredCTasks)): ?>
<div class="text-center py-16 text-slate-300">
    <svg class="w-10 h-10 mx-auto mb-3 opacity-40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
    <p class="text-sm">Bu filtre için görev yok</p>
</div>
<?php else: ?>
<?php

// Firma görevi detay satırı
function renderCtDetailRow($ct, $isSeoTeam) { ?>
<tr class="task-detail hidden" id="detail-<?= $ct['id'] ?>">
    <td colspan="12" class="px-0 py-0">
        <div class="bg-slate-50/80 border-t border-slate-100 px-6 py-5">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Açıklama</h4>
                        <button onclick="event.stopPropagation(); toggleDescEdit(<?= $ct['id'] ?>)"
                            class="text-xs text-slate-400 hover:text-brand-600 transition-colors flex items-center gap-1">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                            Düzenle
                        </button>
                    </div>
                    <div id="desc-view-<?= $ct['id'] ?>" class="text-sm text-slate-700 leading-relaxed">
                        <?= $ct['description'] ? nl2br(htmlspecialchars($ct['description'])) : '<span class="text-slate-400 italic">Açıklama eklenmemiş</span>' ?>
                    </div>
                    <div id="desc-edit-<?= $ct['id'] ?>" class="hidden" onclick="event.stopPropagation()">
                        <textarea id="desc-textarea-<?= $ct['id'] ?>" rows="4"
                            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg resize-y focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"
                        ><?= htmlspecialchars($ct['description'] ?? '') ?></textarea>
                        <div class="flex gap-2 mt-1.5">
                            <button onclick="saveDescription(<?= $ct['id'] ?>)"
                                class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">Kaydet</button>
                            <button onclick="toggleDescEdit(<?= $ct['id'] ?>)"
                                class="text-xs text-slate-500 hover:text-slate-700 px-3 py-1.5 rounded-lg border border-slate-200 hover:border-slate-300 transition-colors">İptal</button>
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-4 text-xs text-slate-500">
                        <span>Oluşturulma: <?= date('d.m.Y H:i', strtotime($ct['created_at'])) ?></span>
                    </div>
                </div>
                <div>
                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3">Ekler</h4>
                    <div id="attachments-<?= $ct['id'] ?>" class="space-y-2">
                        <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                    </div>
                    <div class="mt-3 flex items-center gap-2">
                        <button onclick="event.stopPropagation(); openAttachFileModal(<?= $ct['id'] ?>)"
                            class="inline-flex items-center gap-1.5 text-xs text-brand-600 hover:text-brand-700 font-medium px-2.5 py-1.5 rounded-lg border border-brand-200 hover:bg-brand-50 transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                            Dosya Yükle
                        </button>
                        <?php if ($isSeoTeam): ?>
                        <button onclick="event.stopPropagation(); openAttachLinkModal(<?= $ct['id'] ?>)"
                            class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 font-medium px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-brand-200 hover:bg-brand-50 transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                            Bağlantı Ekle
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
                <!-- Yorumlar -->
                <div class="col-span-2 mt-2 pt-4 border-t border-slate-100">
                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3 flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                        Yorumlar
                    </h4>
                    <div id="comments-<?= $ct['id'] ?>" class="space-y-3 mb-3 bg-slate-50 rounded-xl p-3 min-h-[60px]">
                        <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                    </div>
                    <div class="flex flex-col gap-2 mt-2" onclick="event.stopPropagation()">
                        <textarea id="comment-input-<?= $ct['id'] ?>" rows="2"
                            placeholder="Yorum yazın..."
                            class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg resize-none focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"></textarea>
                        <div class="flex items-center gap-2 flex-wrap">
                            <label class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 cursor-pointer px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-brand-200 hover:bg-brand-50 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                Dosya Ekle
                                <input type="file" class="hidden comment-file-input" data-task-id="<?= $ct['id'] ?>" multiple accept="image/*,video/*,.pdf">
                            </label>
                            <div id="comment-files-<?= $ct['id'] ?>" class="flex flex-wrap gap-1"></div>
                            <button onclick="submitComment(<?= $ct['id'] ?>)"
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
<?php }

// Ortak thead HTML — tekrar yazmamak için
function ctThead(): void { ?>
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
<?php } ?>

<div class="space-y-2" id="ctMilestoneWrap">

<?php // ── Milestone'suz görevler (varsa) ─────────────────────────
if (!empty($ctNoMilestone)): ?>
<div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
    <table class="w-full text-sm task-table">
        <?php ctThead(); ?>
        <tbody id="companyTaskList" class="divide-y divide-slate-100 task-list-body" data-milestone-id="0">
            <?php foreach ($ctNoMilestone as $ct):
                renderTaskRow($ct, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik, $statusLabels, $statusInlineStyles, $statusDotColors);
                renderCtDetailRow($ct, $isSeoTeam);
            endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; // ctNoMilestone ?>

<?php // ── Milestone gruplu görevler ────────────────────────────────
foreach ($ctMilestones as $ms):
    $msId  = $ms['id'];
    if (empty($ctByMilestone[$msId])) continue;
    $msTasks = $ctByMilestone[$msId];
    $msDone  = count(array_filter($msTasks, fn($t) => $t['status'] === 'tamamlandı'));
    $msTotal = count($msTasks);
    $msPct   = $msTotal > 0 ? round($msDone / $msTotal * 100) : 0;
?>
<div class="milestone-block mb-3" id="ct-ms-block-<?= $msId ?>" data-ms-id="<?= $msId ?>">
    <!-- Milestone başlık -->
    <div class="flex items-center gap-2 px-3 py-2.5 rounded-t-xl select-none" style="background:#3b82f6">
        <div class="ms-drag-handle cursor-grab active:cursor-grabbing p-1 text-white/40 hover:text-white/80 flex-shrink-0" title="Sıralamak için sürükle">
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="7" r="1.5"/><circle cx="15" cy="7" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="17" r="1.5"/><circle cx="15" cy="17" r="1.5"/></svg>
        </div>
        <div class="flex-1 flex items-center gap-3 min-w-0 cursor-pointer" onclick="toggleCtMilestone(<?= $msId ?>)">
            <?php if (!empty($ms['is_done'])): ?>
            <span class="flex-shrink-0 w-5 h-5" title="Tamamlandı">
                <svg class="w-5 h-5 text-emerald-300" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" class="ms-check-path"/>
                </svg>
            </span>
            <?php else: ?>
            <span class="flex-shrink-0 w-5 h-5 animate-spin" title="Devam ediyor" style="animation-duration:2s">
                <svg class="w-5 h-5 text-white/70" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
            </span>
            <?php endif; ?>
            <span class="font-semibold text-white text-sm truncate"><?= htmlspecialchars($ms['title']) ?></span>
            <?php if ($ms['due_date']): ?>
            <span class="text-xs text-white/70 flex-shrink-0"><?= date('d.m.Y', strtotime($ms['due_date'])) ?></span>
            <?php endif; ?>
            <span class="text-xs text-white/90 font-medium flex-shrink-0"><?= $msDone ?>/<?= $msTotal ?></span>
            <div class="w-20 bg-white/20 rounded-full h-1.5 flex-shrink-0">
                <div class="bg-white rounded-full h-1.5 transition-all" style="width:<?= $msPct ?>%"></div>
            </div>
            <span class="text-xs text-white/70 flex-shrink-0">%<?= $msPct ?></span>
        </div>
        <button onclick="toggleCtMilestone(<?= $msId ?>)" title="Görevleri Göster/Gizle"
            class="relative inline-flex items-center w-9 h-5 rounded-full transition-colors duration-200 focus:outline-none" id="ct-toggle-btn-<?= $msId ?>"
            style="background:rgba(255,255,255,0.3)">
            <span class="inline-block w-3.5 h-3.5 bg-white rounded-full shadow transform transition-transform duration-200 translate-x-4" id="ct-toggle-knob-<?= $msId ?>"></span>
        </button>
    </div>
    <!-- Görev tablosu -->
    <div id="ct-ms-body-<?= $msId ?>" class="bg-white border border-t-0 border-slate-200 rounded-b-xl overflow-hidden">
        <div class="overflow-x-auto">
        <table class="w-full text-sm task-table">
            <?php ctThead(); ?>
            <tbody class="divide-y divide-slate-100 task-list-body" id="companyTaskList-<?= $msId ?>" data-milestone-id="<?= $msId ?>">
                <?php foreach ($msTasks as $ct):
                    renderTaskRow($ct, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik, $statusLabels, $statusInlineStyles, $statusDotColors);
                    renderCtDetailRow($ct, $isSeoTeam);
                endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
<?php endforeach; // milestones ?>

</div><!-- /space-y-2 -->
<?php endif; // filteredCTasks empty ?>
