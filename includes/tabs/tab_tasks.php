<?php
// includes/tabs/tab_tasks.php — Kanban (expand-on-click kart detayı)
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

// Faz haritası
$phMap = [];
foreach ($phases as $ph) { $phMap[$ph['id']] = $ph; }

// Milestone → Faz adı
$msPhaseLabel = [];
foreach ($milestones as $ms) {
    if (!empty($ms['phase_id']) && isset($phMap[$ms['phase_id']])) {
        $msPhaseLabel[$ms['id']] = $phMap[$ms['phase_id']]['title'];
    }
}

// Görevleri sütunlara ayır
$colTasks = ['beklemede' => [], 'ilerliyor' => [], 'durduruldu' => [], 'tamamlandı' => []];
foreach ($filteredTasks as $task) {
    $st = $task['status'] ?? 'beklemede';
    if (!isset($colTasks[$st])) $colTasks['beklemede'][] = $task;
    else $colTasks[$st][] = $task;
}

// Kategori listesi (filtre dropdown)
$allCategories = [];
foreach ($tasks as $t) {
    if (!empty($t['category_id']) && !isset($allCategories[$t['category_id']])) {
        $allCategories[$t['category_id']] = ['name' => $t['category_name'], 'color' => $t['category_color'] ?? '#94a3b8'];
    }
}

// Öncelik renk/etiket (closure)
$taskPrioMeta = fn(string $p): array => match(true) {
    $p === 'acil'   => ['label' => 'Acil',   'cls' => 'bg-red-100 text-red-700'],
    $p === 'yüksek' => ['label' => 'Yüksek', 'cls' => 'bg-orange-100 text-orange-700'],
    $p === 'orta'   => ['label' => 'Orta',   'cls' => 'bg-amber-100 text-amber-700'],
    default         => ['label' => 'Düşük',  'cls' => 'bg-slate-100 text-slate-500'],
};

$isSeoTeam = in_array($currentUserRole ?? '', ['admin', 'seo_team']);
?>

