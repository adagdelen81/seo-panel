<?php if ($activeTab === 'overview'): ?>
<?php
// ── Temel istatistikler ──────────────────────────────────────────
$totalTasks  = count($tasks);
$doneTasks   = count(array_filter($tasks, fn($t) => $t['status'] === 'tamamlandı'));
$activeTasks = count(array_filter($tasks, fn($t) => !in_array($t['status'], ['tamamlandı','iptal'])));
$taskDonePct = $totalTasks > 0 ? round($doneTasks / $totalTasks * 100) : 0;

$curMonth   = $isPeriodik && !empty($projectDuration) ? $projectDuration['currentMonth'] : null;
$monthTasks = $curMonth ? array_filter($tasks, fn($t) => (int)$t['work_month'] === $curMonth) : [];
$monthTotal = count($monthTasks);
$monthDone  = count(array_filter($monthTasks, fn($t) => $t['status'] === 'tamamlandı'));

// Ortalamalar
$contractStart  = !empty($project['contract_start_date']) ? new DateTime($project['contract_start_date']) : null;
$now            = new DateTime();
$elapsedDays    = $contractStart ? max(1, (int)$contractStart->diff($now)->days) : 1;
$elapsedWeeks   = max(1, round($elapsedDays / 7, 1));
$elapsedMonths  = $contractStart ? max(1, (int)$contractStart->diff($now)->m + (int)$contractStart->diff($now)->y * 12) : 1;
$avgDaily       = round($doneTasks / $elapsedDays, 1);
$avgWeekly      = round($doneTasks / $elapsedWeeks, 1);
$avgMonthly     = round($doneTasks / $elapsedMonths, 1);

// Timeline
$hasTimeline = !empty($projectDuration);
$tlPct   = $hasTimeline ? $projectDuration['progressPct'] : 0;
$tlColor = $tlPct >= 90 ? '#ef4444' : ($tlPct >= 70 ? '#f59e0b' : '#3b82f6');

// Kategori verileri — DB'den
$allCatsStmt = $pdo->query("SELECT id, name, color FROM task_categories ORDER BY name");
$allCats     = $allCatsStmt->fetchAll(PDO::FETCH_ASSOC);
$catIdMap    = [];
foreach ($allCats as $cat) { $catIdMap[$cat['name']] = (int)$cat['id']; }

// Alt kategori verileri
$subcatStmt = $pdo->query("SELECT id, name, category_id FROM task_subcategories ORDER BY sort_order ASC, name ASC");
$allSubcats = $subcatStmt->fetchAll(PDO::FETCH_ASSOC);
$subcatByCat = []; // category_id => [id, name, done]
foreach ($allSubcats as $sc) {
    $subcatByCat[(int)$sc['category_id']][] = ['id' => (int)$sc['id'], 'name' => $sc['name'], 'done' => 0];
}

// Tamamlanan sayıları
$catDoneMap = []; // name => done count
foreach ($tasks as $t) {
    if ($t['status'] !== 'tamamlandı') continue;
    if (!empty($t['category_name'])) {
        $catDoneMap[$t['category_name']] = ($catDoneMap[$t['category_name']] ?? 0) + 1;
    }
    if (!empty($t['subcategory_id'])) {
        $scId = (int)$t['subcategory_id'];
        foreach ($subcatByCat as $cid => &$subs) {
            foreach ($subs as &$sub) {
                if ($sub['id'] === $scId) { $sub['done']++; break 2; }
            }
        }
    }
}
unset($subs, $sub);

// Kategori istatistikleri
$catStats = [];
foreach ($allCats as $cat) {
    $catStats[$cat['name']] = ['color' => $cat['color'], 'done' => $catDoneMap[$cat['name']] ?? 0];
}

// Öncelik sırası
$priorityCats  = ['Teknik SEO', 'Site İçi SEO', 'Rakip Analizi', 'On Page SEO', 'Site içi Link İnşası', 'Site Dışı SEO'];
$primaryCats   = [];
$secondaryCats = [];
foreach ($priorityCats as $name) {
    if (isset($catStats[$name])) { $primaryCats[$name] = $catStats[$name]; }
}
foreach ($catStats as $name => $data) {
    if (!in_array($name, $priorityCats)) { $secondaryCats[$name] = $data; }
}

