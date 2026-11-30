<?php
// includes/tabs/tab_tasks.php — Kanban (düz liste, Faz/MS badge'ları kart üzerinde)
// SortableJS: sıra değişikliği (sort_order) + çapraz sütun (status değişikliği)
?>

<?php
// ── VERİ HAZIRLAMA ─────────────────────────────────────────────────────────
$filteredTasks = $tasks;
if (isset($_GET['cat']) && $_GET['cat'] !== '') {
    $filteredTasks = array_filter($filteredTasks, fn($t) => $t['category_id'] == $_GET['cat']);
}

// Kanban sütunları
$kanbanCols = [
    'beklemede'  => ['label' => 'Yapılacak',    'color' => 'slate',   'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
    'ilerliyor'  => ['label' => 'Devam Ediyor', 'color' => 'blue',    'icon' => 'M13 10V3L4 14h7v7l9-11h-7z'],
    'durduruldu' => ['label' => 'Beklemede',    'color' => 'amber',   'icon' => 'M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z'],
    'tamamlandı' => ['label' => 'Tamamlandı',   'color' => 'emerald', 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
];

// Faz haritası (project.php zaten $phaseMap oluşturuyor, güvence için yeniden)
$phMap = [];
foreach ($phases as $ph) { $phMap[$ph['id']] = $ph; }

// Milestone → Faz adını hazırla (kart badge'ı için)
// $milestoneMap zaten project.php'de var
$msPhaseLabel = []; // milestone_id => faz adı kısa
foreach ($milestones as $ms) {
    if (!empty($ms['phase_id']) && isset($phMap[$ms['phase_id']])) {
        $msPhaseLabel[$ms['id']] = $phMap[$ms['phase_id']]['title'];
    }
}

// Görevleri sütunlara ayır
$colTasks = ['beklemede' => [], 'ilerliyor' => [], 'durduruldu' => [], 'tamamlandı' => []];
foreach ($filteredTasks as $task) {
    $st = $task['status'] ?? 'beklemede';
    if (!isset($colTasks[$st])) $colTasks['beklemede'][] = $task; // bilinmeyen → yapılacak
    else $colTasks[$st][] = $task;
}

// Kategori listesi (filtre dropdown)
$allCategories = [];
foreach ($tasks as $t) {
    if (!empty($t['category_id']) && !isset($allCategories[$t['category_id']])) {
        $allCategories[$t['category_id']] = ['name' => $t['category_name'], 'color' => $t['category_color'] ?? '#94a3b8'];
    }
}

// Öncelik renk/etiket (closure — redeclare hatası yok)
$taskPrioMeta = fn(string $p): array => match(true) {
    $p === 'acil'   => ['label' => 'Acil',   'cls' => 'bg-red-100 text-red-700'],
    $p === 'yüksek' => ['label' => 'Yüksek', 'cls' => 'bg-red-100 text-red-700'],
    $p === 'orta'   => ['label' => 'Orta',   'cls' => 'bg-amber-100 text-amber-700'],
    default         => ['label' => 'Düşük',  'cls' => 'bg-slate-100 text-slate-500'],
};

$isSeoTeam = in_array($currentUserRole ?? '', ['admin', 'seo_team']);
?>

<!-- ── TOOLBAR ──────────────────────────────────────────────────────────── -->
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="flex items-center gap-2">
        <!-- Kategori filtre -->
        <select id="kanbanCatFilter" onchange="applyKanbanFilter()"
            class="text-sm border border-slate-200 rounded-lg px-3 py-1.5 bg-white text-slate-600 focus:outline-none focus:ring-2 focus:ring-brand-300">
            <option value="">Tüm Kategoriler</option>
            <?php foreach ($allCategories as $cid => $cat): ?>
                <option value="<?= $cid ?>" <?= (($_GET['cat'] ?? '') == $cid ? 'selected' : '') ?>>
                    <?= htmlspecialchars($cat['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <span class="text-xs text-slate-400 ml-1">
            <?= count($filteredTasks) ?> görev
        </span>
    </div>

    <div class="flex items-center gap-2">
        <!-- İş Akışı bağlantısı -->
        <a href="?id=<?= $projectId ?>&tab=workflow"
           class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 transition-colors">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M4 6h16M4 10h10M4 14h6"/>
            </svg>
            İş Akışı
        </a>

        <?php if ($isSeoTeam): ?>
        <button onclick="openAddTaskModal(null)"
            class="inline-flex items-center gap-1.5 bg-brand-500 hover:bg-brand-600 text-white text-xs font-medium px-3 py-1.5 rounded-lg transition-colors">
            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
            </svg>
            Görev Ekle
        </button>
        <?php endif; ?>
    </div>
</div>

<!-- ── KANBAN BOARD ─────────────────────────────────────────────────────── -->
<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4" id="kanbanBoard">

<?php foreach ($kanbanCols as $status => $col):
    $colorMap = [
        'slate'   => ['header' => 'bg-slate-100 text-slate-600',  'dot' => 'bg-slate-400',    'border' => 'border-slate-200',  'count' => 'bg-slate-200 text-slate-600'],
        'blue'    => ['header' => 'bg-blue-50 text-blue-700',     'dot' => 'bg-blue-500',     'border' => 'border-blue-100',   'count' => 'bg-blue-100 text-blue-700'],
        'amber'   => ['header' => 'bg-amber-50 text-amber-700',   'dot' => 'bg-amber-500',    'border' => 'border-amber-100',  'count' => 'bg-amber-100 text-amber-700'],
        'emerald' => ['header' => 'bg-emerald-50 text-emerald-700','dot' => 'bg-emerald-500', 'border' => 'border-emerald-100','count' => 'bg-emerald-100 text-emerald-700'],
    ];
    $cm = $colorMap[$col['color']];
    $cnt = count($colTasks[$status]);
?>

<div class="flex flex-col min-h-[400px]">

    <!-- Sütun başlığı -->
    <div class="flex items-center justify-between px-3 py-2.5 rounded-xl mb-3 <?= $cm['header'] ?>">
        <div class="flex items-center gap-2">
            <svg class="w-4 h-4 opacity-70" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="<?= $col['icon'] ?>"/>
            </svg>
            <span class="text-sm font-semibold"><?= $col['label'] ?></span>
        </div>
        <span class="text-xs font-medium px-1.5 py-0.5 rounded-full <?= $cm['count'] ?>"><?= $cnt ?></span>
    </div>

    <!-- Kart listesi (SortableJS bağlanır) -->
    <div id="col-<?= $status ?>"
         data-status="<?= $status ?>"
         class="kanban-col flex-1 flex flex-col gap-2.5 px-0.5 pb-2 min-h-[200px] rounded-xl transition-colors"
         style="outline: 2px dashed transparent; outline-offset: 4px;">

        <?php foreach ($colTasks[$status] as $task):
            $msId   = $task['milestone_id'] ?? null;
            $ms     = $msId ? ($milestoneMap[$msId] ?? null) : null;
            $phLbl  = $msId && isset($msPhaseLabel[$msId]) ? $msPhaseLabel[$msId] : null;
            $prio   = $taskPrioMeta($task['priority'] ?? 'düşük');
            $catClr = $task['category_color'] ?? '#94a3b8';
        ?>
        <div class="kanban-card bg-white rounded-xl border border-slate-200 shadow-sm hover:shadow-md transition-all cursor-pointer group"
             data-id="<?= $task['id'] ?>"
             data-status="<?= htmlspecialchars($task['status'] ?? 'beklemede') ?>"
             onclick="openTaskModal(<?= $task['id'] ?>)">

            <!-- Üst şerit: kategori rengi + öncelik -->
            <div class="flex items-center justify-between px-3 pt-2.5 pb-1">
                <div class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full flex-shrink-0" style="background:<?= htmlspecialchars($catClr) ?>"></span>
                    <span class="text-xs text-slate-400 truncate max-w-[100px]"><?= htmlspecialchars($task['category_name'] ?? '') ?></span>
                </div>
                <span class="text-[10px] font-medium px-1.5 py-0.5 rounded-full <?= $prio['cls'] ?>">
                    <?= $prio['label'] ?>
                </span>
            </div>

            <!-- Görev başlığı -->
            <div class="px-3 pb-2">
                <p class="text-sm font-medium text-slate-800 leading-snug group-hover:text-brand-700 transition-colors line-clamp-2">
                    <?= htmlspecialchars($task['title']) ?>
                </p>
            </div>

            <!-- Faz + Milestone badge'ları -->
            <?php if ($phLbl || $ms): ?>
            <div class="flex flex-wrap gap-1 px-3 pb-2">
                <?php if ($phLbl): ?>
                <span class="inline-flex items-center gap-0.5 text-[10px] font-medium bg-indigo-50 text-indigo-600 px-1.5 py-0.5 rounded-full border border-indigo-100">
                    <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0l-4-4m4 4l-4 4"/></svg>
                    <?= htmlspecialchars($phLbl) ?>
                </span>
                <?php endif; ?>
                <?php if ($ms): ?>
                <span class="inline-flex items-center gap-0.5 text-[10px] font-medium bg-sky-50 text-sky-600 px-1.5 py-0.5 rounded-full border border-sky-100">
                    <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 18.657A8 8 0 016.343 7.343"/></svg>
                    <?= mb_strimwidth(htmlspecialchars($ms['title']), 0, 22, '…') ?>
                </span>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Alt bilgi: atanan, süre, ay -->
            <div class="flex items-center justify-between px-3 pt-1.5 pb-2.5 border-t border-slate-100 mt-0.5">
                <div class="flex items-center gap-2">
                    <?php if (!empty($task['assignee_name'])): ?>
                    <span class="inline-flex items-center gap-1 text-[10px] text-slate-500">
                        <span class="w-4 h-4 rounded-full bg-brand-100 text-brand-600 flex items-center justify-center font-bold text-[9px]">
                            <?= mb_strtoupper(mb_substr($task['assignee_name'], 0, 1)) ?>
                        </span>
                        <?= htmlspecialchars(mb_strimwidth($task['assignee_name'], 0, 10, '…')) ?>
                    </span>
                    <?php endif; ?>
                </div>
                <div class="flex items-center gap-2 text-[10px] text-slate-400">
                    <?php if (!empty($task['work_month'])): ?>
                    <span><?= htmlspecialchars($task['work_month']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($task['estimated_hours'])): ?>
                    <span class="inline-flex items-center gap-0.5">
                        <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <?= $task['estimated_hours'] ?>s
                    </span>
                    <?php endif; ?>
                    <?php if (!empty($task['items_count']) && $task['items_count'] > 0): ?>
                    <span class="inline-flex items-center gap-0.5">
                        <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                        <?= $task['items_count'] ?>
                    </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- Boş sütun placeholder (SortableJS drop hedefi için) -->
        <?php if ($cnt === 0): ?>
        <div class="kanban-empty-placeholder flex flex-col items-center justify-center gap-2 py-8 rounded-xl border-2 border-dashed border-slate-200 text-slate-300 select-none pointer-events-none">
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span class="text-xs">Görev yok</span>
        </div>
        <?php endif; ?>

    </div><!-- /kanban-col -->

</div><!-- /column wrapper -->

<?php endforeach; ?>
</div><!-- /kanbanBoard -->


<!-- ── GÖREV DETAY MODAL (slide-in) ─────────────────────────────────────── -->
<div id="taskModal" class="fixed inset-0 z-50 hidden">
    <!-- Overlay -->
    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" onclick="closeTaskModal()"></div>
    <!-- Panel -->
    <div id="taskModalPanel"
         class="absolute top-0 right-0 h-full w-full max-w-2xl bg-white shadow-2xl flex flex-col
                translate-x-full transition-transform duration-300 ease-out">
        <!-- Başlık bar -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200 flex-shrink-0">
            <h3 id="taskModalTitle" class="text-base font-semibold text-slate-800 truncate pr-4">Görev Detayı</h3>
            <button onclick="closeTaskModal()" class="text-slate-400 hover:text-slate-600 transition-colors p-1 rounded-lg hover:bg-slate-100">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <!-- İçerik -->
        <div id="taskModalBody" class="flex-1 overflow-y-auto px-6 py-5">
            <div class="flex items-center justify-center h-32 text-slate-300">
                <svg class="animate-spin w-6 h-6" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                </svg>
            </div>
        </div>
        <!-- Footer -->
        <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-slate-200 flex-shrink-0">
            <a id="taskModalEditLink" href="#"
               class="inline-flex items-center gap-1.5 text-sm text-brand-600 hover:text-brand-700 font-medium">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                </svg>
                Düzenle
            </a>
            <button onclick="closeTaskModal()"
                    class="px-4 py-2 text-sm text-slate-500 hover:text-slate-700 transition-colors">
                Kapat
            </button>
        </div>
    </div>
</div>


<!-- ── KANBAN JS ─────────────────────────────────────────────────────────── -->
<script>
// ── Kategori filtresi ────────────────────────────────────────────
function applyKanbanFilter() {
    const cat = document.getElementById('kanbanCatFilter').value;
    const url = new URL(window.location.href);
    if (cat) url.searchParams.set('cat', cat);
    else url.searchParams.delete('cat');
    url.searchParams.delete('status'); // eski status param temizle
    window.location.href = url.toString();
}

// ── Task Modal ───────────────────────────────────────────────────
function openTaskModal(taskId) {
    const modal = document.getElementById('taskModal');
    const panel = document.getElementById('taskModalPanel');
    const body  = document.getElementById('taskModalBody');
    const editLink = document.getElementById('taskModalEditLink');

    // Spinner
    body.innerHTML = `<div class="flex items-center justify-center h-32 text-slate-300">
        <svg class="animate-spin w-6 h-6" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
        </svg></div>`;

    modal.classList.remove('hidden');
    requestAnimationFrame(() => { panel.style.transform = 'translateX(0)'; });

    editLink.href = `?id=<?= $projectId ?>&tab=tasks&edit=${taskId}`;

    fetch(`api/tasks.php?id=${taskId}&detail=1`)
        .then(r => r.json())
        .then(data => {
            if (data.error) { body.innerHTML = `<p class="text-red-500 text-sm">${data.error}</p>`; return; }
            renderTaskDetail(data, body);
            const titleEl = document.getElementById('taskModalTitle');
            if (titleEl && data.title) titleEl.textContent = data.title;
            // "Düzenle" butonunu mevcut editTask() fonksiyonuna bağla
            editLink.removeAttribute('href');
            editLink.onclick = function(e) {
                e.preventDefault();
                closeTaskModal();
                if (typeof editTask === 'function') {
                    editTask(data);
                }
            };
        })
        .catch(() => { body.innerHTML = `<p class="text-red-500 text-sm">Yüklenemedi.</p>`; });
}

function closeTaskModal() {
    const modal = document.getElementById('taskModal');
    const panel = document.getElementById('taskModalPanel');
    panel.style.transform = 'translateX(100%)';
    setTimeout(() => modal.classList.add('hidden'), 300);
}

function renderTaskDetail(t, container) {
    const statusLabels = {
        'beklemede':'Yapılacak','ilerliyor':'Devam Ediyor',
        'durduruldu':'Beklemede','tamamlandı':'Tamamlandı'
    };
    const prioMap = {
        'yüksek':'text-red-600','acil':'text-red-700','orta':'text-amber-600','düşük':'text-slate-500'
    };
    const html = `
        <div class="space-y-4">
            <div>
                <p class="text-xs font-medium text-slate-400 uppercase tracking-wide mb-1">Durum</p>
                <span class="inline-block text-sm font-medium text-slate-700 bg-slate-100 px-2 py-0.5 rounded-lg">
                    ${statusLabels[t.status] ?? t.status}
                </span>
            </div>
            ${t.description ? `<div>
                <p class="text-xs font-medium text-slate-400 uppercase tracking-wide mb-1">Açıklama</p>
                <p class="text-sm text-slate-700 leading-relaxed whitespace-pre-wrap">${escHtml(t.description)}</p>
            </div>` : ''}
            <div class="grid grid-cols-2 gap-3">
                ${t.assignee_name ? `<div>
                    <p class="text-xs text-slate-400 mb-0.5">Atanan</p>
                    <p class="text-sm font-medium text-slate-700">${escHtml(t.assignee_name)}</p>
                </div>` : ''}
                ${t.priority ? `<div>
                    <p class="text-xs text-slate-400 mb-0.5">Öncelik</p>
                    <p class="text-sm font-semibold ${prioMap[t.priority] ?? ''}">${escHtml(t.priority)}</p>
                </div>` : ''}
                ${t.work_month ? `<div>
                    <p class="text-xs text-slate-400 mb-0.5">Çalışma Ayı</p>
                    <p class="text-sm text-slate-700">${escHtml(t.work_month)}</p>
                </div>` : ''}
                ${t.estimated_hours ? `<div>
                    <p class="text-xs text-slate-400 mb-0.5">Tahmini Süre</p>
                    <p class="text-sm text-slate-700">${escHtml(String(t.estimated_hours))} saat</p>
                </div>` : ''}
            </div>
            ${t.category_name ? `<div>
                <p class="text-xs text-slate-400 mb-0.5">Kategori</p>
                <span class="inline-flex items-center gap-1.5 text-sm text-slate-700">
                    <span class="w-2.5 h-2.5 rounded-full" style="background:${escHtml(t.category_color??'#94a3b8')}"></span>
                    ${escHtml(t.category_name)}
                </span>
            </div>` : ''}
        </div>`;
    container.innerHTML = html;
}

function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ESC ile kapat
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeTaskModal(); });

// ── SortableJS Kanban ────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Sortable === 'undefined') {
        // SortableJS yüklü değilse dinamik yükle
        const s = document.createElement('script');
        s.src = 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js';
        s.onload = initKanbanSortable;
        document.head.appendChild(s);
    } else {
        initKanbanSortable();
    }
});