<!-- ── TOOLBAR ──────────────────────────────────────────────────────────── -->
<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div class="flex items-center gap-2">
        <select id="kanbanCatFilter" onchange="applyKanbanFilter()"
            class="text-sm border border-slate-200 rounded-lg px-3 py-1.5 bg-white text-slate-600 focus:outline-none focus:ring-2 focus:ring-brand-300">
            <option value="">Tüm Kategoriler</option>
            <?php foreach ($allCategories as $cid => $cat): ?>
                <option value="<?= $cid ?>" <?= (($_GET['cat'] ?? '') == $cid ? 'selected' : '') ?>>
                    <?= htmlspecialchars($cat['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <span class="text-xs text-slate-400 ml-1"><?= count($filteredTasks) ?> görev</span>
    </div>

    <div class="flex items-center gap-2">
        <a href="?id=<?= $projectId ?>&tab=workflow"
           class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 transition-colors">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h10M4 14h6"/>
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
        'slate'   => ['header' => 'bg-slate-100 text-slate-600',   'dot' => 'bg-slate-400',   'border' => 'border-slate-200',  'count' => 'bg-slate-200 text-slate-600'],
        'blue'    => ['header' => 'bg-blue-50 text-blue-700',      'dot' => 'bg-blue-500',    'border' => 'border-blue-100',   'count' => 'bg-blue-100 text-blue-700'],
        'amber'   => ['header' => 'bg-amber-50 text-amber-700',    'dot' => 'bg-amber-500',   'border' => 'border-amber-100',  'count' => 'bg-amber-100 text-amber-700'],
        'emerald' => ['header' => 'bg-emerald-50 text-emerald-700','dot' => 'bg-emerald-500', 'border' => 'border-emerald-100','count' => 'bg-emerald-100 text-emerald-700'],
    ];
    $cm  = $colorMap[$col['color']];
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
        <span class="text-xs font-medium px-1.5 py-0.5 rounded-full <?= $cm['count'] ?>" id="colCount-<?= $status ?>"><?= $cnt ?></span>
    </div>

    <!-- Kart listesi -->
    <div id="col-<?= $status ?>"
         data-status="<?= $status ?>"
         class="kanban-col flex-1 flex flex-col gap-2 px-0.5 pb-2 min-h-[200px] rounded-xl transition-colors"
         style="outline: 2px dashed transparent; outline-offset: 4px;">

        <?php foreach ($colTasks[$status] as $task):
            $msId  = $task['milestone_id'] ?? null;
            $ms    = $msId ? ($milestoneMap[$msId] ?? null) : null;
            $phLbl = $msId && isset($msPhaseLabel[$msId]) ? $msPhaseLabel[$msId] : null;
            $prio  = $taskPrioMeta($task['priority'] ?? 'düşük');
            $catClr = $task['category_color'] ?? '#94a3b8';
            $tid   = $task['id'];
        ?>
        <!-- Kart -->
        <div class="kanban-card bg-white rounded-xl border border-slate-200 shadow-sm transition-all"
             data-id="<?= $tid ?>"
             data-status="<?= htmlspecialchars($task['status'] ?? 'beklemede') ?>">

            <!-- Kart üst satırı (tıklanabilir) -->
            <div class="flex items-start gap-2 px-3 pt-3 pb-2 cursor-pointer select-none"
                 onclick="toggleCardExpand(<?= $tid ?>, event)">

                <!-- Kategori renk noktası -->
                <span class="mt-0.5 w-2.5 h-2.5 rounded-full flex-shrink-0" style="background:<?= htmlspecialchars($catClr) ?>"></span>

                <!-- Başlık + meta -->
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-slate-800 leading-snug line-clamp-2 group-hover:text-brand-700">
                        <?= htmlspecialchars($task['title']) ?>
                    </p>
                    <!-- Küçük meta: öncelik, ay, saat -->
                    <div class="flex flex-wrap items-center gap-1.5 mt-1">
                        <span class="text-[10px] font-medium px-1.5 py-0.5 rounded-full <?= $prio['cls'] ?>"><?= $prio['label'] ?></span>
                        <?php if (!empty($task['work_month'])): ?>
                        <span class="text-[10px] text-slate-400"><?= htmlspecialchars($task['work_month']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($task['estimated_hours'])): ?>
                        <span class="text-[10px] text-slate-400 inline-flex items-center gap-0.5">
                            <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <?= $task['estimated_hours'] ?>s
                        </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Sağ: düzenle ikonu + chevron -->
                <div class="flex items-center gap-1 flex-shrink-0">
                    <?php if ($isSeoTeam): ?>
                    <button onclick="quickEditTask(<?= $tid ?>, event)"
                            title="Düzenle"
                            class="p-1 rounded-lg text-slate-300 hover:text-brand-500 hover:bg-brand-50 transition-colors">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                        </svg>
                    </button>
                    <?php endif; ?>
                    <!-- Chevron -->
                    <svg id="chevron-<?= $tid ?>" class="w-3.5 h-3.5 text-slate-300 transition-transform duration-200"
                         fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </div>
            </div><!-- /kart üst satırı -->

            <!-- Faz + Milestone badge'lar (her zaman görünür, küçük) -->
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

            <!-- EXPAND İÇERİĞİ (varsayılan gizli) -->
            <div id="expand-<?= $tid ?>" class="hidden border-t border-slate-100">
                <!-- Spinner (ilk açılışta) -->
                <div id="expandSpinner-<?= $tid ?>" class="flex items-center justify-center py-5 text-slate-300">
                    <svg class="animate-spin w-5 h-5" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                    </svg>
                </div>
                <!-- Yüklenen içerik -->
                <div id="expandBody-<?= $tid ?>" class="hidden px-3 py-3 space-y-2.5 text-sm text-slate-700">
                </div>
            </div>

            <!-- Atanan (her zaman altta) -->
            <?php if (!empty($task['assignee_name'])): ?>
            <div class="px-3 pb-2.5 flex items-center gap-1 text-[10px] text-slate-400">
                <span class="w-4 h-4 rounded-full bg-brand-100 text-brand-600 flex items-center justify-center font-bold text-[9px]">
                    <?= mb_strtoupper(mb_substr($task['assignee_name'], 0, 1)) ?>
                </span>
                <?= htmlspecialchars(mb_strimwidth($task['assignee_name'], 0, 14, '…')) ?>
                <?php if (!empty($task['items_count']) && $task['items_count'] > 0): ?>
                <span class="ml-auto inline-flex items-center gap-0.5">
                    <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    <?= $task['items_count'] ?>
                </span>
                <?php endif; ?>
            </div>
            <?php elseif (!empty($task['items_count']) && $task['items_count'] > 0): ?>
            <div class="px-3 pb-2.5 flex items-center justify-end gap-0.5 text-[10px] text-slate-400">
                <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <?= $task['items_count'] ?>
            </div>
            <?php else: ?>
            <div class="pb-1"></div>
            <?php endif; ?>

        </div><!-- /kanban-card -->
        <?php endforeach; ?>

        <!-- Boş sütun placeholder -->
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


<!-- ── KANBAN JS ─────────────────────────────────────────────────────────── -->
<script>
// ── Kategori filtresi ────────────────────────────────────────────
function applyKanbanFilter() {
    const cat = document.getElementById('kanbanCatFilter').value;
    const url = new URL(window.location.href);
    if (cat) url.searchParams.set('cat', cat); else url.searchParams.delete('cat');
    window.location.href = url.toString();
}

// ── Kart expand (aşağı açılır detay) ────────────────────────────
const _expandCache = {}; // task_id → data (cache, tekrar fetch etme)

function toggleCardExpand(taskId, event) {
    // Drag sırasında expand açılmasın
    if (event && event.target.closest('[data-sortable-handle]')) return;

    const expandEl  = document.getElementById('expand-' + taskId);
    const chevron   = document.getElementById('chevron-' + taskId);
    const spinner   = document.getElementById('expandSpinner-' + taskId);
    const body      = document.getElementById('expandBody-' + taskId);
    const card      = expandEl.closest('.kanban-card');

    const isOpen = !expandEl.classList.contains('hidden');

    if (isOpen) {
        // Kapat
        expandEl.classList.add('hidden');
        chevron.style.transform = 'rotate(0deg)';
        card.classList.remove('ring-2', 'ring-brand-200', 'shadow-md');
        return;
    }

    // Aç
    expandEl.classList.remove('hidden');
    chevron.style.transform = 'rotate(180deg)';
    card.classList.add('ring-2', 'ring-brand-200', 'shadow-md');

    if (_expandCache[taskId]) {
        renderExpandBody(taskId, _expandCache[taskId]);
        return;
    }

    // İlk açılış: fetch
    spinner.classList.remove('hidden');
    body.classList.add('hidden');

    fetch(`api/tasks.php?id=${taskId}&detail=1`)
        .then(r => r.json())
        .then(data => {
            if (data.error) {
                spinner.classList.add('hidden');
                body.innerHTML = `<p class="text-red-500 text-xs">${data.error}</p>`;
                body.classList.remove('hidden');
                return;
            }
            _expandCache[taskId] = data;
            renderExpandBody(taskId, data);
        })
        .catch(() => {
            spinner.classList.add('hidden');
            body.innerHTML = `<p class="text-red-500 text-xs">Yüklenemedi.</p>`;
            body.classList.remove('hidden');
        });
}

function renderExpandBody(taskId, t) {
    const spinner = document.getElementById('expandSpinner-' + taskId);
    const body    = document.getElementById('expandBody-'    + taskId);

    const statusLabels = {
        'beklemede':'Yapılacak','ilerliyor':'Devam Ediyor',
        'durduruldu':'Beklemede','tamamlandı':'Tamamlandı'
    };
    const prioColors = {
        'acil':'text-red-600 font-semibold','yüksek':'text-orange-600 font-semibold',
        'orta':'text-amber-600','düşük':'text-slate-400'
    };

    let html = '';

    // Açıklama
    if (t.description) {
        html += `<p class="text-xs text-slate-600 leading-relaxed whitespace-pre-wrap border-l-2 border-brand-200 pl-2">${escHtml(t.description)}</p>`;
    }

    // Meta satırı
    const meta = [];
    if (t.phase_name)     meta.push(`<span class="bg-indigo-50 text-indigo-600 px-1.5 py-0.5 rounded-full border border-indigo-100">📐 ${escHtml(t.phase_name)}</span>`);
    if (t.milestone_name) meta.push(`<span class="bg-sky-50 text-sky-600 px-1.5 py-0.5 rounded-full border border-sky-100">🏁 ${escHtml(t.milestone_name)}</span>`);
    if (t.target_page_url) meta.push(`<a href="${escHtml(t.target_page_url)}" target="_blank" class="text-brand-600 hover:underline truncate max-w-[140px] block">🔗 ${escHtml(t.target_page_keyword || t.target_page_url)}</a>`);
    if (meta.length) {
        html += `<div class="flex flex-wrap gap-1 text-[10px]">${meta.join('')}</div>`;
    }

    // Alt bilgiler (subcategory, due date)
    const info = [];
    if (t.subcategory_name) info.push(`<span><span class="text-slate-400">Alt kategori:</span> ${escHtml(t.subcategory_name)}</span>`);
    if (t.due_date)         info.push(`<span><span class="text-slate-400">Bitiş:</span> ${escHtml(t.due_date.split('T')[0])}</span>`);
    if (info.length) {
        html += `<div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">${info.join('')}</div>`;
    }

    // Madde listesi (task_items) — varsa
    if (t.items && t.items.length > 0) {
        const done  = t.items.filter(i => i.is_used).length;
        const total = t.items.length;
        const pct   = Math.round(done / total * 100);
        html += `<div class="pt-1">
            <div class="flex items-center justify-between mb-1 text-xs text-slate-500">
                <span>Maddeler</span>
                <span>${done}/${total}</span>
            </div>
            <div class="w-full bg-slate-100 rounded-full h-1.5 mb-2">
                <div class="bg-brand-500 h-1.5 rounded-full transition-all" style="width:${pct}%"></div>
            </div>
            <ul class="space-y-0.5">
                ${t.items.map(i => `
                <li class="flex items-start gap-1.5 text-xs ${i.is_used ? 'line-through text-slate-400' : 'text-slate-700'}">
                    <svg class="w-3 h-3 mt-0.5 flex-shrink-0 ${i.is_used ? 'text-emerald-500' : 'text-slate-300'}" fill="${i.is_used ? 'currentColor' : 'none'}" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    ${escHtml(i.content)}
                </li>`).join('')}
            </ul>
        </div>`;
    }

    if (!html) {
        html = `<p class="text-xs text-slate-400 italic">Ek bilgi yok.</p>`;
    }

    spinner.classList.add('hidden');
    body.innerHTML = html;
    body.classList.remove('hidden');
}

// ── Düzenle ikonu → doğrudan editTask modal ──────────────────────
function quickEditTask(taskId, event) {
    event.stopPropagation(); // kart expand'ı tetikleme

    if (_expandCache[taskId]) {
        if (typeof editTask === 'function') editTask(_expandCache[taskId]);
        return;
    }
    // Cache yoksa fetch et, sonra aç
    fetch(`api/tasks.php?id=${taskId}&detail=1`)
        .then(r => r.json())
        .then(data => {
            if (data.error) { showKanbanToast('Görev yüklenemedi', 'error'); return; }
            _expandCache[taskId] = data;
            if (typeof editTask === 'function') editTask(data);
        })
        .catch(() => showKanbanToast('Bağlantı hatası', 'error'));
}

function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ── SortableJS Kanban ────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Sortable === 'undefined') {
        const s = document.createElement('script');
        s.src = 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js';
        s.onload = initKanbanSortable;
        document.head.appendChild(s);
    } else {
        initKanbanSortable();
    }
});