// Milestone ilerleme
$msProgress = [];
foreach ($milestones as $ms) {
    $msTasks = $tasksByMilestone[$ms['id']] ?? [];
    if (empty($msTasks)) continue;
    $msTotal = count($msTasks);
    $msDone  = count(array_filter($msTasks, fn($t) => $t['status'] === 'tamamlandı'));
    $msProgress[] = ['title' => $ms['title'], 'total' => $msTotal, 'done' => $msDone,
        'pct' => round($msDone / $msTotal * 100), 'is_done' => !empty($ms['is_done'])];
}
usort($msProgress, fn($a, $b) => $a['is_done'] <=> $b['is_done'] ?: $b['pct'] <=> $a['pct']);
$msProgress = array_slice($msProgress, 0, 15);

// Önemli veriler
$ovMetrics = array_filter($projectMetrics, fn($m) => !empty($m['show_on_overview']));
$metricPaletteOv = [
    ['line'=>'bg-violet-400','text'=>'text-violet-600'],
    ['line'=>'bg-sky-400',   'text'=>'text-sky-600'],
    ['line'=>'bg-teal-400',  'text'=>'text-teal-600'],
    ['line'=>'bg-amber-400', 'text'=>'text-amber-600'],
    ['line'=>'bg-pink-400',  'text'=>'text-pink-600'],
    ['line'=>'bg-indigo-400','text'=>'text-indigo-600'],
];
$featuredIssuesOv = array_filter($issues ?? [], fn($i) => !empty($i['show_on_project']) && !empty($i['metric_value']));
?>

<style>
@keyframes fadeSlideUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
.ov-card{animation:fadeSlideUp .4s ease both}
</style>

<div class="space-y-5">

<!-- ── ÜST 2 KART ──────────────────────────────────────────────── -->
<div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

<?php if ($hasTimeline && $isPeriodik): ?>
    <div class="ov-card bg-white rounded-2xl border border-slate-200 p-5 relative overflow-hidden">
        <div class="absolute left-0 top-0 bottom-0 w-1 rounded-l-2xl" style="background:<?= $tlColor ?>"></div>
        <p class="text-xs text-slate-400 font-semibold uppercase tracking-wider mb-2 pl-2">Proje İlerlemesi</p>
        <p class="text-4xl font-black pl-2" style="color:<?= $tlColor ?>">%<?= $tlPct ?></p>
        <div class="flex items-center gap-4 pl-2 mt-2">
            <span class="text-xs text-slate-400"><?= $projectDuration['currentMonth'] ?>. ay / <?= $projectDuration['totalMonths'] ?> ay</span>
            <span class="text-xs text-slate-300">·</span>
            <span class="text-xs text-slate-400"><?= $projectDuration['daysToEnd'] ?> gün kaldı</span>
        </div>
    </div>
<?php elseif ($hasTimeline): ?>
    <div class="ov-card bg-white rounded-2xl border border-slate-200 p-5 relative overflow-hidden">
        <div class="absolute left-0 top-0 bottom-0 w-1 rounded-l-2xl" style="background:<?= $tlColor ?>"></div>
        <p class="text-xs text-slate-400 font-semibold uppercase tracking-wider mb-2 pl-2">Süre İlerlemesi</p>
        <p class="text-4xl font-black pl-2" style="color:<?= $tlColor ?>">%<?= $tlPct ?></p>
        <p class="text-xs text-slate-400 pl-2 mt-2"><?= $projectDuration['daysToEnd'] ?> gün kaldı</p>
    </div>
