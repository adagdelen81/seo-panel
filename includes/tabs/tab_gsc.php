<?php
// includes/tabs/tab_gsc.php
// project.php tarafından require ile yüklenir — sadece gsc_enabled ise
?>

<?php
// GSC veri aralığı seçimi
$gscRange = (int)($_GET['gsc_range'] ?? 30);
$gscRange = in_array($gscRange, [7, 30, 90]) ? $gscRange : 30;
$gscEnd   = date('Y-m-d', strtotime('-3 days'));
$gscStart = date('Y-m-d', strtotime("-{$gscRange} days"));

// Günlük genel istatistikler
$dailyStmt = $pdo->prepare("SELECT * FROM gsc_daily_stats
    WHERE project_id = ? AND stat_date BETWEEN ? AND ?
    ORDER BY stat_date ASC");
$dailyStmt->execute([$projectId, $gscStart, $gscEnd]);
$dailyStats = $dailyStmt->fetchAll();

// Toplam & ortalama hesapla
$totalClicks      = array_sum(array_column($dailyStats, 'clicks'));
$totalImpressions = array_sum(array_column($dailyStats, 'impressions'));
$avgCtr           = count($dailyStats) > 0 ? array_sum(array_column($dailyStats, 'ctr')) / count($dailyStats) : 0;
$avgPosition      = count($dailyStats) > 0 ? array_sum(array_column($dailyStats, 'position')) / count($dailyStats) : 0;

// Bir önceki dönemle karşılaştır
$prevStart = date('Y-m-d', strtotime("-" . ($gscRange * 2) . " days"));
$prevEnd   = date('Y-m-d', strtotime("-" . ($gscRange + 3) . " days"));
$prevStmt  = $pdo->prepare("SELECT SUM(clicks) as clicks, SUM(impressions) as impressions FROM gsc_daily_stats WHERE project_id = ? AND stat_date BETWEEN ? AND ?");
$prevStmt->execute([$projectId, $prevStart, $prevEnd]);
$prevData  = $prevStmt->fetch();
$prevClicks = (int)($prevData['clicks'] ?? 0);
$prevImpressions = (int)($prevData['impressions'] ?? 0);

function gscGrowth($current, $prev) {
    if ($prev <= 0) return null;
    return round(($current - $prev) / $prev * 100, 1);
}
$clickGrowth = gscGrowth($totalClicks, $prevClicks);
$impGrowth   = gscGrowth($totalImpressions, $prevImpressions);

// En iyi sorgular
$queryStmt = $pdo->prepare("SELECT query,
    SUM(clicks) as total_clicks, SUM(impressions) as total_impressions,
    AVG(ctr) as avg_ctr, AVG(position) as avg_position
    FROM gsc_query_stats
    WHERE project_id = ? AND stat_date BETWEEN ? AND ?
    GROUP BY query ORDER BY total_clicks DESC LIMIT 20");
$queryStmt->execute([$projectId, $gscStart, $gscEnd]);
$topQueries = $queryStmt->fetchAll();

// En iyi sayfalar
$pageStmt = $pdo->prepare("SELECT page_url,
    SUM(clicks) as total_clicks, SUM(impressions) as total_impressions,
    AVG(ctr) as avg_ctr, AVG(position) as avg_position
    FROM gsc_page_stats
    WHERE project_id = ? AND stat_date BETWEEN ? AND ?
    GROUP BY page_url ORDER BY total_clicks DESC LIMIT 20");
$pageStmt->execute([$projectId, $gscStart, $gscEnd]);
$topPages = $pageStmt->fetchAll();

$hasData = !empty($dailyStats);
?>

<!-- Aralık seçici + Manuel Sync -->
<div class="flex items-center justify-between mb-6">
    <div>
        <h3 class="text-base font-semibold text-slate-900">Organik Büyüme</h3>
        <p class="text-sm text-slate-400 mt-0.5"><?= date('d.m.Y', strtotime($gscStart)) ?> – <?= date('d.m.Y', strtotime($gscEnd)) ?></p>
    </div>
    <div class="flex items-center gap-2">
        <?php foreach ([7 => '7 Gün', 30 => '30 Gün', 90 => '90 Gün'] as $r => $label): ?>
        <a href="?id=<?= $projectId ?>&tab=gsc&gsc_range=<?= $r ?>"
           class="px-3 py-1.5 text-xs font-medium rounded-lg border transition-colors
           <?= $gscRange === $r ? 'bg-brand-600 text-white border-brand-600' : 'text-slate-600 border-slate-200 hover:border-brand-300' ?>">
            <?= $label ?>
        </a>
        <?php endforeach; ?>
        <?php if ($isSeoTeam): ?>
        <button id="gscSyncBtn" onclick="triggerGscSync(<?= $projectId ?>)"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-slate-200 text-slate-600 hover:border-brand-300 hover:text-brand-600 transition-colors">
            <svg id="gscSyncIcon" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
            </svg>
            Verileri Güncelle
        </button>
        <script>
        async function triggerGscSync(projectId) {
            const btn  = document.getElementById('gscSyncBtn');
            const icon = document.getElementById('gscSyncIcon');
            btn.disabled = true;
            btn.classList.add('opacity-60');
            icon.style.animation = 'spin 1s linear infinite';
            try {
                const res = await apiRequest('api/gsc_sync.php', 'POST', { project_id: projectId });
                showToast(res.message || 'Güncellendi');
                if (res.fetched > 0) setTimeout(() => location.reload(), 1200);
            } catch(err) {
                showToast(err.message || 'Hata oluştu', 'error');
            } finally {
                btn.disabled = false;
                btn.classList.remove('opacity-60');
                icon.style.animation = '';
            }
        }
        </script>
        <style>@keyframes spin { to { transform: rotate(360deg); } }</style>
        <?php endif; ?>
    </div>
</div>

<?php if (!$hasData): ?>
<!-- Veri yok -->
<div class="text-center py-20 bg-white rounded-xl border border-slate-200">
    <svg class="w-14 h-14 text-slate-200 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
    <p class="text-slate-500 font-medium">Henüz GSC verisi yok</p>
    <p class="text-slate-400 text-sm mt-1">Cron job çalıştırıldıktan sonra veriler burada görünecek.</p>
    <?php if ($isAdmin): ?>
    <a href="cron/fetch_gsc.php" target="_blank" class="inline-flex items-center gap-2 mt-4 px-4 py-2 bg-brand-600 text-white text-sm rounded-lg hover:bg-brand-700 transition-colors">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
        Şimdi Çek (Test)
    </a>
    <?php endif; ?>
</div>
<?php else: ?>

<!-- 4 Özet Kart -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <?php
    function gscCard($label, $value, $growth, $color, $icon) {
        $growthHtml = '';
        if ($growth !== null) {
            $isPos = $growth >= 0;
            $arrow = $isPos ? '&#8593;' : '&#8595;';
            $cls   = $isPos ? 'text-emerald-600' : 'text-red-500';
            $growthHtml = '<span class="text-xs font-medium ' . $cls . '">' . $arrow . ' ' . abs($growth) . '%</span>';
        }
        echo '<div class="bg-white rounded-xl border border-slate-200 p-5">'
           . '<div class="flex items-center justify-between mb-3">'
           . '<span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">' . htmlspecialchars($label) . '</span>'
           . '<span class="w-8 h-8 rounded-lg ' . $color . ' flex items-center justify-center">' . $icon . '</span>'
           . '</div>'
           . '<p class="text-2xl font-bold text-slate-900">' . $value . '</p>'
           . '<div class="mt-1">' . $growthHtml . '</div>'
           . '</div>';
    }

    $iconClick = '<svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5M7.188 2.239l.777 2.897M5.136 7.965l-2.898-.777M13.95 4.05l-2.122 2.122m-5.657 5.656l-2.12 2.122"/></svg>';
    $iconImp  = '<svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>';
    $iconCtr  = '<svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>';
    $iconPos  = '<svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5m0 0l5 5m-5-5v12"/></svg>';

    gscCard('Tıklama', number_format($totalClicks), $clickGrowth, 'bg-blue-50', $iconClick);
    gscCard('Gösterim', number_format($totalImpressions), $impGrowth, 'bg-purple-50', $iconImp);
    gscCard('Ort. CTR', round($avgCtr * 100, 2) . '%', null, 'bg-emerald-50', $iconCtr);
    gscCard('Ort. Pozisyon', round($avgPosition, 1), null, 'bg-amber-50', $iconPos);
    ?>
</div>

<!-- Grafik -->
<div class="bg-white rounded-xl border border-slate-200 p-5 mb-6">
    <h4 class="text-sm font-semibold text-slate-700 mb-4">Tıklama & Gösterim Trendi</h4>
    <div style="height:260px; position:relative;">
        <canvas id="gscChart"></canvas>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <!-- En İyi Sorgular -->
    <div class="bg-white rounded-xl border border-slate-200">
        <div class="px-5 py-4 border-b border-slate-100">
            <h4 class="text-sm font-semibold text-slate-700">En İyi Sorgular</h4>
        </div>
        <div class="divide-y divide-slate-50">
            <?php if (empty($topQueries)): ?>
            <p class="px-5 py-4 text-sm text-slate-400">Sorgu verisi yok</p>
            <?php else: ?>
            <?php foreach ($topQueries as $i => $q): ?>
            <div class="px-5 py-3 flex items-center gap-3">
                <span class="text-xs font-bold text-slate-300 w-5 text-right flex-shrink-0"><?= $i+1 ?></span>
                <div class="flex-1 min-w-0">
                    <p class="text-sm text-slate-800 truncate"><?= htmlspecialchars($q['query']) ?></p>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Poz: <?= round($q['avg_position'], 1) ?> &middot;
                        CTR: <?= round($q['avg_ctr'] * 100, 1) ?>%
                    </p>
                </div>
                <div class="text-right flex-shrink-0">
                    <p class="text-sm font-semibold text-slate-700"><?= number_format($q['total_clicks']) ?></p>
                    <p class="text-xs text-slate-400"><?= number_format($q['total_impressions']) ?> göst.</p>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- En İyi Sayfalar -->
    <div class="bg-white rounded-xl border border-slate-200">
        <div class="px-5 py-4 border-b border-slate-100">
            <h4 class="text-sm font-semibold text-slate-700">En İyi Sayfalar</h4>
        </div>
        <div class="divide-y divide-slate-50">
            <?php if (empty($topPages)): ?>
            <p class="px-5 py-4 text-sm text-slate-400">Sayfa verisi yok</p>
            <?php else: ?>
            <?php foreach ($topPages as $i => $pg): ?>
            <?php $slug = parse_url($pg['page_url'], PHP_URL_PATH) ?: $pg['page_url']; ?>
            <div class="px-5 py-3 flex items-center gap-3">
                <span class="text-xs font-bold text-slate-300 w-5 text-right flex-shrink-0"><?= $i+1 ?></span>
                <div class="flex-1 min-w-0">
                    <p class="text-sm text-slate-800 truncate" title="<?= htmlspecialchars($pg['page_url']) ?>"><?= htmlspecialchars($slug) ?></p>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Poz: <?= round($pg['avg_position'], 1) ?> &middot;
                        CTR: <?= round($pg['avg_ctr'] * 100, 1) ?>%
                    </p>
                </div>
                <div class="text-right flex-shrink-0">
                    <p class="text-sm font-semibold text-slate-700"><?= number_format($pg['total_clicks']) ?></p>
                    <p class="text-xs text-slate-400"><?= number_format($pg['total_impressions']) ?> göst.</p>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Chart.js ile grafik -->
<script>
(function() {
    const labels  = <?= json_encode(array_column($dailyStats, 'stat_date')) ?>;
    const clicks  = <?= json_encode(array_map('intval', array_column($dailyStats, 'clicks'))) ?>;
    const imps    = <?= json_encode(array_map('intval', array_column($dailyStats, 'impressions'))) ?>;

    const ctx = document.getElementById('gscChart');
    if (!ctx) return;

    new Chart(ctx, {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label: 'Tıklama',
                    data: clicks,
                    borderColor: '#3b82f6',
                    backgroundColor: 'rgba(59,130,246,0.08)',
                    borderWidth: 2,
                    pointRadius: labels.length > 30 ? 0 : 3,
                    tension: 0.3,
                    fill: true,
                    yAxisID: 'y',
                },
                {
                    label: 'Gösterim',
                    data: imps,
                    borderColor: '#8b5cf6',
                    backgroundColor: 'rgba(139,92,246,0.06)',
                    borderWidth: 2,
                    pointRadius: labels.length > 30 ? 0 : 3,
                    tension: 0.3,
                    fill: true,
                    yAxisID: 'y1',
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'top', labels: { font: { size: 12 }, boxWidth: 12 } },
                tooltip: {
                    callbacks: {
                        label: ctx => ctx.dataset.label + ': ' + ctx.parsed.y.toLocaleString('tr-TR')
                    }
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: {
                        font: { size: 11 },
                        maxTicksLimit: 10,
                        callback: function(val, i) {
                            const d = new Date(this.getLabelForValue(val));
                            return d.toLocaleDateString('tr-TR', { day: '2-digit', month: 'short' });
                        }
                    }
                },
                y: {
                    position: 'left',
                    grid: { color: 'rgba(0,0,0,0.04)' },
                    ticks: { font: { size: 11 }, callback: v => v.toLocaleString('tr-TR') }
                },
                y1: {
                    position: 'right',
                    grid: { drawOnChartArea: false },
                    ticks: { font: { size: 11 }, callback: v => v.toLocaleString('tr-TR') }
                }
            }
        }
    });
})();
</script>

<?php endif; // hasData ?>
