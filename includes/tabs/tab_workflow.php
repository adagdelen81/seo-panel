<?php
// includes/tabs/tab_workflow.php — İş Akışı: Faz > Milestone > Görev başlıkları (zarif ağaç)
?>

<?php
// ── VERİ HAZIRLAMA ─────────────────────────────────────────────────────────
// $phases, $milestones, $tasks, $milestoneMap, $phaseMap zaten project.php'de hazır

// Faz haritası (project.php'de $phaseMap var, ama güvence olarak)
if (!isset($phMap)) {
    $phMap = [];
    foreach ($phases as $ph) { $phMap[$ph['id']] = $ph; }
}

// Milestone → Faz grupla
$msByPhase   = [];
$msOrphaned  = [];
foreach ($milestones as $ms) {
    if (!empty($ms['phase_id']) && isset($phMap[$ms['phase_id']])) {
        $msByPhase[$ms['phase_id']][] = $ms;
    } else {
        $msOrphaned[] = $ms;
    }
}

// Görevleri milestone_id bazlı grupla
$tasksByMs = [];
$noMsTasks = [];
foreach ($tasks as $task) {
    $msId = $task['milestone_id'] ?? null;
    if ($msId) $tasksByMs[$msId][] = $task;
    else        $noMsTasks[] = $task;
}

// Durum → renk/kısa etiket
function wfStatusPill(string $st): string {
    return match($st) {
        'ilerliyor'  => '<span class="inline-block text-[9px] font-semibold bg-blue-100 text-blue-600 px-1.5 py-px rounded-full">Devam</span>',
        'tamamlandı' => '<span class="inline-block text-[9px] font-semibold bg-emerald-100 text-emerald-600 px-1.5 py-px rounded-full">✓</span>',
        'durduruldu' => '<span class="inline-block text-[9px] font-semibold bg-amber-100 text-amber-700 px-1.5 py-px rounded-full">Bekl.</span>',
        default      => '',
    };
}

// İlerleme yüzdesi hesapla
function wfProgress(array $tasks): int {
    if (!$tasks) return 0;
    $done = count(array_filter($tasks, fn($t) => $t['status'] === 'tamamlandı'));
    return (int) round($done / count($tasks) * 100);
}

$totalTasks    = count($tasks);
$doneTasks     = count(array_filter($tasks, fn($t) => $t['status'] === 'tamamlandı'));
$overallPct    = $totalTasks ? (int) round($doneTasks / $totalTasks * 100) : 0;
?>

<!-- ── ÜST ÖZET ─────────────────────────────────────────────────────────── -->
<div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
        <h2 class="text-base font-semibold text-slate-800">İş Akışı</h2>
        <p class="text-xs text-slate-400 mt-0.5">Faz → Milestone → Görev hiyerarşisi</p>
    </div>
    <div class="flex items-center gap-4">
        <!-- Genel ilerleme -->
        <div class="flex items-center gap-2.5">
            <div class="relative w-9 h-9">
                <svg class="w-9 h-9 -rotate-90" viewBox="0 0 36 36">
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke="#e2e8f0" stroke-width="3"/>
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke="#6366f1" stroke-width="3"
                            stroke-dasharray="<?= round($overallPct * 97.4 / 100, 1) ?> 97.4"
                            stroke-linecap="round"/>
                </svg>
                <span class="absolute inset-0 flex items-center justify-center text-[9px] font-bold text-slate-700">
                    <?= $overallPct ?>%
                </span>
            </div>
            <div class="text-xs">
                <p class="font-medium text-slate-700"><?= $doneTasks ?>/<?= $totalTasks ?></p>
                <p class="text-slate-400">görev tamam</p>
            </div>
        </div>

        <a href="?id=<?= $projectId ?>&tab=tasks"
           class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 transition-colors bg-slate-100 hover:bg-brand-50 px-3 py-1.5 rounded-lg">
            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7"/>
            </svg>
            Pano Görünümü
        </a>
    </div>
</div>

<!-- ── FAZ AĞACI ─────────────────────────────────────────────────────────── -->
<div class="space-y-4" id="workflowTree">

<?php
$phaseOrder = $phases;

// Atanmamış milestone ve görevleri en sona eklemek için "sahte faz" trick yok,
// ayrı blok olarak render edilecek.
foreach ($phaseOrder as $ph):
    $phId       = $ph['id'];
    $phMss      = $msByPhase[$phId] ?? [];
    // Bu fazdaki tüm görevler
    $phTasks = [];
    foreach ($phMss as $ms) {
        foreach (($tasksByMs[$ms['id']] ?? []) as $t) $phTasks[] = $t;
    }
    $phPct  = wfProgress($phTasks);
    $phDone = count(array_filter($phTasks, fn($t) => $t['status'] === 'tamamlandı'));
    $phCnt  = count($phTasks);
    $allDone = $phCnt > 0 && $phDone === $phCnt;