<?php else: ?>
    <div class="ov-card bg-white rounded-2xl border border-slate-200 p-5 relative overflow-hidden">
        <div class="absolute left-0 top-0 bottom-0 w-1 bg-amber-400 rounded-l-2xl"></div>
        <p class="text-xs text-slate-400 font-semibold uppercase tracking-wider mb-2 pl-2">Tamamlanan Milestone</p>
        <?php $doneMsCount = count(array_filter($milestones, fn($m) => !empty($m['is_done']))); ?>
        <p class="text-4xl font-black text-amber-600 pl-2"><?= $doneMsCount ?></p>
        <p class="text-xs text-slate-400 pl-2 mt-2"><?= count($milestones) ?> milestonedan</p>
    </div>
<?php endif; ?>

    <div class="ov-card bg-white rounded-2xl border border-slate-200 p-5 relative overflow-hidden">
        <div class="absolute left-0 top-0 bottom-0 w-1 bg-emerald-400 rounded-l-2xl"></div>
        <p class="text-xs text-slate-400 font-semibold uppercase tracking-wider mb-2 pl-2">Tamamlanan Görev</p>
        <p class="text-4xl font-black text-emerald-600 pl-2"><?= $doneTasks ?></p>
        <div class="flex items-center gap-4 pl-2 mt-2 flex-wrap">
            <span class="text-xs text-slate-400">Günlük <span class="font-semibold text-slate-600"><?= $avgDaily ?></span></span>
            <span class="text-xs text-slate-300">·</span>
            <span class="text-xs text-slate-400">Haftalık <span class="font-semibold text-slate-600"><?= $avgWeekly ?></span></span>
            <span class="text-xs text-slate-300">·</span>
            <span class="text-xs text-slate-400">Aylık <span class="font-semibold text-slate-600"><?= $avgMonthly ?></span></span>
        </div>
    </div>

</div>