function initKanbanSortable() {
    document.querySelectorAll('.kanban-col').forEach(col => {
        Sortable.create(col, {
            group: 'kanban',
            animation: 150,
            ghostClass: 'kanban-ghost',
            chosenClass: 'kanban-chosen',
            dragClass: 'kanban-drag',
            delay: 100,
            delayOnTouchOnly: true,
            filter: '.kanban-empty-placeholder',
            // Expand açıkken drag başlarsa kapat
            onStart: function(evt) {
                const tid = evt.item.dataset.id;
                const exp = document.getElementById('expand-' + tid);
                if (exp && !exp.classList.contains('hidden')) {
                    exp.classList.add('hidden');
                    const ch = document.getElementById('chevron-' + tid);
                    if (ch) ch.style.transform = 'rotate(0deg)';
                    evt.item.classList.remove('ring-2','ring-brand-200','shadow-md');
                }
            },
            onEnd: function (evt) {
                const card      = evt.item;
                const taskId    = card.dataset.id;
                const toColEl   = evt.to;
                const newStatus = toColEl.dataset.status;
                const oldStatus = card.dataset.status;

                updateEmptyPlaceholders();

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
    const badge = document.getElementById('colCount-' + status);
    if (!badge) return;
    badge.textContent = Math.max(0, (parseInt(badge.textContent) || 0) + delta);
}

function updateEmptyPlaceholders() {
    document.querySelectorAll('.kanban-col').forEach(col => {
        const cards = col.querySelectorAll('.kanban-card');
        let ph = col.querySelector('.kanban-empty-placeholder');
        if (cards.length === 0) {
            if (!ph) {
                ph = document.createElement('div');
                ph.className = 'kanban-empty-placeholder flex flex-col items-center justify-center gap-2 py-8 rounded-xl border-2 border-dashed border-slate-200 text-slate-300 select-none pointer-events-none';
                ph.innerHTML = `<svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg><span class="text-xs">Görev yok</span>`;
                col.appendChild(ph);
            }
        } else if (ph) {
            ph.remove();
        }
    });
}

// ── Toast ─────────────────────────────────────────────────────────
function showKanbanToast(msg, type = 'success') {
    let toast = document.getElementById('kanbanToast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'kanbanToast';
        toast.className = 'fixed bottom-5 right-5 z-[9999] px-4 py-2.5 rounded-xl shadow-lg text-sm font-medium transition-all duration-300';
        toast.style.transform = 'translateY(10px)';
        toast.style.opacity   = '0';
        document.body.appendChild(toast);
    }
    toast.textContent = msg;
    toast.style.background = type === 'error' ? '#ef4444' : '#10b981';
    toast.style.color = '#fff';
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

// Drag CSS
const kanbanStyle = document.createElement('style');
kanbanStyle.textContent = `
.kanban-ghost  { opacity:0.3; border:2px dashed #6366f1; border-radius:12px; }
.kanban-chosen { box-shadow:0 8px 25px rgba(0,0,0,0.15); transform:rotate(1deg); }
.kanban-drag   { opacity:0.9; }
.kanban-col.sortable-over { outline-color:#6366f1 !important; background:#f5f3ff; }
`;
document.head.appendChild(kanbanStyle);
</script>