?>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">

    <!-- Faz başlığı (tıklanabilir toggle) -->
    <button type="button"
            onclick="wfToggle('phase-<?= $phId ?>')"
            class="w-full flex items-center justify-between px-5 py-3.5 text-left hover:bg-slate-50 transition-colors">
        <div class="flex items-center gap-3">
            <!-- Renk/ikon -->
            <div class="flex-shrink-0 w-7 h-7 rounded-lg flex items-center justify-center
                        <?= $allDone ? 'bg-emerald-100' : 'bg-indigo-100' ?>">
                <?php if ($allDone): ?>
                <svg class="w-4 h-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                </svg>
                <?php else: ?>
                <svg class="w-4 h-4 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M19 11H5m14 0l-4-4m4 4l-4 4"/>
                </svg>
                <?php endif; ?>
            </div>
            <div>
                <p class="text-sm font-semibold text-slate-800"><?= htmlspecialchars($ph['name']) ?></p>
                <p class="text-xs text-slate-400 mt-px"><?= count($phMss) ?> milestone &middot; <?= $phCnt ?> görev</p>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <!-- İlerleme bar -->
            <?php if ($phCnt > 0): ?>
            <div class="flex items-center gap-2 text-xs text-slate-500">
                <div class="w-20 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                    <div class="h-full rounded-full transition-all duration-500
                                <?= $allDone ? 'bg-emerald-500' : 'bg-indigo-500' ?>"
                         style="width:<?= $phPct ?>%"></div>
                </div>
                <span class="font-medium text-slate-600 w-7 text-right"><?= $phPct ?>%</span>
            </div>
            <?php endif; ?>

            <!-- Chevron -->
            <svg id="wf-chev-phase-<?= $phId ?>"
                 class="w-4 h-4 text-slate-400 transition-transform duration-200"
                 style="<?= $allDone ? '' : 'transform:rotate(-180deg)' ?>"
                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
        </div>
    </button>

    <!-- Milestone listesi -->
    <div id="phase-<?= $phId ?>" class="wf-phase-body divide-y divide-slate-100 <?= $allDone ? 'hidden' : '' ?>">

        <?php if (empty($phMss)): ?>
        <div class="px-5 py-4 text-xs text-slate-400 italic">Bu fazda milestone yok.</div>
        <?php endif; ?>

        <?php foreach ($phMss as $ms):
            $msTasks  = $tasksByMs[$ms['id']] ?? [];
            $msPct    = wfProgress($msTasks);
            $msDone   = count(array_filter($msTasks, fn($t) => $t['status'] === 'tamamlandı'));
            $msCnt    = count($msTasks);
            $msAllDone= $msCnt > 0 && $msDone === $msCnt;
        ?>

        <div class="px-5 py-3">
            <!-- Milestone başlığı -->
            <button type="button"
                    onclick="wfToggle('ms-<?= $ms['id'] ?>')"
                    class="w-full flex items-center justify-between text-left group">
                <div class="flex items-center gap-2.5">
                    <div class="flex-shrink-0 w-5 h-5 rounded-md flex items-center justify-center
                                <?= $msAllDone ? 'bg-emerald-100' : 'bg-sky-100' ?>">
                        <?php if ($msAllDone): ?>
                        <svg class="w-3 h-3 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                        </svg>
                        <?php else: ?>
                        <svg class="w-3 h-3 text-sky-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M17.657 18.657A8 8 0 016.343 7.343"/>
                        </svg>
                        <?php endif; ?>
                    </div>
                    <span class="text-sm font-medium text-slate-700 group-hover:text-sky-700 transition-colors">
                        <?= htmlspecialchars($ms['name']) ?>
                    </span>
                    <span class="text-xs text-slate-400">(<?= $msDone ?>/<?= $msCnt ?>)</span>
                </div>

                <div class="flex items-center gap-2">
                    <?php if ($msCnt > 0): ?>
                    <div class="w-16 h-1 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full rounded-full <?= $msAllDone ? 'bg-emerald-400' : 'bg-sky-400' ?>"
                             style="width:<?= $msPct ?>%"></div>
                    </div>
                    <?php endif; ?>
                    <svg id="wf-chev-ms-<?= $ms['id'] ?>"
                         class="w-3.5 h-3.5 text-slate-300 transition-transform duration-200"
                         style="<?= $msAllDone ? '' : 'transform:rotate(-180deg)' ?>"
                         fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </div>
            </button>

            <!-- Görev listesi -->
            <div id="ms-<?= $ms['id'] ?>" class="wf-ms-body mt-2 space-y-1 pl-7 <?= $msAllDone ? 'hidden' : '' ?>">
                <?php if (empty($msTasks)): ?>
                <p class="text-xs text-slate-300 italic py-1">Görev yok</p>
                <?php endif; ?>
                <?php foreach ($msTasks as $task):
                    $isDone = $task['status'] === 'tamamlandı';
                ?>
                <div class="flex items-start gap-2 py-1 group cursor-pointer"
                     onclick="wfOpenTask(<?= $task['id'] ?>)">
                    <!-- Durum indikatörü -->
                    <div class="flex-shrink-0 mt-0.5">
                        <?php if ($isDone): ?>
                        <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                        </svg>
                        <?php else: ?>
                        <div class="w-3.5 h-3.5 rounded-full border-2
                            <?= match($task['status']) {
                                'ilerliyor'  => 'border-blue-400 bg-blue-100',
                                'durduruldu' => 'border-amber-400 bg-amber-50',
                                default      => 'border-slate-300 bg-white'
                            } ?>"></div>
                        <?php endif; ?>
                    </div>

                    <!-- Başlık -->
                    <span class="text-xs leading-relaxed transition-colors
                                 <?= $isDone ? 'text-slate-400 line-through' : 'text-slate-700 group-hover:text-brand-600' ?>">
                        <?= htmlspecialchars($task['title']) ?>
                    </span>

                    <!-- Durum pill -->
                    <div class="ml-auto flex-shrink-0">
                        <?= wfStatusPill($task['status'] ?? 'beklemede') ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php endforeach; ?>

    </div><!-- /phase-body -->