<!-- ── KATEGORİ KARTLARI ─────────────────────────────────────────── -->
<div>
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-3" id="primaryCatsGrid">
        <?php foreach ($primaryCats as $catName => $catData):
            $cId   = $catIdMap[$catName] ?? null;
            $cSubs = $cId && isset($subcatByCat[$cId]) ? $subcatByCat[$cId] : [];
            $cSubsDone = array_values(array_filter($cSubs, fn($s) => $s['done'] > 0));
            $cHasSubs  = !empty($cSubsDone);
            $cUid = 'pc' . ($cId ?? abs(crc32($catName)));
        ?>
        <div class="ov-card bg-white rounded-2xl border border-slate-200 relative overflow-hidden hover:shadow-md transition-all<?= $cHasSubs ? ' cursor-pointer select-none' : '' ?>"
            <?= $cHasSubs ? 'onclick="ovToggle(\''.$cUid.'\')"' : '' ?>>
            <div class="absolute left-0 top-0 bottom-0 w-1 rounded-l-2xl" style="background:<?= htmlspecialchars($catData['color']) ?>"></div>
            <div class="p-4">
                <div class="flex items-start justify-between pl-2 mb-2">
                    <p class="text-[11px] text-slate-400 font-semibold uppercase tracking-wide leading-tight flex-1"><?= htmlspecialchars($catName) ?></p>

                </div>
                <p class="text-3xl font-black pl-2 tabular-nums" style="color:<?= htmlspecialchars($catData['color']) ?>"><?= $catData['done'] ?></p>
                <p class="text-[10px] text-slate-400 pl-2 mt-1">tamamlanan görev</p>
                <?php if ($cHasSubs): ?>
                <div class="pl-2 mt-2 flex items-center gap-1" id="ovi_hint_<?= $cUid ?>">
                    <span class="text-[10px] text-slate-300"><?= count($cSubsDone) ?> alt kategori</span>
                    <svg id="ovi_<?= $cUid ?>" class="w-3 h-3 text-slate-300 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($cHasSubs): ?>
            <div id="ovd_<?= $cUid ?>" class="hidden border-t border-slate-100 bg-slate-50 px-3 py-2 space-y-1.5">
                <?php foreach ($cSubsDone as $cSub): ?>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] text-slate-500 truncate">└ <?= htmlspecialchars($cSub['name']) ?></span>
                    <span class="text-[11px] font-bold flex-shrink-0" style="color:<?= htmlspecialchars($catData['color']) ?>"><?= $cSub['done'] ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($secondaryCats)): ?>
    <div id="ovSecondary" class="hidden">
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-3">
            <?php foreach ($secondaryCats as $catName => $catData):
                $cId   = $catIdMap[$catName] ?? null;
                $cSubs = $cId && isset($subcatByCat[$cId]) ? $subcatByCat[$cId] : [];
                $cSubsDone = array_values(array_filter($cSubs, fn($s) => $s['done'] > 0));
                $cHasSubs  = !empty($cSubsDone);
                $cUid = 'sc' . ($cId ?? abs(crc32($catName)));
            ?>
            <div class="ov-card bg-white rounded-2xl border border-slate-200 relative overflow-hidden hover:shadow-md transition-all<?= $cHasSubs ? ' cursor-pointer select-none' : '' ?>"
                <?= $cHasSubs ? 'onclick="ovToggle(\''.$cUid.'\')"' : '' ?>>
                <div class="absolute left-0 top-0 bottom-0 w-1 rounded-l-2xl" style="background:<?= htmlspecialchars($catData['color']) ?>"></div>
                <div class="p-4">
                    <div class="flex items-start justify-between pl-2 mb-2">
                        <p class="text-[11px] text-slate-400 font-semibold uppercase tracking-wide leading-tight flex-1"><?= htmlspecialchars($catName) ?></p>

                    </div>
                    <p class="text-3xl font-black pl-2 tabular-nums" style="color:<?= htmlspecialchars($catData['color']) ?>"><?= $catData['done'] ?></p>
                    <p class="text-[10px] text-slate-400 pl-2 mt-1">tamamlanan görev</p>
                    <?php if ($cHasSubs): ?>
                    <div class="pl-2 mt-2 flex items-center gap-1">
                        <span class="text-[10px] text-slate-300"><?= count($cSubsDone) ?> alt kategori</span>
                        <svg id="ovi_<?= $cUid ?>" class="w-3 h-3 text-slate-300 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if ($cHasSubs): ?>
                <div id="ovd_<?= $cUid ?>" class="hidden border-t border-slate-100 bg-slate-50 px-3 py-2 space-y-1.5">
                    <?php foreach ($cSubsDone as $cSub): ?>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] text-slate-500 truncate">└ <?= htmlspecialchars($cSub['name']) ?></span>
                        <span class="text-[11px] font-bold flex-shrink-0" style="color:<?= htmlspecialchars($catData['color']) ?>"><?= $cSub['done'] ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <button onclick="ovToggleSecondary(this)" class="flex items-center gap-1.5 text-xs text-slate-400 hover:text-brand-600 font-medium transition-colors">
        <svg class="w-3.5 h-3.5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
        <span>Diğer <?= count($secondaryCats) ?> kategoriyi göster</span>
    </button>
    <?php endif; ?>
</div>

<!-- ── BAR GRAFİKLER ─────────────────────────────────────────────── -->
<?php
$subcatDone = [];
foreach ($tasks as $t) {
    if ($t['status'] === 'tamamlandı' && !empty($t['subcategory_name'])) {
        $sc = $t['subcategory_name'];
        $subcatDone[$sc] = ($subcatDone[$sc] ?? 0) + 1;
    }
}
arsort($subcatDone);
$subcatDone = array_slice($subcatDone, 0, 10, true);
$catDone = [];
foreach ($tasks as $t) {
    if ($t['status'] === 'tamamlandı' && !empty($t['category_name'])) {
        $catDone[$t['category_name']] = ($catDone[$t['category_name']] ?? 0) + 1;
    }
}
arsort($catDone);
$catDone = array_slice($catDone, 0, 10, true);
?>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <?php if (!empty($catDone)): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-4">
        <p class="text-sm font-semibold text-slate-700 mb-1">Kategoriye Göre Tamamlanan</p>
        <p class="text-xs text-slate-400 mb-3">En çok tamamlanan ilk 10 kategori</p>
        <canvas id="chartCategory" height="180"></canvas>
    </div>
    <?php endif; ?>
    <?php if (!empty($subcatDone)): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-4">
        <p class="text-sm font-semibold text-slate-700 mb-1">Alt Kategoriye Göre Tamamlanan</p>
        <p class="text-xs text-slate-400 mb-3">En çok tamamlanan ilk 10 alt kategori</p>
        <canvas id="chartSubcat" height="180"></canvas>
    </div>
    <?php endif; ?>