function initKanbanSortable() {
    const cols = document.querySelectorAll('.kanban-col');
    cols.forEach(col => {
        Sortable.create(col, {
            group: 'kanban',
            animation: 150,
            ghostClass: 'kanban-ghost',
            chosenClass: 'kanban-chosen',
            dragClass: 'kanban-drag',
            delay: 80,
            delayOnTouchOnly: true,
            filter: '.kanban-empty-placeholder',
            onEnd: function (evt) {
                const card      = evt.item;
                const taskId    = card.dataset.id;
                const toColEl   = evt.to;
                const newStatus = toColEl.dataset.status;
                const oldStatus = card.dataset.status;

                // Boş placeholder'ı gizle/göster
                updateEmptyPlaceholders();

                // 1) Durum değiştiyse → PUT ile status güncelle
                if (newStatus !== oldStatus) {
                    card.dataset.status = newStatus;
                    updateColCount(oldStatus, -1);
                    updateColCount(newStatus, +1);

                    fetch(`api/tasks.php?id=${taskId}`, {
                        method: 'PUT',
                        headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({ status: newStatus })
                    })
                    .then(r => r.json())
                    .then(d => {
                        if (!d.success && !d.ok) showKanbanToast('Durum güncellenemedi', 'error');
                        else showKanbanToast('Durum güncellendi');
                    })
                    .catch(() => showKanbanToast('Bağlantı hatası', 'error'));
                }

                // 2) Sıralama: her sütundaki kartları topla ve sort_order güncelle
                const cards = Array.from(toColEl.querySelectorAll('.kanban-card'));
                const items = cards.map((c, i) => ({ id: parseInt(c.dataset.id), order: i + 1 }));
                if (items.length > 1) {
                    fetch('api/tasks.php', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({ action: 'reorder', items })
                    }).catch(() => {});
                }
            }
        });
    });
}