</div>

<?php endforeach; ?>

<!-- Faz ataması olmayan milestonelar -->
<?php if (!empty($msOrphaned)): ?>
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-3.5 border-b border-slate-100">
        <p class="text-sm font-semibold text-slate-600">Faz Atanmamış</p>
    </div>
    <div class="divide-y divide-slate-100">
        <?php foreach ($msOrphaned as $ms):
            $msTasks = $tasksByMs[$ms['id']] ?? [];
        ?>
        <div class="px-5 py-3">
            <button type="button"
                    onclick="wfToggle('ms-<?= $ms['id'] ?>')"
                    class="w-full flex items-center justify-between text-left">
                <span class="text-sm font-medium text-slate-600"><?= htmlspecialchars($ms['name']) ?></span>
                <svg id="wf-chev-ms-<?= $ms['id'] ?>" class="w-3.5 h-3.5 text-slate-300 transition-transform duration-200"
                     fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>
            <div id="ms-<?= $ms['id'] ?>" class="wf-ms-body mt-2 space-y-1 pl-5 hidden">
                <?php foreach ($msTasks as $task): ?>
                <div class="flex items-center gap-2 py-0.5 cursor-pointer group"
                     onclick="wfOpenTask(<?= $task['id'] ?>)">
                    <div class="w-1.5 h-1.5 rounded-full bg-slate-300 flex-shrink-0"></div>
                    <span class="text-xs text-slate-600 group-hover:text-brand-600 transition-colors">
                        <?= htmlspecialchars($task['title']) ?>
                    </span>
                    <?= wfStatusPill($task['status'] ?? 'beklemede') ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Milestonesuz görevler -->
<?php if (!empty($noMsTasks)): ?>
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <button type="button"
            onclick="wfToggle('wf-noms')"
            class="w-full flex items-center justify-between px-5 py-3.5 text-left hover:bg-slate-50 transition-colors">
        <div class="flex items-center gap-2.5">
            <div class="w-6 h-6 rounded-lg bg-slate-100 flex items-center justify-center">
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h8m-8 6h16"/>
                </svg>
            </div>
            <span class="text-sm font-semibold text-slate-700">Milestone Atanmamış</span>
            <span class="text-xs text-slate-400">(<?= count($noMsTasks) ?> görev)</span>
        </div>
        <svg id="wf-chev-wf-noms" class="w-4 h-4 text-slate-400 transition-transform duration-200"
             fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>
    <div id="wf-noms" class="wf-phase-body hidden divide-y divide-slate-100 px-5">
        <?php foreach ($noMsTasks as $task): ?>
        <div class="flex items-center gap-2 py-2 cursor-pointer group" onclick="wfOpenTask(<?= $task['id'] ?>)">
            <div class="w-1.5 h-1.5 rounded-full bg-slate-300 flex-shrink-0"></div>
            <span class="text-xs text-slate-600 group-hover:text-brand-600 transition-colors flex-1">
                <?= htmlspecialchars($task['title']) ?>
            </span>
            <?= wfStatusPill($task['status'] ?? 'beklemede') ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

</div><!-- /workflowTree -->


<!-- ── WORKFLOW JS ───────────────────────────────────────────────────────── -->
<script>
function wfToggle(id) {
    const el   = document.getElementById(id);
    const chev = document.getElementById('wf-chev-' + id);
    if (!el) return;
    const isNowHidden = el.classList.toggle('hidden');
    if (chev) chev.style.transform = isNowHidden ? 'rotate(0deg)' : 'rotate(-180deg)';
}

function wfOpenTask(taskId) {
    // tab_tasks.php'deki openTaskModal'ı kullan (aynı sayfada)
    if (typeof openTaskModal === 'function') {
        openTaskModal(taskId);
    } else {
        window.location.href = `?id=<?= $projectId ?>&tab=tasks#task-${taskId}`;
    }
}
</script>