</div>

<!-- ── MİLESTONE İLERLEME ───────────────────────────────────────── -->
<?php if (!empty($msProgress)): ?>
<div class="bg-white rounded-2xl border border-slate-200 p-5">
    <p class="text-sm font-semibold text-slate-700 mb-4">Milestone İlerlemesi</p>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-3 max-h-72 overflow-y-auto pr-1">
        <?php foreach ($msProgress as $i => $mp): ?>
        <div>
            <div class="flex items-center justify-between mb-1">
                <span class="text-xs text-slate-600 truncate max-w-[70%]"><?= htmlspecialchars(mb_substr($mp['title'], 0, 40)) ?></span>
                <span class="text-xs font-semibold <?= $mp['is_done'] ? 'text-emerald-600' : 'text-slate-500' ?> flex-shrink-0 ml-2"><?= $mp['done'] ?>/<?= $mp['total'] ?><?= $mp['is_done'] ? ' ✓' : '' ?></span>
            </div>
            <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                <div class="h-full rounded-full" style="width:<?= $mp['pct'] ?>%;background:<?= $mp['is_done'] ? '#10b981' : '#3b82f6' ?>"></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- ── ÖNEMLİ VERİLER ───────────────────────────────────────────── -->
<?php if (!empty($ovMetrics)): ?>
<div>
    <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest mb-3">Önemli Veriler</p>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
        <?php foreach ($ovMetrics as $idx => $m):
            $pal = $metricPaletteOv[$idx % count($metricPaletteOv)];
            $ovMV = $curMonth ? ($m['monthly_totals'][$curMonth] ?? 0) : null;
        ?>
        <div class="ov-card bg-white rounded-2xl border border-slate-200 p-5 relative overflow-hidden">
            <div class="absolute left-0 top-0 bottom-0 w-1 <?= $pal['line'] ?> rounded-l-2xl"></div>
            <p class="text-4xl font-black text-slate-800 pl-2"><?= number_format($m['value']) ?></p>
            <p class="text-xs text-slate-400 pl-2 mt-1.5"><?= htmlspecialchars($m['label']) ?></p>
            <?php if ($ovMV !== null): ?>
            <p class="text-xs <?= $pal['text'] ?> pl-2 mt-2 font-semibold"><?= number_format($ovMV) ?> <span class="text-slate-400 font-normal">(<?= $curMonth ?>. ay)</span></p>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- ── ÖNEMLİ SORUNLAR ──────────────────────────────────────────── -->
<?php if (!empty($featuredIssuesOv)): ?>
<div>
    <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest mb-3">Önemli Sorunlar</p>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
        <?php foreach ($featuredIssuesOv as $fi):
            $fiTotal    = (int)$fi['metric_value'];
            $fiResolved = (int)($fi['resolved_value'] ?? 0);
            $fiPct      = $fiTotal > 0 ? min(100, round($fiResolved/$fiTotal*100)) : 0;
            $allResolved = $fiTotal > 0 && $fiResolved >= $fiTotal;
        ?>
        <div class="ov-card bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 pt-4 pb-3">
                <p class="text-xs text-slate-600 font-medium"><?= htmlspecialchars($fi['metric_label'] ?: $fi['title']) ?></p>
            </div>
            <div class="px-5 py-3 border-t <?= $allResolved ? 'bg-blue-50' : 'bg-red-50/60' ?>">
                <p class="text-3xl font-black <?= $allResolved ? 'text-blue-600' : 'text-red-600' ?>"><?= number_format($fiTotal) ?></p>
                <p class="text-xs <?= $allResolved ? 'text-blue-400' : 'text-red-400' ?> mt-1"><?= $fiResolved > 0 ? number_format($fiResolved).' çözüldü' : 'Henüz çözülen yok' ?></p>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