function updateColCount(status, delta) {
    const colEl = document.getElementById('col-' + status);
    if (!colEl) return;
    // Sütun başlığındaki badge'ı güncelle
    const colWrapper = colEl.closest('.flex.flex-col');
    if (!colWrapper) return;
    const badge = colWrapper.querySelector('.rounded-full.font-medium.px-1\\.5');
    if (!badge) return;
    const cur = parseInt(badge.textContent) || 0;
    badge.textContent = Math.max(0, cur + delta);
}

function updateEmptyPlaceholders() {
    document.querySelectorAll('.kanban-col').forEach(col => {
        const cards = col.querySelectorAll('.kanban-card');
        let placeholder = col.querySelector('.kanban-empty-placeholder');
        if (cards.length === 0) {
            if (!placeholder) {
                placeholder = document.createElement('div');
                placeholder.className = 'kanban-empty-placeholder flex flex-col items-center justify-center gap-2 py-8 rounded-xl border-2 border-dashed border-slate-200 text-slate-300 select-none pointer-events-none';
                placeholder.innerHTML = `<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg><span class="text-xs">Görev yok</span>`;
                col.appendChild(placeholder);
            }
        } else if (placeholder) {
            placeholder.remove();
        }
    });
}

// ── Toast bildirimi ───────────────────────────────────────────────
function showKanbanToast(msg, type = 'success') {
    let toast = document.getElementById('kanbanToast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'kanbanToast';
        toast.className = 'fixed bottom-5 right-5 z-[9999] px-4 py-2.5 rounded-xl shadow-lg text-sm font-medium transition-all duration-300 translate-y-10 opacity-0';
        document.body.appendChild(toast);
    }
    toast.textContent = msg;
    toast.className = toast.className.replace(/bg-\S+/g, '');
    toast.classList.add(type === 'error' ? 'bg-red-500' : 'bg-emerald-500', 'text-white');
    requestAnimationFrame(() => {
        toast.style.transform = 'translateY(0)';
        toast.style.opacity   = '1';
    });
    clearTimeout(toast._timer);
    toast._timer = setTimeout(() => {
        toast.style.transform = 'translateY(10px)';
        toast.style.opacity   = '0';
    }, 2800);
}

// Drag görsel efektleri için CSS
const kanbanStyle = document.createElement('style');
kanbanStyle.textContent = `
.kanban-ghost  { opacity: 0.35; border: 2px dashed #6366f1; border-radius: 12px; }
.kanban-chosen { box-shadow: 0 8px 25px rgba(0,0,0,0.15); transform: rotate(1.5deg); }
.kanban-drag   { opacity: 0.9; }
.kanban-col.sortable-over { outline-color: #6366f1 !important; background: #f5f3ff; }
`;
document.head.appendChild(kanbanStyle);
</script>