</div><!-- /space-y-5 -->

<!-- ── JS ───────────────────────────────────────────────────────── -->
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0/dist/chartjs-plugin-datalabels.min.js"></script>
<script>
Chart.register(ChartDataLabels);

function ovToggle(uid) {
    var d = document.getElementById('ovd_' + uid);
    var i = document.getElementById('ovi_' + uid);
    if (!d) return;
    var hidden = d.classList.toggle('hidden');
    if (i) i.style.transform = hidden ? '' : 'rotate(180deg)';
}

function ovToggleSecondary(btn) {
    var wrap = document.getElementById('ovSecondary');
    if (!wrap) return;
    var hidden = wrap.classList.toggle('hidden');
    btn.querySelector('svg').style.transform = hidden ? '' : 'rotate(180deg)';
    btn.querySelector('span').textContent = hidden
        ? 'Diğer <?= count($secondaryCats) ?> kategoriyi göster'
        : 'Gizle';
}

(function() {
    var opts = {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: { display: false },
            tooltip: { callbacks: { label: function(c) { return ' ' + c.parsed.y + ' görev'; } } },
            datalabels: { anchor:'end', align:'end', color:'#475569', font:{size:10,weight:'600'},
                formatter: function(v) { return v > 0 ? v : ''; }, clamp:true, clip:false }
        },
        scales: {
            x: { grid:{display:false}, ticks:{color:'#94a3b8',font:{size:10}} },
            y: { type:'logarithmic', grid:{color:'#f1f5f9'}, beginAtZero:false,
                ticks:{color:'#94a3b8',font:{size:10},
                    callback:function(v){var ok=[1,2,5,10,20,50,100,200,500,1000,2000,5000];return ok.includes(v)||Number.isInteger(Math.log10(v))?v:null;}
                }
            }
        },
        animation: { duration:900, easing:'easeOutQuart' },
        layout: { padding: { top:20 } }
    };

    var hopts = Object.assign({}, opts, {
        indexAxis: 'y',
        plugins: Object.assign({}, opts.plugins, {
            tooltip: { callbacks: { label: function(c) { return ' ' + c.parsed.x + ' görev'; } } },
            datalabels: Object.assign({}, opts.plugins.datalabels, {
                formatter: function(v) { return v > 0 ? v : ''; }
            })
        }),
        scales: {
            x: Object.assign({}, opts.scales.y, { ticks: Object.assign({}, opts.scales.y.ticks) }),
            y: { grid:{display:false}, ticks:{color:'#475569',font:{size:10}} }
        },
        layout: { padding: { right:36 } }
    });

    <?php if (!empty($catDone)): ?>
    var catL = <?= json_encode(array_keys($catDone)) ?>;
    var catD = <?= json_encode(array_values($catDone)) ?>;
    var catC = catD.map(function(v,i){
        var p=['#3b82f6','#8b5cf6','#10b981','#f59e0b','#ef4444','#06b6d4','#ec4899','#84cc16','#f97316','#6366f1'];
        return p[i%p.length];
    });
    new Chart(document.getElementById('chartCategory'),{type:'bar',data:{labels:catL,datasets:[{data:catD,backgroundColor:catC,borderRadius:6,borderSkipped:false}]},options:opts});
    <?php endif; ?>

    <?php if (!empty($subcatDone)): ?>
    var scL = <?= json_encode(array_keys($subcatDone)) ?>;
    var scD = <?= json_encode(array_values($subcatDone)) ?>;
    new Chart(document.getElementById('chartSubcat'),{type:'bar',data:{labels:scL,datasets:[{data:scD,backgroundColor:'#8b5cf6',borderRadius:6,borderSkipped:false}]},options:hopts});
    <?php endif; ?>
})();
</script>

<?php endif; // overview ?>
