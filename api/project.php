<?php
/**
 * project.php — Dijital Pazarlama Proje Yönetim Paneli
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();

$projectId = (int)($_GET['id'] ?? 0);
if (!$projectId) {
    header('Location: dashboard.php');
    exit;
}

$user      = currentUser();
$isSeoTeam = in_array($user['role'], ['admin', 'staff']);
$isAdmin   = $user['role'] === 'admin';

require_once __DIR__ . '/includes/header.php';

// Projeyi tam detaylarıyla yükle
if ($isSeoTeam) {
    $stmt = $pdo->prepare("SELECT p.*, c.name as company_name FROM projects p LEFT JOIN companies c ON p.company_id = c.id WHERE p.id = ?");
    $stmt->execute([$projectId]);
} else {
    $stmt = $pdo->prepare("SELECT p.*, c.name as company_name FROM projects p LEFT JOIN companies c ON p.company_id = c.id WHERE p.id = ? AND (p.company_id = ? OR p.id IN (SELECT project_id FROM project_members WHERE user_id = ?))");
    $stmt->execute([$projectId, $user['company_id'], $user['id']]);
}
$project = $stmt->fetch();
if (!$project) { header('Location: dashboard.php'); exit; }

// Şablonlar (aynı tip + genel) — erken yükle, HTML'den önce
$tplStmt = $pdo->prepare("SELECT pt.*, ptype.name as type_name,
    (SELECT COUNT(*) FROM project_template_tasks WHERE template_id=pt.id) as task_count,
    (SELECT COUNT(*) FROM project_template_milestones WHERE template_id=pt.id) as milestone_count
    FROM project_templates pt LEFT JOIN project_types ptype ON pt.type_id=ptype.id
    WHERE pt.type_id = ? OR pt.type_id IS NULL
    ORDER BY ptype.sort_order ASC, pt.sort_order ASC");
$tplStmt->execute([$project['type_id'] ?? 0]);
$availableTemplates = $tplStmt->fetchAll();

$pageTitle = htmlspecialchars($project['name']);

$stmt = $pdo->prepare("SELECT t.*, tc.name as category_name, tc.color as category_color, COALESCE(u.display_name, u.name) as assignee_name, tp.url as target_page_url, tp.keyword as target_page_keyword
    FROM tasks t
    LEFT JOIN task_categories tc ON t.category_id = tc.id
    LEFT JOIN users u ON t.assignee_id = u.id
    LEFT JOIN target_pages tp ON t.target_page_id = tp.id
    WHERE t.project_id = ?
    ORDER BY t.sort_order ASC, t.id DESC");
$stmt->execute([$projectId]);
$tasks = $stmt->fetchAll();

// Firma görevleri — firmaya ait kullanıcılara atanmış görevler
$companyUserIds = [];
if (!empty($project['company_id'])) {
    $cuStmt = $pdo->prepare("SELECT id FROM users WHERE company_id = ?");
    $cuStmt->execute([$project['company_id']]);
    $companyUserIds = array_column($cuStmt->fetchAll(), 'id');
}
$ctShowAll    = !empty($_GET['ct_show_all']);
$companyTasks = !empty($companyUserIds)
    ? ($ctShowAll
        ? array_values($tasks) // tüm görevler
        : array_values(array_filter($tasks, fn($t) => in_array($t['assignee_id'], $companyUserIds))))
    : [];
$showCompanyTasks = !empty($companyUserIds) || count($tasks) > 0;

// Sekme görünürlüğü — tüm özellikler aktif
$showTargetPages = true;
$showIssues      = true;
$showGsc         = !empty($project['gsc_enabled']);
$showContract    = true;
$showMetrics     = true;
$showWorkPeriod  = true;

// Proje istatistikleri — erken hesapla (UI'da kullanılıyor)
$isPeriodik = ($project['contract_type'] === 'periodik');
$taskStats = [
    'total'        => count($tasks),
    'tamamlandı'   => 0,
    'ilerliyor'    => 0,
    'beklemede'    => 0,
    'durduruldu'   => 0,
    'iptal edildi' => 0,
];
foreach ($tasks as $t) {
    if (isset($taskStats[$t['status']])) $taskStats[$t['status']]++;
}

// Proje süresi hesabı
$projectDuration = null;
if ($project['contract_start_date'] && $project['contract_duration']) {
    $startDate     = new DateTime($project['contract_start_date']);
    $today         = new DateTime(); $today->setTime(0,0,0);
    $totalMonths   = (int)$project['contract_duration'];
    $endDate       = (clone $startDate)->modify("+{$totalMonths} months");

    // Toplam gün bazlı ilerleme
    $elapsedDays   = (int)min($today, $endDate)->diff($startDate)->days;
    // Yukarıdaki min() PHP'de DateTime için çalışmaz, düzeltme:
    $effectiveDate = $today > $endDate ? $endDate : $today;
    $elapsedDays   = (int)$startDate->diff($effectiveDate)->days;
    $totalDaysReal = (int)$startDate->diff($endDate)->days;
    $progressPct   = $totalDaysReal > 0 ? min(100, round($elapsedDays / $totalDaysReal * 100)) : 0;

    // Hangi aydayız (1-based)
    $monthInterval   = $startDate->diff($effectiveDate);
    $currentMonth    = min($totalMonths, $monthInterval->m + ($monthInterval->y * 12) + 1);

    // Bu ayın başlangıç ve bitiş tarihleri (proje bazlı)
    $currentMonthStart = (clone $startDate)->modify('+' . ($currentMonth - 1) . ' months');
    $currentMonthEnd   = (clone $startDate)->modify('+' . $currentMonth . ' months');
    $dayInMonth        = (int)$currentMonthStart->diff($today)->days + 1; // 1-based
    $daysInMonth       = (int)$currentMonthStart->diff($currentMonthEnd)->days;
    $daysLeftInMonth   = max(0, (int)$today->diff($currentMonthEnd)->days);
    $dayInMonthPct     = $daysInMonth > 0 ? min(100, round(($dayInMonth - 1) / $daysInMonth * 100)) : 0;

    // Kalan gün (proje bitimine)
    $daysToEnd         = max(0, (int)$today->diff($endDate)->days);

    $projectDuration = [
        'progressPct'      => $progressPct,
        'elapsedDays'      => $elapsedDays,
        'totalDaysReal'    => $totalDaysReal,
        'totalMonths'      => $totalMonths,
        'currentMonth'     => $currentMonth,
        'dayInMonth'       => $dayInMonth,
        'daysInMonth'      => $daysInMonth,
        'daysLeftInMonth'  => $daysLeftInMonth,
        'dayInMonthPct'    => $dayInMonthPct,
        'daysToEnd'        => $daysToEnd,
        'startDate'        => $startDate->format('d.m.Y'),
        'endDate'          => $endDate->format('d.m.Y'),
    ];
}

// Proje notları sayısı (sekme badge için)
$openNotesCount = 0;
try {
    $notesCountStmt = $pdo->prepare("SELECT COUNT(*) FROM project_notes WHERE project_id=? AND is_done=0");
    $notesCountStmt->execute([$projectId]);
    $openNotesCount = (int)$notesCountStmt->fetchColumn();
} catch (PDOException $e) {}

// Timeline node sayısı (sekme badge için)
$timelineNodeCount = 0;
try {
    $tlCountStmt = $pdo->prepare("SELECT COUNT(*) FROM project_timeline_nodes WHERE project_id=?");
    $tlCountStmt->execute([$projectId]);
    $timelineNodeCount = (int)$tlCountStmt->fetchColumn();
} catch (PDOException $e) {}

// GSC Overview verileri — gsc aktifse yükle
$gscOverview = null;
if (!empty($project['gsc_enabled']) && !empty($project['gsc_site_url'])) {
    $gscNow = date('Y-m-d', strtotime('-3 days'));
    // Proje başlangıcı
    $gscProjectStart = !empty($project['start_date']) ? $project['start_date'] : date('Y-m-d', strtotime('-365 days'));

    // Yardımcı: dönem toplamı
    $gscSum = function($start, $end) use ($pdo, $projectId) {
        $s = $pdo->prepare("SELECT COALESCE(SUM(clicks),0) as c, COALESCE(SUM(impressions),0) as i
            FROM gsc_daily_stats WHERE project_id=? AND stat_date BETWEEN ? AND ?");
        $s->execute([$projectId, $start, $end]);
        return $s->fetch();
    };

    // 30 gün — bu dönem vs önceki 30 gün
    $d30End   = $gscNow;
    $d30Start = date('Y-m-d', strtotime('-30 days', strtotime($gscNow)));
    $d30PEnd  = date('Y-m-d', strtotime('-31 days', strtotime($gscNow)));
    $d30PStart= date('Y-m-d', strtotime('-61 days', strtotime($gscNow)));
    $cur30    = $gscSum($d30Start, $d30End);
    $prev30   = $gscSum($d30PStart, $d30PEnd);

    // 90 gün
    $d90End   = $gscNow;
    $d90Start = date('Y-m-d', strtotime('-90 days', strtotime($gscNow)));
    $d90PEnd  = date('Y-m-d', strtotime('-91 days', strtotime($gscNow)));
    $d90PStart= date('Y-m-d', strtotime('-181 days', strtotime($gscNow)));
    $cur90    = $gscSum($d90Start, $d90End);
    $prev90   = $gscSum($d90PStart, $d90PEnd);

    // Proje boyunca (başlangıçtan bugüne) — önceki eşdeğer dönem
    $projectDays = max(1, (int)((strtotime($gscNow) - strtotime($gscProjectStart)) / 86400));
    $curProj     = $gscSum($gscProjectStart, $gscNow);
    $projPStart  = date('Y-m-d', strtotime("-{$projectDays} days", strtotime($gscProjectStart)));
    $prevProj    = $gscSum($projPStart, $gscProjectStart);

    $gscChange = function($cur, $prev) {
        $diff = (int)$cur - (int)$prev;
        $pct  = $prev > 0 ? round($diff / $prev * 100, 1) : null;
        return ['diff'=>$diff, 'pct'=>$pct, 'up'=>$diff >= 0];
    };

    $gscOverview = [
        'd30'  => ['cur'=>$cur30,  'prev'=>$prev30,  'label'=>'Son 30 Gün',
                   'clicks'=>$gscChange($cur30['c'], $prev30['c']),
                   'impr'  =>$gscChange($cur30['i'], $prev30['i'])],
        'd90'  => ['cur'=>$cur90,  'prev'=>$prev90,  'label'=>'Son 90 Gün',
                   'clicks'=>$gscChange($cur90['c'], $prev90['c']),
                   'impr'  =>$gscChange($cur90['i'], $prev90['i'])],
        'proj' => ['cur'=>$curProj,'prev'=>$prevProj,'label'=>'Proje Boyunca',
                   'clicks'=>$gscChange($curProj['c'], $prevProj['c']),
                   'impr'  =>$gscChange($curProj['i'], $prevProj['i'])],
        'as_of'=> date('d.m.Y', strtotime($gscNow)),
    ];
}

// Proje metrikleri + aylık toplamlar — erken yükle
$metricsStmt = $pdo->prepare("SELECT * FROM project_metrics WHERE project_id = ? ORDER BY sort_order ASC, id ASC");
$metricsStmt->execute([$projectId]);
$projectMetrics = $metricsStmt->fetchAll();

// Aylık toplamları metriklere ekle
if (!empty($projectMetrics)) {
    $mIds = implode(',', array_column($projectMetrics, 'id'));
    $mthStmt = $pdo->query("
        SELECT metric_id, work_month, SUM(amount) as total
        FROM project_metric_history
        WHERE metric_id IN ($mIds)
        GROUP BY metric_id, work_month
    ");
    $mthTotals = [];
    foreach ($mthStmt->fetchAll() as $mt) {
        $mthTotals[$mt['metric_id']][(int)$mt['work_month']] = (int)$mt['total'];
    }
    foreach ($projectMetrics as &$pm) {
        $pm['monthly_totals'] = $mthTotals[$pm['id']] ?? [];
    }
    unset($pm);
}

// Issues ve istatistikleri — her tab'dan erişilebilir olması için erken yükle
$issuesStmt = $pdo->prepare("
    SELECT i.*, tc.name as category_name, tc.color as category_color,
           COALESCE(u.display_name, u.name) as assignee_name, tp.url as target_page_url, tp.keyword as target_page_keyword,
           (SELECT COUNT(*) FROM issue_attachments WHERE issue_id = i.id) as attachment_count
    FROM issues i
    LEFT JOIN task_categories tc ON i.category_id = tc.id
    LEFT JOIN users u ON i.assignee_id = u.id
    LEFT JOIN target_pages tp ON i.target_page_id = tp.id
    WHERE i.project_id = ?
    ORDER BY FIELD(i.status,'beklemede','cozuluyor','cozuldu'), i.sort_order ASC, i.created_at DESC
");
$issuesStmt->execute([$projectId]);
$issues = $issuesStmt->fetchAll();

$issueStats = ['total' => 0, 'beklemede' => 0, 'cozuluyor' => 0, 'cozuldu' => 0];
foreach ($issues as $iss) {
    $issueStats['total']++;
    if (isset($issueStats[$iss['status']])) $issueStats[$iss['status']]++;
}

// Milestone'ları getir — en yeni en üstte
$milestonesStmt = $pdo->prepare("SELECT * FROM project_milestones WHERE project_id = ? ORDER BY sort_order ASC, created_at ASC");
$milestonesStmt->execute([$projectId]);
$milestones = $milestonesStmt->fetchAll();

$targetPages = $pdo->prepare("SELECT tp.*, (SELECT COUNT(*) FROM tasks WHERE target_page_id = tp.id) as task_count FROM target_pages tp WHERE tp.project_id = ? ORDER BY tp.sort_order ASC, tp.created_at DESC");
$targetPages->execute([$projectId]);
$targetPages = $targetPages->fetchAll();
$totalTargetPages = count($targetPages);

$tpGroups = $pdo->prepare("SELECT * FROM target_page_groups WHERE project_id = ? ORDER BY sort_order ASC, created_at ASC");
$tpGroups->execute([$projectId]);
$tpGroups = $tpGroups->fetchAll();

$groupedPages = [];
$ungroupedPages = [];
foreach ($targetPages as $tp) {
    if ($tp['group_id']) {
        $groupedPages[$tp['group_id']][] = $tp;
    } else {
        $ungroupedPages[] = $tp;
    }
}

// Ödemeler
$paymentsStmt = $pdo->prepare("SELECT * FROM project_payments WHERE project_id = ? ORDER BY due_date ASC, period_label ASC, id ASC");
$paymentsStmt->execute([$projectId]);
$payments = $paymentsStmt->fetchAll();
$totalPaid    = array_sum(array_column(array_filter($payments, fn($p) => $p['status'] === 'odendi'), 'amount_total'));
$totalPending = array_sum(array_column(array_filter($payments, fn($p) => $p['status'] === 'beklemede'), 'amount_total'));

$taskIds = array_column($tasks, 'id');
$attachmentCounts = [];
if (!empty($taskIds)) {
    $placeholders = implode(',', array_fill(0, count($taskIds), '?'));
    $stmt = $pdo->prepare("SELECT task_id, COUNT(*) as cnt FROM task_attachments WHERE task_id IN ($placeholders) GROUP BY task_id");
    $stmt->execute($taskIds);
    foreach ($stmt->fetchAll() as $row) {
        $attachmentCounts[$row['task_id']] = (int)$row['cnt'];
    }
}

$categories = $pdo->query("SELECT * FROM task_categories ORDER BY name")->fetchAll();
// Görev atama için: SEO ekibi + bu projenin firmasındaki kullanıcılar
$assignableUsers = $pdo->prepare("SELECT u.id, u.name, u.email, u.role, u.title, c.name as company_name
    FROM users u LEFT JOIN companies c ON u.company_id = c.id
    WHERE u.role IN ('admin','staff')
       OR u.company_id = (SELECT company_id FROM projects WHERE id = ?)
    ORDER BY u.role, u.name");
$assignableUsers->execute([$projectId]);
$assignableUsers = $assignableUsers->fetchAll();
$users = $assignableUsers; // geriye dönük uyum
$clients = $pdo->query("SELECT id, name, email FROM users ORDER BY name")->fetchAll();

$statusOptions = ['beklemede', 'ilerliyor', 'durduruldu', 'iptal edildi', 'tamamlandı'];
$priorityOptions = ['acil', 'orta', 'düşük'];

$statusColors = [
    'beklemede' => 'bg-slate-100 text-slate-700',
    'ilerliyor' => 'bg-blue-100 text-blue-700',
    'durduruldu' => 'bg-orange-100 text-orange-700',
    'iptal edildi' => 'bg-red-100 text-red-700',
    'tamamlandı' => 'bg-emerald-100 text-emerald-700',
];
$priorityColors = [
    'acil' => 'bg-red-50 text-red-700',
    'orta' => 'bg-amber-50 text-amber-700',
    'düşük' => 'bg-green-50 text-green-700',
];
$statusDots = [
    'beklemede' => 'bg-slate-400',
    'ilerliyor' => 'bg-blue-500',
    'durduruldu' => 'bg-orange-500',
    'iptal edildi' => 'bg-red-500',
    'tamamlandı' => 'bg-emerald-500',
];
?>
<?php
$activeTab  = $_GET['tab'] ?? 'overview';
// Sidebar için proje bağlamını hazırla
$sidebarProject = [
    'id'    => $project['id'],
    'name'  => $project['name'],
    'tabs'  => [],
];
// Sekme sırası: Özet - Proje Akışı - Proje Görevleri - Firma Görevleri - Kritik Tespitler - Önemli Veriler - Proje Notları - Hedef Sayfalar - GSC - Sözleşme
// Sidebar sekme sirasi ve isimlendirme
$sidebarProject['tabs'][] = ['slug'=>'overview',      'label'=>'Proje Özeti',        'icon'=>'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z'];
$sidebarProject['tabs'][] = ['slug'=>'tasks',         'label'=>'Proje Görevleri',    'icon'=>'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'];
if ($showCompanyTasks) $sidebarProject['tabs'][] = ['slug'=>'company_tasks', 'label'=>'Firma Görevleri',    'icon'=>'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'];
$sidebarProject['tabs'][] = ['slug'=>'timeline',      'label'=>'Yol Haritası',       'icon'=>'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'];
if ($showIssues)       $sidebarProject['tabs'][] = ['slug'=>'issues',        'label'=>'Kritik Tespitler',  'icon'=>'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'];
if ($showMetrics)      $sidebarProject['tabs'][] = ['slug'=>'metrics',       'label'=>'Önemli Veriler',    'icon'=>'M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z'];
$sidebarProject['tabs'][] = ['slug'=>'notes',         'label'=>'Proje Notları',      'icon'=>'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'];
if ($showTargetPages)  $sidebarProject['tabs'][] = ['slug'=>'pages',         'label'=>'Hedef Sayfalar',    'icon'=>'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1'];
if ($showGsc)          $sidebarProject['tabs'][] = ['slug'=>'gsc',           'label'=>'Organik Performans','icon'=>'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'];
if ($showContract)     $sidebarProject['tabs'][] = ['slug'=>'contract',      'label'=>'Sözleşme & Ödemeler','icon'=>'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'];
?>
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<!-- Proje başlık + sekme bloğu -->
<div class="border-b border-slate-200 mb-6 -mx-4 lg:-mx-4 -mt-2 lg:-mt-4 pt-3 px-2 lg:px-2 bg-white">
    <!-- Üst satır: geri + proje adı + aksiyon butonları -->
    <div class="flex items-center justify-between pt-1 pb-3">
        <div class="flex items-center gap-3 min-w-0">
            <a href="dashboard.php" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-md hover:bg-slate-100 transition-colors flex-shrink-0" title="Projelere Dön">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <?php if (!empty($project['type_color'])): ?>
            <span class="w-2.5 h-2.5 rounded-full flex-shrink-0" style="background:<?= htmlspecialchars($project['type_color']) ?>"></span>
            <?php endif; ?>
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h2 class="text-base font-bold text-slate-900 truncate" id="projectName"><?= htmlspecialchars($project['name']) ?></h2>
                    <?php if ($user['role'] === 'admin'): ?>
                    <button onclick="openModal('editProjectModal')" class="p-1 text-slate-300 hover:text-brand-600 rounded transition-colors flex-shrink-0" title="Projeyi Düzenle">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </button>
                    <?php endif; ?>
                </div>
                <p class="text-xs text-slate-400 truncate">
                    <?= htmlspecialchars($project['company_name'] ?? '—') ?>
                    <?php if (!empty($project['type_name'])): ?> &middot; <span style="color:<?= htmlspecialchars($project['type_color'] ?? '#94a3b8') ?>"><?= htmlspecialchars($project['type_name']) ?></span><?php endif; ?>
                </p>
            </div>
        </div>
        <!-- Bağlama duyarlı butonlar — aktif sekmeye göre gösterilir -->
        <div class="flex items-center gap-1.5 flex-shrink-0">
            <?php if ($activeTab === 'tasks' && $isSeoTeam): ?>
            <button onclick="openModal('createMilestoneModal')" class="inline-flex items-center gap-1.5 bg-white border border-slate-200 hover:border-brand-300 text-slate-600 font-medium py-1.5 px-3 rounded-lg text-xs transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/></svg>
                Milestone
            </button>
            <?php if (!empty($availableTemplates)): ?>
            <button onclick="openApplyTplModal()" class="inline-flex items-center gap-1.5 bg-slate-100 hover:bg-slate-200 text-slate-600 font-medium py-1.5 px-3 rounded-lg text-xs transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                Şablon Uygula
            </button>
            <?php endif; ?>
            <button onclick="openModal('createTaskModal')" class="inline-flex items-center gap-1.5 bg-brand-600 hover:bg-brand-700 text-white font-medium py-1.5 px-3 rounded-lg text-xs transition-colors shadow-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Yeni Görev
            </button>
            <?php elseif ($activeTab === 'pages' && $user['role'] === 'admin'): ?>
            <button onclick="openModal('createTargetPageModal')" class="inline-flex items-center gap-1.5 bg-brand-600 hover:bg-brand-700 text-white font-medium py-1.5 px-3 rounded-lg text-xs transition-colors shadow-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Hedef Sayfa
            </button>
            <?php elseif ($activeTab === 'issues' && $isSeoTeam): ?>
            <button onclick="openIssueModal('create')" class="inline-flex items-center gap-1.5 bg-red-600 hover:bg-red-700 text-white font-medium py-1.5 px-3 rounded-lg text-xs transition-colors shadow-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Sorun Ekle
            </button>
            <?php elseif ($activeTab === 'metrics' && $isSeoTeam): ?>
            <button onclick="openMetricModal()" class="inline-flex items-center gap-1.5 bg-brand-600 hover:bg-brand-700 text-white font-medium py-1.5 px-3 rounded-lg text-xs transition-colors shadow-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Veri Ekle
            </button>
            <?php endif; ?>
        </div>
    </div>


</div><!-- /proje başlık bloğu -->

<?php include __DIR__ . '/overview.php'; ?>


<?php
// Görev satırı render fonksiyonu — tasks ve company_tasks sekmelerinde ortak kullanılır
function renderTaskRow($task, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik) {
    global $categories, $users;
    $isMyTask = ($task['assignee_id'] == $user['id']);
    $rowBg = $isMyTask ? 'bg-brand-50/40' : '';
    
    // Dönem etiketi — sadece Ay
    $donemHtml = '';
    if ($task['work_month']) {
        $donemHtml = '<span class="inline-flex items-center text-xs font-medium bg-violet-50 text-violet-700 px-1.5 py-0.5 rounded">' . $task['work_month'] . '. Ay</span>';
    } else {
        $donemHtml = '<span class="text-xs text-slate-300">—</span>';
    }
    
    // Kapsam
    $kapsamHtml = '';
    if ($task['target_page_id']) {
        $slug = parse_url($task['target_page_url'] ?? '', PHP_URL_PATH) ?: ($task['target_page_url'] ?? '');
        $shortSlug = mb_strlen($slug) > 20 ? mb_substr($slug, 0, 20) . '...' : $slug;
        $kapsamHtml = '<a href="target_page.php?id=' . $task['target_page_id'] . '" onclick="event.stopPropagation()" class="inline-flex items-center gap-1 text-xs text-purple-700 bg-purple-50 hover:bg-purple-100 px-2 py-0.5 rounded-full max-w-[120px] transition-colors" title="' . htmlspecialchars($task['target_page_url'] ?? '') . '">'
            . '<svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>'
            . '<span class="truncate">' . htmlspecialchars($shortSlug) . '</span></a>';
    } else {
        $kapsamHtml = '<span class="inline-flex items-center gap-1 text-xs text-sky-700 bg-sky-50 px-2 py-0.5 rounded-full"><svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>Site Geneli</span>';
    }
    
    $taskJson = htmlspecialchars(json_encode($task));
    $attCount = $attachmentCounts[$task['id']] ?? 0;
    
    echo '<tr class="task-row border-b border-slate-100 hover:bg-slate-50/50 transition-colors cursor-pointer ' . $rowBg . '" data-id="' . $task['id'] . '" onclick="toggleTaskDetail(' . $task['id'] . ', event)">';
    
    // Handle
    echo '<td class="px-3 py-3 handle cursor-grab text-slate-300 hover:text-slate-500" onclick="event.stopPropagation()"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"/></svg></td>';
    
    // Başlık
    echo '<td class="px-3 py-3"><div class="flex items-center gap-2"><span class="font-medium text-slate-900">' . htmlspecialchars($task['title']) . '</span>';
    if ($isMyTask) echo '<span class="inline-flex items-center text-xs font-medium text-brand-700 bg-brand-100 px-1.5 py-0.5 rounded-full">Benim</span>';
    if ($attCount > 0) echo '<span class="inline-flex items-center gap-0.5 text-xs text-slate-400"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>' . $attCount . '</span>';
    echo '<span class="unread-badge hidden items-center gap-1 text-xs font-bold text-white bg-blue-700 px-1.5 py-0.5 rounded-full animate-pulse" id="unread-badge-' . $task['id'] . '"><svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg><span class="badge-count"></span></span>';
    // Süre badge — SEO ekibi her görevi, firma kendi görevini girebilir
    if ($isSeoTeam || $isMyTask) {
        $dur = $task['duration_minutes'] ?? null;
        $durLabel = $dur ? $dur . ' dk' : '';
        echo '<span class="duration-badge inline-flex items-center gap-0.5 text-xs text-slate-400 hover:text-brand-600 cursor-pointer transition-colors" onclick="event.stopPropagation(); openDurationEdit(' . $task['id'] . ', ' . ($dur ?? 'null') . ')" id="dur-badge-' . $task['id'] . '" title="Süre gir">';
        echo '<svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0"/></svg>';
        echo $durLabel ? '<span>' . $durLabel . '</span>' : '<span class="text-slate-300">—</span>';
        echo '</span>';
    }
    echo '</div></td>';
    
    // Dönem
    echo '<td class="px-3 py-3"><div class="flex items-center gap-1 flex-wrap">' . $donemHtml . '</div></td>';
    
    // Kapsam
    echo '<td class="px-3 py-3">' . $kapsamHtml . '</td>';
    
    // Durum
    echo '<td class="px-3 py-3" onclick="event.stopPropagation()">';
    if ($isSeoTeam || $isMyTask) {
        echo '<select onchange="updateTaskField(' . $task['id'] . ', \'status\', this.value, this)" class="inline-select text-xs font-medium rounded-full px-2.5 py-1 border-0 cursor-pointer focus:ring-2 focus:ring-brand-500 ' . ($statusColors[$task['status']] ?? '') . '">';
        foreach ($statusOptions as $s) echo '<option value="' . $s . '"' . ($task['status'] === $s ? ' selected' : '') . '>' . ucfirst($s) . '</option>';
        echo '</select>';
    } else {
        echo '<span class="inline-flex items-center gap-1.5 text-xs font-medium rounded-full px-2.5 py-1 ' . ($statusColors[$task['status']] ?? '') . '"><span class="w-1.5 h-1.5 rounded-full ' . ($statusDots[$task['status']] ?? '') . '"></span>' . ucfirst($task['status']) . '</span>';
    }
    echo '</td>';
    
    // Öncelik
    echo '<td class="px-3 py-3" onclick="event.stopPropagation()"><select onchange="updateTaskField(' . $task['id'] . ', \'priority\', this.value, this)" class="inline-select text-xs font-medium rounded-full px-2.5 py-1 border-0 cursor-pointer ' . ($priorityColors[$task['priority']] ?? '') . '">';
    foreach ($priorityOptions as $p) echo '<option value="' . $p . '"' . ($task['priority'] === $p ? ' selected' : '') . '>' . ucfirst($p) . '</option>';
    echo '</select></td>';
    
    // Kategori
    echo '<td class="px-3 py-3" onclick="event.stopPropagation()">';
    if ($isSeoTeam) {
        // Seçili kategorinin rengini JS ile arka plana uygula
        $catColor = htmlspecialchars($task['category_color'] ?? '#94a3b8');
        $catName  = $task['category_name'] ? htmlspecialchars($task['category_name']) : '—';
        // Dot + isim görünümü, arkada gizli select
        echo '<div class="relative inline-flex items-center" onclick="event.stopPropagation()">';
        echo '<span class="inline-flex items-center gap-1.5 text-xs text-slate-700 font-medium cursor-pointer select-none pointer-events-none">';
        echo '<span class="w-2 h-2 rounded-full flex-shrink-0" style="background:' . $catColor . '"></span>';
        echo $catName;
        echo '</span>';
        $catColorsJson = htmlspecialchars(json_encode(array_combine(array_column($categories, 'id'), array_column($categories, 'color'))), ENT_QUOTES);
        echo '<select onchange="updateCategoryField(' . $task['id'] . ', this)" class="absolute inset-0 opacity-0 cursor-pointer w-full" data-cat-colors="' . $catColorsJson . '">';
        echo '<option value="" data-color="">—</option>';
        foreach ($categories as $cat) {
            $sel = ($task['category_id'] == $cat['id']) ? ' selected' : '';
            echo '<option value="' . $cat['id'] . '" data-color="' . htmlspecialchars($cat['color']) . '"' . $sel . '>' . htmlspecialchars($cat['name']) . '</option>';
        }
        echo '</select>';
        echo '</div>';
    } else {
        if ($task['category_name']) echo '<span class="inline-flex items-center gap-1.5 text-xs text-slate-600"><span class="w-2 h-2 rounded-full flex-shrink-0" style="background:' . htmlspecialchars($task['category_color']) . '"></span>' . htmlspecialchars($task['category_name']) . '</span>';
        else echo '<span class="text-xs text-slate-300">—</span>';
    }
    echo '</td>';
    
    // Hedeflenen Tarih
    echo '<td class="px-3 py-3">';
    echo $task['due_date'] ? '<span class="text-xs text-slate-600">' . date('d.m.Y', strtotime($task['due_date'])) . '</span>' : '<span class="text-xs text-slate-300">—</span>';
    echo '</td>';

    // Tamamlanma Tarihi
    echo '<td class="px-3 py-3">';
    if (!empty($task['completed_at'])) {
        echo '<span class="text-xs text-emerald-600 font-medium">' . date('d.m.Y', strtotime($task['completed_at'])) . '</span>';
    } else {
        echo '<span class="text-xs text-slate-300">—</span>';
    }
    echo '</td>';

    // Son Kontrol (sadece SEO ekibi değiştirebilir)
    $approved   = !empty($task['seo_approved']);
    $approvedId = 'approve-' . $task['id'];
    echo '<td class="px-3 py-3 text-center" onclick="event.stopPropagation()">';
    if ($isSeoTeam) {
        echo '<button onclick="toggleSeoApproved(' . $task['id'] . ', this)" 
            data-approved="' . ($approved ? '1' : '0') . '"
            title="' . ($approved ? 'Onaylandı — kaldırmak için tıkla' : 'Son kontrolü onayla') . '"
            class="w-6 h-6 rounded flex items-center justify-center mx-auto transition-all ' . ($approved ? 'bg-emerald-500 text-white hover:bg-emerald-600' : 'border-2 border-slate-300 text-transparent hover:border-emerald-400') . '">';
        echo '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>';
        echo '</button>';
    } else {
        // Müşteri sadece görebilir
        if ($approved) {
            echo '<span class="inline-flex w-6 h-6 rounded bg-emerald-500 items-center justify-center mx-auto"><svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg></span>';
        } else {
            echo '<span class="inline-flex w-5 h-5 rounded border-2 border-slate-200 mx-auto"></span>';
        }
    }
    echo '</td>';

    // Atanan
    echo '<td class="px-3 py-3">';
    $userSvg = '<svg class="w-3 h-3 inline mr-0.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>';
    if ($isSeoTeam) {
        echo '<select onchange="updateTaskField(' . $task['id'] . ', \'assignee_id\', this.value, this)" class="inline-select text-xs font-medium rounded-full px-2.5 py-1 border-0 cursor-pointer focus:ring-2 focus:ring-brand-500 bg-slate-100 text-slate-600">';
        echo '<option value="">—</option>';
        foreach ($users as $u) {
            $sel = ($task['assignee_id'] == $u['id']) ? ' selected' : '';
            $label = htmlspecialchars($u['display_name'] ?: $u['name']);
            echo '<option value="' . $u['id'] . '"' . $sel . '>' . $label . '</option>';
        }
        echo '</select>';
    } else {
        echo $task['assignee_name'] ? '<span class="text-xs text-slate-600">' . $userSvg . htmlspecialchars($task['assignee_name']) . '</span>' : '<span class="text-xs text-slate-300">—</span>';
    }
    echo '</td>';
    
    // Aksiyonlar
    echo '<td class="px-3 py-3 text-right" onclick="event.stopPropagation()">';
    if ($isSeoTeam) {
        echo '<div class="flex items-center justify-end gap-1">';
        echo '<button onclick="editTask(' . $taskJson . ')" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-md hover:bg-brand-50 transition-colors" title="Düzenle"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg></button>';
        echo '<button onclick="cloneTask(' . $task['id'] . ')" class="p-1.5 text-slate-400 hover:text-emerald-600 rounded-md hover:bg-emerald-50 transition-colors" title="Klonla"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg></button>';
        echo '<button onclick="if(confirm(\'Bu görevi silmek istediğinize emin misiniz?\')) deleteTask(' . $task['id'] . ')" class="p-1.5 text-slate-400 hover:text-red-500 rounded-md hover:bg-red-50 transition-colors" title="Sil"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg></button>';
        echo '</div>';
    }
    echo '</td>';
    echo '</tr>';
}
?>

<?php
// milestoneMap her sekme için gerekli — tasks bloğunun dışında tanımla
$milestoneMap = [];
foreach ($milestones as $ms) { $milestoneMap[$ms['id']] = $ms; }
?>

<?php if ($activeTab === 'tasks'): ?>
<!-- Status Filter -->
<div class="flex flex-wrap gap-2 mb-6">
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
foreach ($milestones as $ms) { $milestoneMap[$ms['id']] = $ms; }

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
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-32">Kapsam</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-36">Durum</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Öncelik</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Kategori</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-24">Hedeflenen Tarih</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Tamamlanma Tarihi</th>
                    <th class="text-center px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-20">Son Kontrol</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Atanan</th>
                    <th class="w-20 px-3 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 no-ms-sortable" data-milestone-id="0">
                <?php foreach ($noMilestoneTasks as $task): ?>
                <?php renderTaskRow($task, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik); ?>
                <tr class="task-detail hidden" id="detail-<?= $task['id'] ?>">
                    <td colspan="12" class="px-0 py-0">
                        <div class="bg-slate-50/80 border-t border-slate-100 px-6 py-5">
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div>
                                    <div class="flex items-center justify-between mb-2">
                                        <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Açıklama</h4>
                                        <button onclick="event.stopPropagation(); toggleDescEdit(<?= $task['id'] ?>)"
                                            class="text-xs text-slate-400 hover:text-brand-600 transition-colors flex items-center gap-1">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                            Düzenle
                                        </button>
                                    </div>
                                    <div id="desc-view-<?= $task['id'] ?>" class="text-sm text-slate-700 leading-relaxed">
                                        <?= $task['description'] ? nl2br(htmlspecialchars($task['description'])) : '<span class="text-slate-400 italic">Açıklama eklenmemiş</span>' ?>
                                    </div>
                                    <div id="desc-edit-<?= $task['id'] ?>" class="hidden" onclick="event.stopPropagation()">
                                        <textarea id="desc-textarea-<?= $task['id'] ?>" rows="4"
                                            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg resize-y focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"
                                        ><?= htmlspecialchars($task['description'] ?? '') ?></textarea>
                                        <div class="flex gap-2 mt-1.5">
                                            <button onclick="saveDescription(<?= $task['id'] ?>)"
                                                class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">Kaydet</button>
                                            <button onclick="toggleDescEdit(<?= $task['id'] ?>)"
                                                class="text-xs text-slate-500 hover:text-slate-700 px-3 py-1.5 rounded-lg border border-slate-200 hover:border-slate-300 transition-colors">İptal</button>
                                        </div>
                                    </div>
                                    <div class="mt-3 flex flex-wrap gap-4 text-xs text-slate-500">
                                        <span>Oluşturulma: <?= date('d.m.Y H:i', strtotime($task['created_at'])) ?></span>
                                    </div>
                                </div>
                                <div>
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
// Milestones DESC sırada (en yeni üstte) — her birinin altında görevler
$msIndex = count($milestones); // sayaç için
foreach ($milestones as $ms):
    $msTasks = $tasksByMilestone[$ms['id']] ?? [];
    $totalMsTasks = count($msTasks);
    $doneMsTasks  = count(array_filter($msTasks, fn($t) => $t['status'] === 'tamamlandı'));
    $msDonePct    = $totalMsTasks > 0 ? round($doneMsTasks / $totalMsTasks * 100) : 0;
    $msDuration  = array_sum(array_filter(array_column($msTasks, 'duration_minutes')));
    $msDurLabel  = $msDuration > 0 ? ($msDuration >= 60 ? round($msDuration/60, 1) . ' sa' : $msDuration . ' dk') : null;
    $msId = $ms['id'];
?>
<!-- Milestone separator -->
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
    <div class="bg-white border border-slate-200 rounded-b-xl overflow-hidden" id="ms-tasks-<?= $msId ?>">
        <div class="overflow-x-auto">
        <table class="w-full text-sm task-table" data-milestone="<?= $msId ?>">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-200">
                    <th class="w-8 px-3 py-2.5"></th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider">Görev</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Dönem</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-32">Kapsam</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-36">Durum</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-28">Öncelik</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-32">Kategori</th>
                    <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs uppercase tracking-wider w-24">Hedeflenen Tarih</th>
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
                <?php foreach ($msTasks as $task): ?>
                <?php renderTaskRow($task, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik); ?>
                <!-- Detail row -->
                <tr class="task-detail hidden" id="detail-<?= $task['id'] ?>">
                    <td colspan="12" class="px-0 py-0">
                        <div class="bg-slate-50/80 border-t border-slate-100 px-6 py-5">
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div>
                                    <div class="flex items-center justify-between mb-2">
                                        <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Açıklama</h4>
                                        <button onclick="event.stopPropagation(); toggleDescEdit(<?= $task['id'] ?>)"
                                            class="text-xs text-slate-400 hover:text-brand-600 transition-colors flex items-center gap-1">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                            Düzenle
                                        </button>
                                    </div>
                                    <div id="desc-view-<?= $task['id'] ?>" class="text-sm text-slate-700 leading-relaxed">
                                        <?= $task['description'] ? nl2br(htmlspecialchars($task['description'])) : '<span class="text-slate-400 italic">Açıklama eklenmemiş</span>' ?>
                                    </div>
                                    <div id="desc-edit-<?= $task['id'] ?>" class="hidden" onclick="event.stopPropagation()">
                                        <textarea id="desc-textarea-<?= $task['id'] ?>" rows="4"
                                            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg resize-y focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"
                                        ><?= htmlspecialchars($task['description'] ?? '') ?></textarea>
                                        <div class="flex gap-2 mt-1.5">
                                            <button onclick="saveDescription(<?= $task['id'] ?>)"
                                                class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">Kaydet</button>
                                            <button onclick="toggleDescEdit(<?= $task['id'] ?>)"
                                                class="text-xs text-slate-500 hover:text-slate-700 px-3 py-1.5 rounded-lg border border-slate-200 hover:border-slate-300 transition-colors">İptal</button>
                                        </div>
                                    </div>
                                    <div class="mt-3 flex flex-wrap gap-4 text-xs text-slate-500">
                                        <span>Oluşturulma: <?= date('d.m.Y H:i', strtotime($task['created_at'])) ?></span>
                                    </div>
                                </div>
                                <div>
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
<?php endforeach; ?>
</div>

<?php endif; // milestones ?>
<?php endif; // filteredTasks empty/else ?>
<?php endif; // tasks tab ?>

<!-- ── FİRMA GÖREVLERİ SEKMESİ ──────────────────────────────── -->
<?php if ($activeTab === 'company_tasks'): ?>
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
    if ($msId && isset($milestoneMap[$msId])) {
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
    <!-- Toggle Switch: Tüm Görevler -->
    <a href="?id=<?= $projectId ?>&tab=company_tasks<?= !$ctShowAll ? '&ct_show_all=1' : '' ?><?= $ctStatusFilter ? '&ct_status='.urlencode($ctStatusFilter) : '' ?>"
        class="inline-flex items-center gap-2 text-xs font-semibold px-2.5 py-1.5 rounded-full border transition-all duration-200
        <?= $ctShowAll ? 'bg-brand-50 text-brand-700 border-brand-300' : 'bg-white text-slate-500 border-slate-200 hover:border-brand-300 hover:text-brand-600' ?>"
        title="<?= $ctShowAll ? 'Sadece firma görevlerini göster' : 'Tüm görevleri göster' ?>">
        <!-- Toggle switch görsel -->
        <span class="relative inline-flex w-8 h-4 rounded-full transition-colors duration-200 flex-shrink-0 <?= $ctShowAll ? 'bg-brand-600' : 'bg-slate-200' ?>">
            <span class="absolute top-0.5 left-0.5 w-3 h-3 bg-white rounded-full shadow-sm transition-transform duration-200 <?= $ctShowAll ? 'translate-x-4' : 'translate-x-0' ?>"></span>
            <?php if (!$ctShowAll): ?>
            <span class="absolute inset-0 rounded-full animate-ping bg-brand-400 opacity-20"></span>
            <?php endif; ?>
        </span>
        <?= $ctShowAll ? 'Yalnızca Firma Görevlerini Göster' : 'SEO Ekibi Görevlerini de Göster' ?>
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
                <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs tracking-wider">Görev</th>
                <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs tracking-wider w-28">Dönem</th>
                <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs tracking-wider w-32">Kapsam</th>
                <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs tracking-wider w-36">Durum</th>
                <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs tracking-wider w-28">Öncelik</th>
                <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs tracking-wider w-28">Kategori</th>
                <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs tracking-wider w-24">Hedeflenen</th>
                <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs tracking-wider w-28">Tamamlandı</th>
                <th class="text-center px-3 py-2.5 font-semibold text-slate-500 text-xs tracking-wider w-20">Son Kontrol</th>
                <th class="text-left px-3 py-2.5 font-semibold text-slate-500 text-xs tracking-wider w-28">Atanan</th>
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
                renderTaskRow($ct, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik);
                renderCtDetailRow($ct, $isSeoTeam);
            endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; // ctNoMilestone ?>

<?php // ── Milestone gruplu görevler ────────────────────────────────
foreach ($milestones as $ms):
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
                    renderTaskRow($ct, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik);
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
<?php endif; // company_tasks tab ?>

<!-- Target Pages Tab -->
<?php if ($activeTab === 'pages'): ?>
<?php if ($user['role'] === 'admin'): ?>
<div class="flex items-center gap-2 mb-4">
    <button onclick="openModal('createGroupModal')" class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600 bg-white border border-slate-200 hover:border-brand-300 hover:text-brand-600 px-3 py-1.5 rounded-lg transition-colors">
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/></svg>
        Yeni Grup
    </button>
</div>
<?php endif; ?>

<?php if (empty($targetPages)): ?>
<div class="text-center py-20">
    <svg class="w-16 h-16 text-slate-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    <p class="text-slate-500 text-lg">Henüz hedef sayfa bulunmuyor</p>
    <p class="text-slate-400 text-sm mt-1">Yeni bir hedef sayfa ekleyerek başlayın</p>
</div>
<?php else: ?>

<?php
function renderTargetPageRow($tp, $user, $isAdmin) {
    $displayUrl = $tp['url'];
    $parsedPath = parse_url($tp['url'], PHP_URL_PATH);
    if ($parsedPath && $parsedPath !== '/') $displayUrl = $parsedPath;
    ?>
    <tr class="tp-row border-b border-slate-100 hover:bg-slate-50/50 transition-colors cursor-pointer" data-id="<?= $tp['id'] ?>" onclick="window.location.href='target_page.php?id=<?= $tp['id'] ?>'">
        <?php if ($isAdmin): ?>
        <td class="px-2 py-3 w-8 handle cursor-grab text-slate-300 hover:text-slate-500" onclick="event.stopPropagation()">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"/></svg>
        </td>
        <?php endif; ?>
        <td class="px-4 py-3">
            <div class="flex items-center gap-2">
                <svg class="w-4 h-4 text-purple-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                <div class="min-w-0">
                    <span class="text-sm font-medium text-slate-900 hover:text-brand-600 transition-colors truncate block max-w-md" title="<?= htmlspecialchars($tp['url']) ?>">
                        <?= htmlspecialchars($displayUrl) ?>
                    </span>
                </div>
            </div>
        </td>
        <td class="px-4 py-3">
            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-purple-700 bg-purple-50 px-2 py-1 rounded-full">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 20l4-16m2 16l4-16M6 9h14M4 15h14"/></svg>
                <?= htmlspecialchars($tp['keyword']) ?>
            </span>
        </td>
        <td class="px-4 py-3">
            <span class="text-sm text-slate-600"><?= (int)$tp['task_count'] ?></span>
        </td>
        <?php if ($isSeoTeam && !$isAdmin): ?>
        <td class="px-4 py-3 text-right" onclick="event.stopPropagation()">
            <button onclick="openCreateTask(null, <?= $tp['id'] ?>)" title="Bu sayfaya görev ekle"
                class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-brand-600 bg-brand-50 rounded-lg hover:bg-brand-100 transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Görev
            </button>
        </td>
        <?php endif; ?>
        <?php if ($isAdmin): ?>
        <td class="px-4 py-3 text-right" onclick="event.stopPropagation()">
            <div class="flex items-center justify-end gap-1">
                <button onclick="openCreateTask(null, <?= $tp['id'] ?>)" title="Bu sayfaya görev ekle"
                    class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-brand-600 bg-brand-50 rounded-lg hover:bg-brand-100 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Görev
                </button>
                <button onclick="editTargetPage(<?= htmlspecialchars(json_encode($tp)) ?>)" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-md hover:bg-brand-50 transition-colors" title="Düzenle">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                </button>
                <button onclick="if(confirm('Bu hedef sayfayı silmek istediğinize emin misiniz?')) deleteTargetPage(<?= $tp['id'] ?>)" class="p-1.5 text-slate-400 hover:text-red-500 rounded-md hover:bg-red-50 transition-colors" title="Sil">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>
            </div>
        </td>
        <?php endif; ?>
    </tr>
    <?php
}

$isAdmin = $user['role'] === 'admin';
?>

<!-- Grouped Target Pages -->
<?php foreach ($tpGroups as $group):
    $pagesInGroup = $groupedPages[$group['id']] ?? [];
    $groupTaskCount = array_sum(array_column($pagesInGroup, 'task_count'));
?>
<div class="tp-group mb-4" data-group-id="<?= $group['id'] ?>">
    <div class="flex items-center gap-2 mb-2 group cursor-pointer select-none" onclick="toggleGroup(<?= $group['id'] ?>)">
        <svg class="w-4 h-4 text-slate-400 transition-transform group-chevron" id="groupChevron-<?= $group['id'] ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
        <div class="flex items-center gap-2">
            <svg class="w-4 h-4 text-brand-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/></svg>
            <span class="text-sm font-semibold text-slate-800"><?= htmlspecialchars($group['name']) ?></span>
            <span class="text-xs text-slate-400 bg-slate-100 px-1.5 py-0.5 rounded-full"><?= count($pagesInGroup) ?> sayfa</span>
            <span class="text-xs text-slate-400">&middot; <?= $groupTaskCount ?> görev</span>
        </div>
        <?php if ($isAdmin): ?>
        <div class="ml-auto flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity" onclick="event.stopPropagation()">
            <button onclick="editGroup(<?= htmlspecialchars(json_encode($group)) ?>)" class="p-1 text-slate-400 hover:text-brand-600 rounded hover:bg-brand-50 transition-colors" title="Grubu Düzenle">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </button>
            <button onclick="if(confirm('Bu grubu silmek istediğinize emin misiniz? Gruptaki sayfalar grupsuz olacaktır.')) deleteGroup(<?= $group['id'] ?>)" class="p-1 text-slate-400 hover:text-red-500 rounded hover:bg-red-50 transition-colors" title="Grubu Sil">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            </button>
        </div>
        <?php endif; ?>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden" id="groupContent-<?= $group['id'] ?>">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200">
                        <?php if ($isAdmin): ?><th class="w-8 px-2 py-2"></th><?php endif; ?>
                        <th class="text-left px-4 py-2 font-semibold text-slate-600 text-xs uppercase tracking-wider">URL</th>
                        <th class="text-left px-4 py-2 font-semibold text-slate-600 text-xs uppercase tracking-wider w-48">Anahtar Kelime</th>
                        <th class="text-left px-4 py-2 font-semibold text-slate-600 text-xs uppercase tracking-wider w-20">Görev</th>
                        <?php if ($isAdmin): ?><th class="w-24 px-4 py-2"></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody class="tp-sortable" data-group-id="<?= $group['id'] ?>">
                    <?php if (empty($pagesInGroup)): ?>
                    <tr class="tp-empty-placeholder"><td colspan="<?= $isAdmin ? 5 : 3 ?>" class="text-center py-6 text-slate-400 text-sm">Bu grupta henüz hedef sayfa yok</td></tr>
                    <?php else: ?>
                    <?php foreach ($pagesInGroup as $tp): ?>
                    <?php renderTargetPageRow($tp, $user, $isAdmin); ?>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Ungrouped Target Pages -->
<?php if (!empty($ungroupedPages) || !empty($tpGroups)): ?>
<?php if (!empty($tpGroups)): ?>
<div class="flex items-center gap-2 mb-2 mt-4">
    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    <span class="text-sm font-semibold text-slate-600">Grupsuz Sayfalar</span>
    <span class="text-xs text-slate-400 bg-slate-100 px-1.5 py-0.5 rounded-full"><?= count($ungroupedPages) ?></span>
</div>
<?php endif; ?>
<div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <?php if (empty($tpGroups)): ?>
            <thead>
                <tr class="bg-slate-50 border-b border-slate-200">
                    <?php if ($isAdmin): ?><th class="w-8 px-2 py-2"></th><?php endif; ?>
                    <th class="text-left px-4 py-2 font-semibold text-slate-600 text-xs uppercase tracking-wider">Hedef Sayfa URL</th>
                    <th class="text-left px-4 py-2 font-semibold text-slate-600 text-xs uppercase tracking-wider w-48">Birincil Anahtar Kelime</th>
                    <th class="text-left px-4 py-2 font-semibold text-slate-600 text-xs uppercase tracking-wider w-20">Görev</th>
                    <?php if ($isAdmin): ?><th class="w-24 px-4 py-2"></th><?php endif; ?>
                </tr>
            </thead>
            <?php else: ?>
            <thead>
                <tr class="bg-slate-50 border-b border-slate-200">
                    <?php if ($isAdmin): ?><th class="w-8 px-2 py-2"></th><?php endif; ?>
                    <th class="text-left px-4 py-2 font-semibold text-slate-600 text-xs uppercase tracking-wider">URL</th>
                    <th class="text-left px-4 py-2 font-semibold text-slate-600 text-xs uppercase tracking-wider w-48">Anahtar Kelime</th>
                    <th class="text-left px-4 py-2 font-semibold text-slate-600 text-xs uppercase tracking-wider w-20">Görev</th>
                    <?php if ($isAdmin): ?><th class="w-24 px-4 py-2"></th><?php endif; ?>
                </tr>
            </thead>
            <?php endif; ?>
            <tbody class="tp-sortable" data-group-id="0">
                <?php if (empty($ungroupedPages) && !empty($tpGroups)): ?>
                <tr class="tp-empty-placeholder"><td colspan="<?= $isAdmin ? 5 : 3 ?>" class="text-center py-4 text-slate-400 text-xs">Sayfaları buraya sürükleyin</td></tr>
                <?php else: ?>
                <?php foreach ($ungroupedPages as $tp): ?>
                <?php renderTargetPageRow($tp, $user, $isAdmin); ?>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php endif; ?>
<?php endif; // end pages tab ?>

<?php if ($activeTab === 'issues'): ?>
<?php
// Proje özet kartları — show_on_project=1 ve metrik değeri olan sorunlar
$featuredIssues = array_filter($issues, fn($i) => !empty($i['show_on_project']) && !empty($i['metric_value']));

$statusLabels  = ['beklemede'=>'Beklemede','cozuluyor'=>'Çözülüyor','cozuldu'=>'Çözüldü'];
$statusColors  = [
    'beklemede' => 'bg-red-100 text-red-700 border-red-200',
    'cozuluyor' => 'bg-amber-100 text-amber-700 border-amber-200',
    'cozuldu'   => 'bg-emerald-100 text-emerald-700 border-emerald-200',
];
$statusDots  = ['beklemede'=>'bg-red-400','cozuluyor'=>'bg-amber-400','cozuldu'=>'bg-emerald-400'];
$priorityLabels = ['dusuk'=>'Düşük','normal'=>'Normal','yuksek'=>'Yüksek','kritik'=>'Kritik'];
$priorityColors = ['dusuk'=>'text-slate-400','normal'=>'text-blue-500','yuksek'=>'text-orange-500','kritik'=>'text-red-600 font-semibold'];
$rowBg = ['beklemede'=>'bg-red-50/40','cozuluyor'=>'bg-amber-50/40','cozuldu'=>'bg-emerald-50/30'];
?>

<?php if (!empty($featuredIssues)): ?>
<!-- Öne çıkan sorun istatistik kartları -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3 mb-5">
    <?php foreach ($featuredIssues as $fi):
        $fiPct = (!empty($fi['resolved_value']) && $fi['metric_value'] > 0)
            ? min(100, round($fi['resolved_value'] / $fi['metric_value'] * 100)) : 0;
        $barColor  = $fiPct >= 100 ? 'bg-emerald-500' : ($fiPct >= 50 ? 'bg-amber-400' : 'bg-red-400');
        $textColor = $fiPct >= 100 ? 'text-emerald-600' : ($fiPct >= 50 ? 'text-amber-500' : 'text-red-500');
        $statusRing = ['beklemede'=>'ring-red-200','cozuluyor'=>'ring-amber-200','cozuldu'=>'ring-emerald-200'];
        $ring = $statusRing[$fi['status']] ?? 'ring-slate-200';
    ?>
    <div class="bg-white rounded-xl ring-1 <?= $ring ?> p-4 flex flex-col gap-2 relative overflow-hidden">
        <!-- Dekor çizgi sol kenar -->
        <div class="absolute left-0 top-0 bottom-0 w-1 <?= str_replace('ring-','bg-',$ring) ?> opacity-60 rounded-l-xl"></div>

        <!-- Tespit -->
        <div>
            <p class="text-2xl font-bold text-slate-800 leading-none"><?= number_format($fi['metric_value']) ?></p>
            <p class="text-xs text-slate-400 mt-1 capitalize"><?= htmlspecialchars($fi['metric_label'] ?: $fi['title']) ?></p>
        </div>

        <!-- Çözülen -->
        <?php if (!empty($fi['resolved_value'])): ?>
        <div class="border-t border-slate-100 pt-2">
            <p class="text-base font-semibold text-slate-600 leading-none"><?= number_format($fi['resolved_value']) ?></p>
            <p class="text-xs text-slate-400 mt-0.5 capitalize"><?= htmlspecialchars($fi['resolved_label'] ?: 'çözüldü') ?></p>
        </div>
        <?php endif; ?>

        <!-- Yüzde + bar -->
        <div>
            <div class="flex items-center justify-between mb-1">
                <span class="text-xs font-bold <?= $textColor ?>">%<?= $fiPct ?> Çözüldü</span>
                <?php if (!empty($fi['affected_pages'])): ?>
                <span class="text-xs text-slate-300"><?= number_format($fi['affected_pages']) ?> sayfa</span>
                <?php endif; ?>
            </div>
            <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                <div class="h-full rounded-full <?= $barColor ?> transition-all" style="width:<?= $fiPct ?>%"></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Üst bar -->
<div class="flex items-center justify-between mb-4">
    <div class="flex items-center gap-3">
        <div class="flex gap-2">
            <?php foreach ([''=>'Tümü','beklemede'=>'Beklemede','cozuluyor'=>'Çözülüyor','cozuldu'=>'Çözüldü'] as $s => $lbl):
                $cnt = $s === '' ? $issueStats['total'] : ($issueStats[$s] ?? 0);
                $active = ($_GET['issue_status'] ?? '') === $s;
                $url = '?id='.$projectId.'&tab=issues'.($s?'&issue_status='.$s:'');
            ?>
            <a href="<?= $url ?>" class="px-3 py-1 text-xs font-medium rounded-full border transition-colors
                <?= $active ? 'bg-brand-600 text-white border-brand-600' : 'text-slate-600 border-slate-200 hover:border-brand-300' ?>">
                <?= $lbl ?> (<?= $cnt ?>)
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if ($isSeoTeam): ?>
    <button onclick="openIssueModal('create')"
        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700 transition-colors">
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        Sorun Ekle
    </button>
    <?php endif; ?>
</div>

<?php
// Filtrele
$filteredIssues = $issues;
$issueStatusFilter = $_GET['issue_status'] ?? '';
if ($issueStatusFilter !== '') {
    $filteredIssues = array_filter($issues, fn($i) => $i['status'] === $issueStatusFilter);
}
?>

<?php if (empty($filteredIssues)): ?>
<div class="text-center py-16 bg-white rounded-xl border border-slate-200">
    <svg class="w-12 h-12 text-slate-200 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    <p class="text-slate-400 font-medium">Sorun bulunamadı</p>
    <?php if ($isSeoTeam && !$issueStatusFilter): ?>
    <p class="text-slate-300 text-xs mt-1">Henüz hiç sorun eklenmemiş</p>
    <?php endif; ?>
</div>
<?php else: ?>

<div class="space-y-2" id="issueList">
<?php foreach ($filteredIssues as $iss): ?>
<?php
$bg     = $rowBg[$iss['status']] ?? '';
$border = $iss['status'] === 'cozuldu' ? 'border-emerald-200' : ($iss['status'] === 'cozuluyor' ? 'border-amber-200' : 'border-red-200');
?>
<?php
$hasMetric   = !empty($iss['metric_value']) && $iss['metric_value'] > 0;
$pct         = ($hasMetric && !empty($iss['resolved_value'])) ? min(100, round($iss['resolved_value'] / $iss['metric_value'] * 100)) : 0;
?>
<div class="issue-row rounded-xl border <?= $border ?> <?= $bg ?> overflow-hidden"
     id="issue-<?= $iss['id'] ?>"
     data-priority="<?= $iss['priority'] ?>"
     data-category-id="<?= $iss['category_id'] ?? '' ?>"
     data-target-page-id="<?= $iss['target_page_id'] ?? '' ?>"
     data-assignee-id="<?= $iss['assignee_id'] ?? '' ?>"
     data-metric-label="<?= htmlspecialchars($iss['metric_label'] ?? '') ?>"
     data-metric-value="<?= $iss['metric_value'] ?? '' ?>"
     data-affected-pages="<?= $iss['affected_pages'] ?? '' ?>"
     data-resolved-label="<?= htmlspecialchars($iss['resolved_label'] ?? '') ?>"
     data-resolved-value="<?= $iss['resolved_value'] ?? '' ?>"
     data-show-on-project="<?= $iss['show_on_project'] ?? 0 ?>">
    <!-- Başlık satırı -->
    <div class="flex items-start gap-3 px-4 py-3 cursor-pointer select-none"
         onclick="toggleIssueDetail(<?= $iss['id'] ?>)">

        <!-- Durum dot -->
        <span class="mt-1 flex-shrink-0 w-2 h-2 rounded-full <?= $statusDots[$iss['status']] ?>"></span>

        <!-- Başlık + meta -->
        <div class="flex-1 min-w-0">
            <p class="text-sm font-medium text-slate-800 <?= $iss['status'] === 'cozuldu' ? 'line-through text-slate-400' : '' ?>">
                <?= htmlspecialchars($iss['title']) ?>
            </p>
            <div class="flex flex-wrap items-center gap-2 mt-1">
                <?php if ($iss['category_name']): ?>
                <span class="inline-flex items-center gap-1 text-xs px-1.5 py-0.5 rounded"
                      style="background:<?= htmlspecialchars($iss['category_color']) ?>22;color:<?= htmlspecialchars($iss['category_color']) ?>">
                    <?= htmlspecialchars($iss['category_name']) ?>
                </span>
                <?php endif; ?>
                <?php if ($iss['target_page_url']): ?>
                <span class="text-xs text-slate-400 truncate max-w-xs" title="<?= htmlspecialchars($iss['target_page_url']) ?>">
                    📄 <?= htmlspecialchars($iss['target_page_keyword'] ?: $iss['target_page_url']) ?>
                </span>
                <?php endif; ?>
                <?php if ($iss['assignee_name']): ?>
                <span class="inline-flex items-center gap-1 text-xs text-slate-400"><svg class="w-3 h-3 inline-block text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg> <?= htmlspecialchars($iss['assignee_name']) ?></span>
                <?php endif; ?>
                <?php $attCnt = $issueAttachCounts[$iss['id']] ?? 0; ?>
                <?php if ($attCnt): ?>
                <span class="text-xs text-slate-400">📎 <?= $attCnt ?></span>
                <?php endif; ?>
                <?php if (!empty($iss['affected_pages'])): ?>
                <span class="text-xs text-slate-400">🔎 <?= number_format($iss['affected_pages']) ?> sayfa etkileniyor</span>
                <?php endif; ?>
            </div>
            <?php if ($hasMetric): ?>
            <div class="mt-2 flex items-center gap-2">
                <div class="flex-1 bg-slate-200 rounded-full h-1.5 overflow-hidden">
                    <div class="h-1.5 rounded-full transition-all <?= $pct >= 100 ? 'bg-emerald-500' : ($pct > 50 ? 'bg-amber-400' : 'bg-red-400') ?>"
                         style="width:<?= $pct ?>%"></div>
                </div>
                <span class="text-xs text-slate-400 whitespace-nowrap flex-shrink-0">
                    <?php if (!empty($iss['resolved_value'])): ?>
                    <?= number_format($iss['resolved_value']) ?> / <?= number_format($iss['metric_value']) ?>
                    <span class="text-slate-300">(<?= $pct ?>%)</span>
                    <?php else: ?>
                    <?= number_format($iss['metric_value']) ?> <?= htmlspecialchars($iss['metric_label']) ?>
                    <?php endif; ?>
                </span>
            </div>
            <?php endif; ?>
        </div>

        <!-- Sağ: öncelik + durum + butonlar -->
        <div class="flex items-center gap-2 flex-shrink-0">
            <?php if ($isSeoTeam): ?>
            <select onchange="updateIssuePriority(<?= $iss['id'] ?>, this.value)" onclick="event.stopPropagation()"
                class="inline-select text-xs border rounded px-1.5 py-0.5 cursor-pointer <?= $priorityColors[$iss['priority']] ?> border-slate-200 bg-white">
                <option value="dusuk"   <?= $iss['priority']==='dusuk'?'selected':'' ?>>Düşük</option>
                <option value="normal"  <?= $iss['priority']==='normal'?'selected':'' ?>>Normal</option>
                <option value="yuksek"  <?= $iss['priority']==='yuksek'?'selected':'' ?>>Yüksek</option>
                <option value="kritik"  <?= $iss['priority']==='kritik'?'selected':'' ?>>Kritik</option>
            </select>
            <select onchange="updateIssueStatus(<?= $iss['id'] ?>, this.value)" onclick="event.stopPropagation()"
                class="inline-select text-xs border rounded px-1.5 py-0.5 cursor-pointer
                <?= $statusColors[$iss['status']] ?>">
                <option value="beklemede" <?= $iss['status']==='beklemede'?'selected':'' ?>>Beklemede</option>
                <option value="cozuluyor" <?= $iss['status']==='cozuluyor'?'selected':'' ?>>Çözülüyor</option>
                <option value="cozuldu"   <?= $iss['status']==='cozuldu'?'selected':'' ?>>Çözüldü</option>
            </select>
            <button onclick="event.stopPropagation();openIssueModal('edit',<?= $iss['id'] ?>)"
                class="p-1 text-slate-300 hover:text-brand-500 rounded transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </button>
            <button onclick="event.stopPropagation();deleteIssue(<?= $iss['id'] ?>,'<?= addslashes(htmlspecialchars($iss['title'])) ?>')"
                class="p-1 text-slate-300 hover:text-red-500 rounded transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Detay satırı (açılır) -->
    <div id="issue-detail-<?= $iss['id'] ?>" class="hidden border-t <?= $border ?> bg-white/60">
        <div class="grid grid-cols-1 <?= $hasMetric ? 'lg:grid-cols-2' : '' ?> divide-y lg:divide-y-0 lg:divide-x divide-slate-100">

            <!-- Sol: Açıklama + Ekler -->
            <div class="px-4 py-3">
                <?php if ($iss['description']): ?>
                <p class="text-xs text-slate-600 whitespace-pre-wrap mb-3"><?= nl2br(htmlspecialchars($iss['description'])) ?></p>
                <?php endif; ?>
                <div id="issue-attach-<?= $iss['id'] ?>" class="text-xs text-slate-400"><em>Ekler yükleniyor...</em></div>
                <?php if ($isSeoTeam): ?>
                <div class="flex gap-2 mt-3">
                    <button onclick="showIssueUpload(<?= $iss['id'] ?>,'file')"
                        class="text-xs px-2 py-1 rounded border border-slate-200 text-slate-500 hover:border-brand-300 transition-colors">
                        📎 Dosya Ekle
                    </button>
                    <button onclick="showIssueUpload(<?= $iss['id'] ?>,'link')"
                        class="text-xs px-2 py-1 rounded border border-slate-200 text-slate-500 hover:border-brand-300 transition-colors">
                        🔗 Link Ekle
                    </button>
                </div>
                <div id="issue-upload-<?= $iss['id'] ?>" class="hidden mt-2"></div>
                <?php endif; ?>
            </div>

            <?php if ($hasMetric): ?>
            <!-- Sağ: İlerleme geçmişi -->
            <div class="px-4 py-3">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-semibold text-slate-500 uppercase tracking-wide">İlerleme Geçmişi</span>
                    <?php if ($isSeoTeam): ?>
                    <button onclick="openProgressModal(<?= $iss['id'] ?>, '<?= addslashes(htmlspecialchars($iss['resolved_label'] ?? $iss['metric_label'])) ?>', <?= $iss['metric_value'] ?>)"
                        class="inline-flex items-center gap-1 text-xs px-2 py-1 bg-brand-50 text-brand-600 rounded-lg hover:bg-brand-100 transition-colors">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        Güncelle
                    </button>
                    <?php endif; ?>
                </div>
                <!-- Geçmiş listesi -->
                <div id="issue-progress-<?= $iss['id'] ?>" class="space-y-1.5 max-h-44 overflow-y-auto">
                    <em class="text-xs text-slate-300">Yükleniyor...</em>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Create/Edit Issue Modal -->
<div id="issueModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('issueModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 id="issueModalTitle" class="text-base font-semibold text-slate-900">Sorun Ekle</h3>
                <button onclick="closeModal('issueModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="issueForm" class="space-y-3" onsubmit="submitIssue(event)">
                <input type="hidden" id="issueId" value="">

                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Başlık *</label>
                    <input type="text" id="issueTitle" required
                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-400">
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Açıklama</label>
                    <textarea id="issueDescription" rows="3"
                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-400 resize-none"></textarea>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Durum</label>
                        <select id="issueStatus" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-red-400">
                            <option value="beklemede">Beklemede</option>
                            <option value="cozuluyor">Çözülüyor</option>
                            <option value="cozuldu">Çözüldü</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Öncelik</label>
                        <select id="issuePriority" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-red-400">
                            <option value="dusuk">Düşük</option>
                            <option value="normal">Normal</option>
                            <option value="yuksek">Yüksek</option>
                            <option value="kritik">Kritik</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Kategori</label>
                        <select id="issueCategory" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-red-400">
                            <option value="">— Kategori —</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Hedef Sayfa</label>
                        <select id="issueTargetPage" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-red-400">
                            <option value="">— Site Geneli —</option>
                            <?php foreach ($targetPages as $tp): ?>
                            <option value="<?= $tp['id'] ?>"><?= htmlspecialchars($tp['keyword'] ?: $tp['url']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Atanan Kişi</label>
                    <select id="issueAssignee" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-red-400">
                        <option value="">— Atanmadı —</option>
                        <?php foreach ($assignableUsers as $u): ?>
                        <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Metrik Alanları -->
                <div class="border-t border-slate-100 pt-3">
                    <div class="flex items-center justify-between mb-2">
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Ölçüm & İlerleme</p>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <span class="text-xs text-slate-500">Proje özetinde göster</span>
                            <div class="relative">
                                <input type="checkbox" id="issueShowOnProject" class="sr-only peer">
                                <div class="w-8 h-4 bg-slate-200 rounded-full peer peer-checked:bg-brand-500 transition-colors"></div>
                                <div class="absolute top-0.5 left-0.5 w-3 h-3 bg-white rounded-full shadow transition-transform peer-checked:translate-x-4"></div>
                            </div>
                        </label>
                    </div>
                    <div class="grid grid-cols-2 gap-3 mb-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Tespit Parametresi</label>
                            <input type="text" id="issueMetricLabel" placeholder="ör: kırık bağlantı tespiti"
                                class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Tespit Değeri</label>
                            <input type="number" id="issueMetricValue" min="0" placeholder="ör: 2500"
                                class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-400">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3 mb-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Çözüm Parametresi</label>
                            <input type="text" id="issueResolvedLabel" placeholder="ör: bağlantı temizlendi"
                                class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Çözülen Miktar</label>
                            <input type="number" id="issueResolvedValue" min="0" placeholder="ör: 350"
                                class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-400">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Etkilenen Sayfa Sayısı</label>
                        <input type="number" id="issueAffectedPages" min="0" placeholder="ör: 2500"
                            class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-400">
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" onclick="closeModal('issueModal')"
                        class="px-3 py-2 text-xs font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">
                        İptal
                    </button>
                    <button type="submit"
                        class="px-4 py-2 text-xs font-medium text-white bg-red-600 rounded-lg hover:bg-red-700 transition-colors">
                        Kaydet
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// ─── Sorun (Issue) yönetimi ───────────────────────────────────────
let _issueMode = 'create';
let _editIssueId = null;

function openIssueModal(mode, id) {
    _issueMode = mode;
    _editIssueId = id || null;
    document.getElementById('issueModalTitle').textContent = mode === 'edit' ? 'Sorunu Düzenle' : 'Sorun Ekle';
    document.getElementById('issueForm').reset();
    document.getElementById('issueId').value = '';

    if (mode === 'edit' && id) {
        const row    = document.getElementById('issue-' + id);
        const title  = row.querySelector('.text-sm.font-medium')?.textContent.trim() || '';
        const desc   = row.querySelector('.whitespace-pre-wrap')?.textContent.trim() || '';
        const sel    = row.querySelector('select[onchange*="updateIssueStatus"]');
        const status = sel?.value || 'beklemede';

        document.getElementById('issueId').value           = id;
        document.getElementById('issueTitle').value        = title;
        document.getElementById('issueDescription').value  = desc;
        document.getElementById('issueStatus').value       = status;

        // Metrik alanları — data-* attribute'larından oku
        document.getElementById('issueMetricLabel').value    = row.dataset.metricLabel    || '';
        document.getElementById('issueMetricValue').value    = row.dataset.metricValue    || '';
        document.getElementById('issueAffectedPages').value  = row.dataset.affectedPages  || '';
        document.getElementById('issueResolvedLabel').value  = row.dataset.resolvedLabel  || '';
        document.getElementById('issueResolvedValue').value  = row.dataset.resolvedValue  || '';
        document.getElementById('issuePriority').value       = row.dataset.priority       || 'normal';
        document.getElementById('issueShowOnProject').checked  = row.dataset.showOnProject === '1';
        document.getElementById('issueCategory').value       = row.dataset.categoryId     || '';
        document.getElementById('issueTargetPage').value     = row.dataset.targetPageId   || '';
        document.getElementById('issueAssignee').value       = row.dataset.assigneeId     || '';
    }
    openModal('issueModal');
}

async function submitIssue(e) {
    e.preventDefault();
    const id   = document.getElementById('issueId').value;
    const data = {
        project_id:     <?= $projectId ?>,
        title:          document.getElementById('issueTitle').value,
        description:    document.getElementById('issueDescription').value,
        status:         document.getElementById('issueStatus').value,
        priority:       document.getElementById('issuePriority').value,
        category_id:    document.getElementById('issueCategory').value || null,
        target_page_id: document.getElementById('issueTargetPage').value || null,
        assignee_id:    document.getElementById('issueAssignee').value || null,
        metric_label:   document.getElementById('issueMetricLabel').value || null,
        metric_value:   document.getElementById('issueMetricValue').value !== '' ? parseInt(document.getElementById('issueMetricValue').value) : null,
        affected_pages: document.getElementById('issueAffectedPages').value !== '' ? parseInt(document.getElementById('issueAffectedPages').value) : null,
        resolved_label: document.getElementById('issueResolvedLabel').value || null,
        resolved_value: document.getElementById('issueResolvedValue').value !== '' ? parseInt(document.getElementById('issueResolvedValue').value) : null,
        show_on_project: document.getElementById('issueShowOnProject').checked ? 1 : 0,
    };
    try {
        if (_issueMode === 'edit' && id) {
            await apiRequest('api/issues.php?id=' + id, 'PUT', data);
            showToast('Sorun güncellendi');
        } else {
            await apiRequest('api/issues.php', 'POST', data);
            showToast('Sorun eklendi');
        }
        closeModal('issueModal');
        setTimeout(() => location.reload(), 400);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function updateIssuePriority(id, priority) {
    const priorityColors = {
        dusuk: 'text-slate-400', normal: 'text-blue-500',
        yuksek: 'text-orange-500', kritik: 'text-red-600 font-semibold'
    };
    try {
        await apiRequest('api/issues.php?id=' + id, 'PUT', { priority });
        // Dropdown rengini güncelle
        const row = document.getElementById('issue-' + id);
        const sel = row?.querySelector('select[onchange*="updateIssuePriority"]');
        if (sel) {
            Object.values(priorityColors).join(' ').split(' ').forEach(c => c && sel.classList.remove(c));
            (priorityColors[priority] || '').split(' ').forEach(c => c && sel.classList.add(c));
        }
        showToast('Öncelik güncellendi');
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function updateIssueStatus(id, status) {
    try {
        await apiRequest('api/issues.php?id=' + id, 'PUT', { status });
        // Satırı yeniden renklendir
        const row = document.getElementById('issue-' + id);
        const bgMap = { beklemede:'bg-red-50/40', cozuluyor:'bg-amber-50/40', cozuldu:'bg-emerald-50/30' };
        const borderMap = { beklemede:'border-red-200', cozuluyor:'border-amber-200', cozuldu:'border-emerald-200' };
        Object.values(bgMap).forEach(c => row.classList.remove(c));
        Object.values(borderMap).forEach(c => row.classList.remove(c));
        row.classList.add(bgMap[status], borderMap[status]);
        // Başlık üstü çizgi
        const titleEl = row.querySelector('.text-sm.font-medium');
        if (titleEl) {
            titleEl.classList.toggle('line-through', status === 'cozuldu');
            titleEl.classList.toggle('text-slate-400', status === 'cozuldu');
        }
        showToast('Durum güncellendi');
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function deleteIssue(id, title) {
    if (!confirm('"' + title + '" sorununu silmek istiyor musunuz?')) return;
    try {
        await apiRequest('api/issues.php?id=' + id, 'DELETE');
        document.getElementById('issue-' + id)?.remove();
        showToast('Sorun silindi');
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function toggleIssueDetail(id) {
    const detail = document.getElementById('issue-detail-' + id);
    if (!detail) return;
    const isHidden = detail.classList.contains('hidden');
    detail.classList.toggle('hidden', !isHidden);
    if (isHidden) { loadIssueAttachments(id); loadIssueProgress(id); }
}

async function loadIssueAttachments(id) {
    const container = document.getElementById('issue-attach-' + id);
    if (!container) return;
    try {
        const atts = await apiRequest('api/issue_attachments.php?issue_id=' + id, 'GET');
        if (!atts || atts.length === 0) {
            container.innerHTML = '<span class="text-xs text-slate-300">Ek yok</span>';
            return;
        }
        container.innerHTML = atts.map(a => {
            if (a.type === 'link') {
                return `<div class="flex items-center gap-1.5 mb-1">
                    <a href="${a.url}" target="_blank" class="text-xs text-brand-600 hover:underline">🔗 ${a.file_name || a.url}</a>
                    <button onclick="deleteIssueAttachment(${a.id},${id})" class="text-red-300 hover:text-red-500 text-xs">✕</button>
                </div>`;
            }
            return `<div class="flex items-center gap-1.5 mb-1">
                <a href="${a.file_path}" target="_blank" class="text-xs text-slate-600 hover:text-brand-600">📎 ${a.file_name}</a>
                <button onclick="deleteIssueAttachment(${a.id},${id})" class="text-red-300 hover:text-red-500 text-xs">✕</button>
            </div>`;
        }).join('');
    } catch {
        container.innerHTML = '';
    }
}

function showIssueUpload(id, type) {
    const container = document.getElementById('issue-upload-' + id);
    if (!container) return;
    container.classList.remove('hidden');
    if (type === 'link') {
        container.innerHTML = `<div class="flex gap-2">
            <input id="iu-url-${id}" type="url" placeholder="https://..." class="flex-1 px-2 py-1 border rounded text-xs focus:outline-none">
            <input id="iu-name-${id}" type="text" placeholder="Başlık (opsiyonel)" class="w-32 px-2 py-1 border rounded text-xs focus:outline-none">
            <button onclick="uploadIssueLink(${id})" class="px-2 py-1 bg-brand-600 text-white rounded text-xs">Ekle</button>
        </div>`;
    } else {
        container.innerHTML = `<div class="flex gap-2">
            <input id="iu-file-${id}" type="file" class="flex-1 text-xs">
            <button onclick="uploadIssueFile(${id})" class="px-2 py-1 bg-brand-600 text-white rounded text-xs">Yükle</button>
        </div>`;
    }
}

async function uploadIssueLink(id) {
    const url  = document.getElementById('iu-url-' + id)?.value.trim();
    const name = document.getElementById('iu-name-' + id)?.value.trim();
    if (!url) { showToast('URL gerekli', 'error'); return; }
    try {
        await apiRequest('api/issue_attachments.php?issue_id=' + id, 'POST', { issue_id: id, type: 'link', url, name: name||url });
        showToast('Link eklendi');
        document.getElementById('issue-upload-' + id).classList.add('hidden');
        loadIssueAttachments(id);
    } catch(err) { showToast(err.message,'error'); }
}

async function uploadIssueFile(id) {
    const fileInput = document.getElementById('iu-file-' + id);
    if (!fileInput?.files[0]) { showToast('Dosya seçin', 'error'); return; }
    const fd = new FormData();
    fd.append('issue_id', id);
    fd.append('type', 'file');
    fd.append('file', fileInput.files[0]);
    try {
        const res = await fetch('api/issue_attachments.php', { method:'POST', body:fd });
        const data = await res.json();
        if (data.error) throw new Error(data.error);
        showToast('Dosya yüklendi');
        document.getElementById('issue-upload-' + id).classList.add('hidden');
        loadIssueAttachments(id);
    } catch(err) { showToast(err.message,'error'); }
}

async function deleteIssueAttachment(attId, issueId) {
    if (!confirm('Bu eki silmek istiyor musunuz?')) return;
    try {
        await apiRequest('api/issue_attachments.php?id=' + attId, 'DELETE');
        loadIssueAttachments(issueId);
    } catch(err) { showToast(err.message,'error'); }
}

// ─── Issue İlerleme Geçmişi ──────────────────────────────────────
let _progressIssueId   = null;
let _progressMetricMax = 0;
let _progressLabel     = '';

function openProgressModal(issueId, label, metricMax) {
    _progressIssueId   = issueId;
    _progressMetricMax = metricMax;
    _progressLabel     = label;
    document.getElementById('progressIssueId').value     = issueId;
    document.getElementById('progressResolvedLabel').value = label || '';
    document.getElementById('progressResolvedValue').value = '';
    document.getElementById('progressNote').value          = '';
    document.getElementById('progressDate').value          = new Date().toISOString().slice(0,10);
    document.getElementById('progressMaxHint').textContent = metricMax ? 'Maks: ' + Number(metricMax).toLocaleString() : '';
    openModal('progressModal');
}

async function submitProgress(e) {
    e.preventDefault();
    const data = {
        action:          'add_progress',
        issue_id:        _progressIssueId,
        resolved_value:  parseInt(document.getElementById('progressResolvedValue').value) || 0,
        resolved_label:  document.getElementById('progressResolvedLabel').value || null,
        note:            document.getElementById('progressNote').value || null,
        recorded_at:     document.getElementById('progressDate').value,
    };
    try {
        await apiRequest('api/issues.php', 'POST', data);
        showToast('İlerleme kaydedildi');
        closeModal('progressModal');
        loadIssueProgress(_progressIssueId);
        // Progress bar'ı güncelle
        setTimeout(() => location.reload(), 600);
    } catch(err) { showToast(err.message, 'error'); }
}

async function loadIssueProgress(issueId) {
    const container = document.getElementById('issue-progress-' + issueId);
    if (!container) return;
    try {
        const rows = await apiRequest('api/issues.php?progress=1&issue_id=' + issueId, 'GET');
        if (!rows || rows.length === 0) {
            container.innerHTML = '<span class="text-xs text-slate-300">Henüz ilerleme kaydı yok</span>';
            return;
        }
        const issueEl  = document.getElementById('issue-' + issueId);
        const metricMax = parseInt(issueEl?.dataset.metricValue || 0);
        container.innerHTML = rows.map(r => {
            const pct = metricMax > 0 ? Math.min(100, Math.round(r.resolved_value / metricMax * 100)) : null;
            const barColor = pct === null ? 'bg-slate-300' : (pct >= 100 ? 'bg-emerald-500' : pct > 50 ? 'bg-amber-400' : 'bg-red-400');
            return `<div class="flex items-start gap-2 group">
                <div class="flex-shrink-0 w-1.5 h-1.5 rounded-full bg-brand-400 mt-1.5"></div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-xs font-semibold text-slate-700">${Number(r.resolved_value).toLocaleString()} ${r.resolved_label || ''}</span>
                        ${pct !== null ? `<div class="flex items-center gap-1.5"><div class="w-16 h-1.5 rounded-full bg-slate-200 overflow-hidden"><div class="h-full rounded-full ${barColor}" style="width:${pct}%"></div></div><span class="text-xs text-slate-400">%${pct}</span></div>` : ''}
                        <span class="text-xs text-slate-300 ml-auto">${r.recorded_at} · ${r.user_name || '—'}</span>
                        <button onclick="deleteIssueProgress(${r.id}, ${issueId})" class="opacity-0 group-hover:opacity-100 text-slate-300 hover:text-red-400 transition-opacity">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    ${r.note ? `<p class="text-xs text-slate-400 mt-0.5">${r.note}</p>` : ''}
                </div>
            </div>`;
        }).join('');
    } catch(err) {
        const container = document.getElementById('issue-progress-' + issueId);
        if(container) container.innerHTML = '<span class="text-xs text-red-400">Yüklenemedi</span>';
    }
}

async function deleteIssueProgress(progressId, issueId) {
    if (!confirm('Bu ilerleme kaydını silmek istiyor musunuz?')) return;
    try {
        await apiRequest('api/issues.php?progress_id=' + progressId, 'DELETE');
        showToast('Silindi');
        loadIssueProgress(issueId);
    } catch(err) { showToast(err.message, 'error'); }
}

</script>

<?php endif; // issues tab ?>


<!-- İlerleme Güncelleme Modalı -->
<?php if ($isSeoTeam): ?>
<div id="progressModal" class="fixed inset-0 z-[60] hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('progressModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-sm p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-semibold text-slate-900">İlerleme Kaydet</h3>
                <button onclick="closeModal('progressModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form onsubmit="submitProgress(event)" class="space-y-3">
                <input type="hidden" id="progressIssueId">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Çözülen Miktar *</label>
                        <input type="number" id="progressResolvedValue" required min="0"
                            class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
                            placeholder="ör: 350">
                        <p id="progressMaxHint" class="text-xs text-slate-400 mt-0.5"></p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Parametre</label>
                        <input type="text" id="progressResolvedLabel"
                            class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
                            placeholder="ör: bağlantı temizlendi">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Tarih</label>
                    <input type="date" id="progressDate"
                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Not <span class="text-slate-400">(isteğe bağlı)</span></label>
                    <input type="text" id="progressNote"
                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500"
                        placeholder="ör: 1. ay temizleme tamamlandı">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeModal('progressModal')" class="px-3 py-2 text-xs font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                    <button type="submit" class="px-4 py-2 text-xs font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>



<!-- Edit Project Modal -->
<?php if ($user['role'] === 'admin'): ?>
<div id="editProjectModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editProjectModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Projeyi Düzenle</h3>
                <button onclick="closeModal('editProjectModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="editProjectForm" onsubmit="submitEditProject(event)" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Proje Adı</label>
                    <input type="text" name="name" id="editProjectName" required value="<?= htmlspecialchars($project['name']) ?>" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Açıklama</label>
                    <textarea name="description" id="editProjectDesc" rows="3" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent resize-none"><?= htmlspecialchars($project['description'] ?? '') ?></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Web Sitesi</label>
                    <input type="url" id="editProjectWebsite" value="<?= htmlspecialchars($project['website'] ?? '') ?>"
                        class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent"
                        placeholder="https://example.com">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Müşteri</label>
                    <select name="company_id" id="editProjectClient" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        <option value="">Firma seçin</option>
                        <?php
                        $allCompanies = $pdo->query("SELECT id, name FROM companies ORDER BY name")->fetchAll();
                        foreach ($allCompanies as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $project['company_id'] == $c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($isAdmin): ?>
                <div class="border-t border-slate-100 pt-4">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <p class="text-sm font-medium text-slate-700">Google Search Console</p>
                            <p class="text-xs text-slate-400 mt-0.5">Organik büyüme takibini aktive et</p>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="editGscEnabled" class="sr-only peer" <?= $project['gsc_enabled'] ? 'checked' : '' ?>>
                            <div class="w-10 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-5 peer-checked:bg-brand-600 after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all"></div>
                        </label>
                    </div>
                    <div id="gscSiteUrlField" class="<?= $project['gsc_enabled'] ? '' : 'hidden' ?>">
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">GSC Site URL</label>
                        <input type="url" id="editGscSiteUrl" value="<?= htmlspecialchars($project['gsc_site_url'] ?? '') ?>"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
                            placeholder="https://example.com/">
                        <p class="text-xs text-slate-400 mt-1">GSC'de kayıtlı site URL'sini tam olarak girin</p>
                    </div>
                </div>
                <?php endif; ?>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editProjectModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.getElementById('editGscEnabled')?.addEventListener('change', function() {
    document.getElementById('gscSiteUrlField').classList.toggle('hidden', !this.checked);
});
</script>
<?php endif; ?>

<!-- Create Task Modal -->
<div id="createTaskModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createTaskModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Yeni Görev</h3>
                <button onclick="closeModal('createTaskModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="createTaskForm" onsubmit="submitCreateTask(event)" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Görev Başlığı</label>
                    <input type="text" name="title" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Açıklama</label>
                    <textarea name="description" rows="3" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent resize-none"></textarea>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Kategori</label>
                        <select name="category_id" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Kategori seçin</option>
                            <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Öncelik</label>
                        <select name="priority" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="orta">Orta</option>
                            <option value="acil">Acil</option>
                            <option value="düşük">Düşük</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Durum</label>
                        <select name="status" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="beklemede">Beklemede</option>
                            <option value="ilerliyor">İlerliyor</option>
                            <option value="durduruldu">Durduruldu</option>
                            <option value="iptal edildi">İptal Edildi</option>
                            <option value="tamamlandı">Tamamlandı</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Bitiş Tarihi</label>
                        <input type="date" name="due_date" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Milestone</label>
                        <select name="milestone_id" id="createMilestoneId" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Milestone seçin</option>
                            <?php foreach (array_reverse($milestones) as $ms): ?>
                            <option value="<?= $ms['id'] ?>"><?= htmlspecialchars($ms['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">
                            Ay
                            <?php if ($project['contract_start_date']): ?>
                            <span class="text-xs text-slate-400 font-normal" id="autoMonthHint"></span>
                            <?php endif; ?>
                        </label>
                        <input type="number" name="work_month" id="createWorkMonth" min="1" max="60"
                               class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Otomatik">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Atanan Kişi</label>
                        <select name="assignee_id" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Kişi seçin</option>
                            <?php
$seoGroup     = array_filter($users, fn($u) => in_array($u['role'], ['admin','staff']));
$companyGroup = array_filter($users, fn($u) => in_array($u['role'], ['company_owner','company_member']));
$roleLabelsA  = ['admin'=>'Yönetici','staff'=>'SEO Personeli','company_owner'=>'Firma Yetkilisi','company_member'=>'Firma Personeli'];
?>
<?php if (!empty($seoGroup)): ?>
<optgroup label="── SEO Ekibi ──">
<?php foreach ($seoGroup as $u): ?>
<option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?> — <?= $roleLabelsA[$u['role']] ?? '' ?></option>
<?php endforeach; ?>
</optgroup>
<?php endif; ?>
<?php if (!empty($companyGroup)): ?>
<optgroup label="── Firma ──">
<?php foreach ($companyGroup as $u): ?>
<option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?><?= $u['title'] ? ' ('.$u['title'].')' : '' ?></option>
<?php endforeach; ?>
</optgroup>
<?php endif; ?>                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Kapsam</label>
                        <select name="target_page_id" id="createTargetPageId" data-choices class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Site Geneli</option>
                            <?php foreach ($targetPages as $tp):
                                $tpSlug = parse_url($tp['url'], PHP_URL_PATH) ?: $tp['url'];
                            ?>
                            <option value="<?= $tp['id'] ?>"><?= htmlspecialchars($tpSlug) ?> (<?= htmlspecialchars($tp['keyword']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('createTaskModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Task Modal -->
<div id="editTaskModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editTaskModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Görevi Düzenle</h3>
                <button onclick="closeModal('editTaskModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="editTaskForm" onsubmit="submitEditTask(event)" class="space-y-4">
                <input type="hidden" name="id" id="editTaskId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Görev Başlığı</label>
                    <input type="text" name="title" id="editTitle" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Açıklama</label>
                    <textarea name="description" id="editDescription" rows="3" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent resize-none"></textarea>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Kategori</label>
                        <select name="category_id" id="editCategory" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Kategori seçin</option>
                            <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Öncelik</label>
                        <select name="priority" id="editPriority" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="orta">Orta</option>
                            <option value="acil">Acil</option>
                            <option value="düşük">Düşük</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Durum</label>
                        <select name="status" id="editStatus" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="beklemede">Beklemede</option>
                            <option value="ilerliyor">İlerliyor</option>
                            <option value="durduruldu">Durduruldu</option>
                            <option value="iptal edildi">İptal Edildi</option>
                            <option value="tamamlandı">Tamamlandı</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Hedeflenen Tarih</label>
                        <input type="date" name="due_date" id="editDueDate" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Tamamlanma Tarihi <span class="text-slate-400 font-normal text-xs">(otomatik veya manuel)</span></label>
                        <input type="date" name="completed_at" id="editCompletedAt" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Gerçekleşen Süre <span class="text-slate-400 font-normal text-xs">(dakika)</span></label>
                        <div class="relative">
                            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0"/></svg>
                            <input type="number" min="1" name="duration_minutes" id="editDurationMinutes" placeholder="ör: 45" class="w-full pl-9 pr-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Milestone</label>
                        <select name="milestone_id" id="editMilestoneId" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Milestone seçin</option>
                            <?php foreach (array_reverse($milestones) as $ms): ?>
                            <option value="<?= $ms['id'] ?>"><?= htmlspecialchars($ms['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ay</label>
                        <input type="number" id="editWorkMonth" name="work_month" min="1" max="60"
                               class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="—">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Atanan Kişi</label>
                        <select name="assignee_id" id="editAssignee" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Kişi seçin</option>
                            <?php
$seoGroup     = array_filter($users, fn($u) => in_array($u['role'], ['admin','staff']));
$companyGroup = array_filter($users, fn($u) => in_array($u['role'], ['company_owner','company_member']));
$roleLabelsA  = ['admin'=>'Yönetici','staff'=>'SEO Personeli','company_owner'=>'Firma Yetkilisi','company_member'=>'Firma Personeli'];
?>
<?php if (!empty($seoGroup)): ?>
<optgroup label="── SEO Ekibi ──">
<?php foreach ($seoGroup as $u): ?>
<option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?> — <?= $roleLabelsA[$u['role']] ?? '' ?></option>
<?php endforeach; ?>
</optgroup>
<?php endif; ?>
<?php if (!empty($companyGroup)): ?>
<optgroup label="── Firma ──">
<?php foreach ($companyGroup as $u): ?>
<option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?><?= $u['title'] ? ' ('.$u['title'].')' : '' ?></option>
<?php endforeach; ?>
</optgroup>
<?php endif; ?>                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Kapsam</label>
                        <select name="target_page_id" id="editTargetPage" data-choices class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Site Geneli</option>
                            <?php foreach ($targetPages as $tp):
                                $tpSlug = parse_url($tp['url'], PHP_URL_PATH) ?: $tp['url'];
                            ?>
                            <option value="<?= $tp['id'] ?>"><?= htmlspecialchars($tpSlug) ?> (<?= htmlspecialchars($tp['keyword']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editTaskModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Attach File Modal -->
<div id="attachFileModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('attachFileModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Dosya Ekle</h3>
                <button onclick="closeModal('attachFileModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="attachFileForm" onsubmit="submitAttachFile(event)" enctype="multipart/form-data" class="space-y-4">
                <input type="hidden" name="task_id" id="attachFileTaskId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Dosya Seçin</label>
                    <div class="relative">
                        <input type="file" name="file" id="attachFileInput" required accept=".pdf,.png,.jpg,.jpeg,.gif,.webp,.xlsx,.xls,.csv,.doc,.docx,.zip,.txt" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 file:mr-3 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-medium file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100">
                    </div>
                    <p class="text-xs text-slate-400 mt-1">PDF, resim, Excel, Word, ZIP (max 10MB)</p>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('attachFileModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" id="attachFileBtn" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Yükle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Attach Link Modal -->
<div id="attachLinkModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('attachLinkModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Link Ekle</h3>
                <button onclick="closeModal('attachLinkModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="attachLinkForm" onsubmit="submitAttachLink(event)" class="space-y-4">
                <input type="hidden" name="task_id" id="attachLinkTaskId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">URL</label>
                    <input type="url" name="url" id="attachLinkUrl" required placeholder="https://..." class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlık (opsiyonel)</label>
                    <input type="text" name="file_name" id="attachLinkName" placeholder="Link başlığı" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('attachLinkModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Ekle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Create Target Page Modal -->
<?php if ($user['role'] === 'admin'): ?>
<div id="createTargetPageModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createTargetPageModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Yeni Hedef Sayfa</h3>
                <button onclick="closeModal('createTargetPageModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="createTargetPageForm" onsubmit="submitCreateTargetPage(event)" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Hedef Sayfa URL</label>
                    <input type="url" name="url" required placeholder="https://www.site.com/hedef-sayfa/" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Birincil Anahtar Kelime</label>
                    <input type="text" name="keyword" required placeholder="örn: spor ayakkabı" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Grup</label>
                    <select name="group_id" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        <option value="">Grupsuz</option>
                        <?php foreach ($tpGroups as $g): ?>
                        <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('createTargetPageModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Ekle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Target Page Modal -->
<div id="editTargetPageModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editTargetPageModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Hedef Sayfayı Düzenle</h3>
                <button onclick="closeModal('editTargetPageModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="editTargetPageForm" onsubmit="submitEditTargetPage(event)" class="space-y-4">
                <input type="hidden" name="id" id="editTargetPageId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Hedef Sayfa URL</label>
                    <input type="url" name="url" id="editTargetPageUrl" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Birincil Anahtar Kelime</label>
                    <input type="text" name="keyword" id="editTargetPageKeyword" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Grup</label>
                    <select name="group_id" id="editTargetPageGroup" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        <option value="">Grupsuz</option>
                        <?php foreach ($tpGroups as $g): ?>
                        <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editTargetPageModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Create Group Modal -->
<div id="createGroupModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createGroupModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Yeni Grup</h3>
                <button onclick="closeModal('createGroupModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="createGroupForm" onsubmit="submitCreateGroup(event)" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Grup Adı</label>
                    <input type="text" name="name" required placeholder="örn: Kategoriler, Hizmetler, Ürünler" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('createGroupModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Group Modal -->
<div id="editGroupModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editGroupModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Grubu Düzenle</h3>
                <button onclick="closeModal('editGroupModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="editGroupForm" onsubmit="submitEditGroup(event)" class="space-y-4">
                <input type="hidden" name="id" id="editGroupId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Grup Adı</label>
                    <input type="text" name="name" id="editGroupName" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editGroupModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
const projectId = <?= $projectId ?>;

const statusClassMap = {
    'beklemede': 'bg-slate-100 text-slate-700',
    'ilerliyor': 'bg-blue-100 text-blue-700',
    'durduruldu': 'bg-orange-100 text-orange-700',
    'iptal edildi': 'bg-red-100 text-red-700',
    'tamamlandı': 'bg-emerald-100 text-emerald-700'
};
const priorityClassMap = {
    'acil': 'bg-red-50 text-red-700',
    'orta': 'bg-amber-50 text-amber-700',
    'düşük': 'bg-green-50 text-green-700'
};

document.addEventListener('DOMContentLoaded', function() {
    function initAllTaskSortables() {
        const seen = new Set();
        // Hem class-based hem id-based seç
        const candidates = [
            ...Array.from(document.querySelectorAll('tbody.task-list-body, tbody.no-ms-sortable')),
            document.getElementById('taskList'),  // company_tasks fallback
        ].filter(Boolean);

        const allBodies = candidates.filter(el => {
            if (seen.has(el)) return false;
            seen.add(el);
            return true;
        });

        console.log('[Sortable] Found tbodies:', allBodies.length, allBodies.map(b => b.id || b.className));

        allBodies.forEach(function(tbody) {
            const s = new Sortable(tbody, {
                handle: '.handle',
                animation: 200,
                ghostClass: 'sortable-ghost',
                chosenClass: 'sortable-chosen',
                dragClass: 'sortable-drag',
                draggable: '.task-row',
                filter: '.task-detail',
                preventOnFilter: false,
                group: 'tasks',
                onEnd: async function(evt) {
                    const fromBody = evt.from;
                    const toBody   = evt.to;

                    if (fromBody !== toBody) {
                        const taskId  = parseInt(evt.item.dataset.id);
                        const toMsId  = toBody.dataset.milestoneId;
                        const newMsId = (toMsId && toMsId !== '0') ? parseInt(toMsId) : null;
                        const placeholder = toBody.querySelector('.ms-empty-placeholder');
                        if (placeholder) placeholder.style.display = 'none';
                        try {
                            await apiRequest('api/tasks.php?id=' + taskId, 'PUT', { milestone_id: newMsId });
                        } catch(err) {
                            showToast('Milestone güncellenemedi', 'error');
                        }
                    }

                    const bodies = fromBody === toBody ? [fromBody] : [fromBody, toBody];
                    const items  = [];
                    bodies.forEach(function(b) {
                        Array.from(b.querySelectorAll('.task-row')).forEach(function(el, i) {
                            items.push({ id: parseInt(el.dataset.id), order: i });
                        });
                    });
                    try {
                        await apiRequest('api/tasks.php', 'POST', { action: 'reorder', items });
                    } catch(err) {
                        showToast('Sıralama güncellenemedi', 'error');
                    }
                }
            });
            console.log('[Sortable] Initialized on:', tbody.id || tbody.className);
        });
    }

    initAllTaskSortables();

    // open_task parametresi varsa o görevi otomatik aç
    (function() {
        var params  = new URLSearchParams(window.location.search);
        var taskId  = params.get('open_task');
        if (!taskId) return;
        var row = document.querySelector('.task-row[data-id="' + taskId + '"]');
        if (!row) return;
        // Milestone kapalıysa önce aç
        var ms = row.closest('.milestone-block[data-ms-id]');
        if (ms) {
            var body = document.getElementById('ms-tasks-' + ms.dataset.msId);
            if (body && body.classList.contains('hidden')) toggleMilestone(parseInt(ms.dataset.msId));
        }
        // Göreve scroll ve detayı aç
        setTimeout(function() {
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
            var detailRow = document.getElementById('detail-' + taskId);
            if (detailRow && detailRow.classList.contains('hidden')) {
                detailRow.classList.remove('hidden');
                loadAttachments(parseInt(taskId));
                loadComments(parseInt(taskId));
            }
        }, 300);
    })();
});


function toggleTaskDetail(taskId, event) {
    // İnteraktif elementlere tıklandıysa toggle'ı engelle
    if (event.target.closest('button, select, a, input, textarea, label')) return;

    const detailRow = document.getElementById('detail-' + taskId);
    if (!detailRow) return;
    const isHidden = detailRow.classList.contains('hidden');

    document.querySelectorAll('.task-detail').forEach(el => {
        if (el.id !== 'detail-' + taskId) el.classList.add('hidden');
    });

    if (isHidden) {
        detailRow.classList.remove('hidden');
        loadAttachments(taskId);
        loadComments(taskId);
    } else {
        detailRow.classList.add('hidden');
    }
}

async function updateCategoryField(taskId, selectEl) {
    const value = selectEl.value;
    const opt   = selectEl.options[selectEl.selectedIndex];
    const color = opt ? opt.dataset.color : '';
    // Dot rengini güncelle
    const dot = selectEl.parentElement?.querySelector('span.rounded-full');
    const label = selectEl.parentElement?.querySelector('span.inline-flex');
    if (dot) dot.style.background = color || '#94a3b8';
    if (label) {
        const textNode = label.childNodes[1];
        if (textNode) textNode.textContent = opt ? opt.textContent : '—';
    }
    await updateTaskField(taskId, 'category_id', value, null);
}

async function updateTaskField(taskId, field, value, selectEl) {
    try {
        const data = {};
        data[field] = value;
        await apiRequest('api/tasks.php?id=' + taskId, 'PUT', data);
        showToast('Güncellendi');
        if (field === 'status' || field === 'category_id' || field === 'assignee_id') {
            setTimeout(() => location.reload(), 400);
            return;
        }
        if (selectEl) {
            selectEl.className = 'inline-select text-xs font-medium rounded-full px-2.5 py-1 border-0 cursor-pointer focus:ring-2 focus:ring-brand-500 ' +
                (field === 'status' ? (statusClassMap[value] || '') : (priorityClassMap[value] || ''));
        }
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function submitEditProject(e) {
    e.preventDefault();
    const gscEl      = document.getElementById('editGscEnabled');
    const gscUrlEl   = document.getElementById('editGscSiteUrl');
    const data = {
        name:        document.getElementById('editProjectName').value,
        description: document.getElementById('editProjectDesc').value,
        website:     document.getElementById('editProjectWebsite').value,
        company_id:  document.getElementById('editProjectClient').value,
    };
    if (gscEl)    data.gsc_enabled  = gscEl.checked ? 1 : 0;
    if (gscUrlEl) data.gsc_site_url = gscUrlEl.value.trim();
    try {
        await apiRequest('api/projects.php?id=' + projectId, 'PUT', data);
        showToast('Proje güncellendi');
        setTimeout(() => location.reload(), 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// Modal açılınca Ay alanını otomatik doldur
document.addEventListener('DOMContentLoaded', function() {
    const openBtn = document.querySelector('[onclick*="createTaskModal"]');
    if (openBtn) {
        openBtn.addEventListener('click', function() {
            const cs = <?= $project['contract_start_date'] ? '"' . $project['contract_start_date'] . '"' : 'null' ?>;
            if (!cs) return;
            const diffDays = Math.floor((new Date() - new Date(cs)) / 86400000);
            const autoM = Math.max(1, Math.floor(diffDays / 30) + 1);
            const inp = document.getElementById('createWorkMonth');
            if (inp && !inp.value) {
                inp.value = autoM;
                const hint = document.getElementById('autoMonthHint');
                if (hint) hint.textContent = '(otomatik)';
            }
        });
    }
});

function openCreateTask(milestoneId, targetPageId) {
    openModal('createTaskModal');
    const msel = document.getElementById('createMilestoneId');
    if (msel && milestoneId) msel.value = milestoneId;
    const tsel = document.getElementById('createTargetPageId');
    if (tsel) {
        tsel.value = targetPageId || '';
        // Seçili ise highlight
        if (targetPageId) {
            tsel.classList.add('ring-2', 'ring-brand-400');
            setTimeout(() => tsel.classList.remove('ring-2', 'ring-brand-400'), 2000);
        }
    }
}

async function submitCreateTask(e) {
    e.preventDefault();
    const f = e.target;
    const contractStartProject = <?= $project['contract_start_date'] ? '"' . $project['contract_start_date'] . '"' : 'null' ?>;
    function calcAutoMonth() {
        if (!contractStartProject) return null;
        const start = new Date(contractStartProject);
        const now = new Date();
        const diffDays = Math.floor((now - start) / (1000 * 60 * 60 * 24));
        return Math.max(1, Math.floor(diffDays / 30) + 1);
    }
    const monthInput = document.getElementById('createWorkMonth');
    const workMonth = (monthInput && monthInput.value) ? parseInt(monthInput.value) : calcAutoMonth();
    const data = {
        title: f.title.value,
        description: f.description.value,
        project_id: projectId,
        category_id: f.category_id.value || null,
        priority: f.priority.value,
        status: f.status.value,
        due_date: f.due_date.value || null,
        assignee_id: f.assignee_id.value || null,
        target_page_id: f.target_page_id.value || null,
        work_month: workMonth,
        milestone_id: document.getElementById('createMilestoneId')?.value || null,
    };
    try {
        await apiRequest('api/tasks.php', 'POST', data);
        showToast('Görev oluşturuldu');
        setTimeout(() => location.reload(), 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function editTask(task) {
    document.getElementById('editTaskId').value = task.id;
    document.getElementById('editTitle').value = task.title;
    document.getElementById('editDescription').value = task.description || '';
    document.getElementById('editCategory').value = task.category_id || '';
    document.getElementById('editPriority').value = task.priority;
    document.getElementById('editStatus').value = task.status;
    document.getElementById('editDueDate').value = task.due_date ? task.due_date.split('T')[0] : '';
    const editCompAt = document.getElementById('editCompletedAt');
    if (editCompAt) editCompAt.value = task.completed_at ? task.completed_at.split('T')[0] : '';
    const editDur = document.getElementById('editDurationMinutes');
    if (editDur) editDur.value = task.duration_minutes || '';
    document.getElementById('editAssignee').value = task.assignee_id || '';
    document.getElementById('editTargetPage').value = task.target_page_id || '';
    const editWorkMonth = document.getElementById('editWorkMonth');
    if (editWorkMonth) editWorkMonth.value = task.work_month || '';
    const editMsId = document.getElementById('editMilestoneId');
    if (editMsId) editMsId.value = task.milestone_id || '';
    openModal('editTaskModal');
}

async function submitEditTask(e) {
    e.preventDefault();
    const f = e.target;
    const id = document.getElementById('editTaskId').value;
    const editWM = document.getElementById('editWorkMonth');
    const data = {
        title: f.title.value,
        description: f.description.value,
        category_id: f.category_id.value || null,
        priority: f.priority.value,
        status: f.status.value,
        due_date: f.due_date.value || null,
        completed_at: document.getElementById('editCompletedAt')?.value || null,
        assignee_id: f.assignee_id.value || null,
        target_page_id: f.target_page_id.value || null,
        work_month: editWM ? (editWM.value || null) : null,
        milestone_id: document.getElementById('editMilestoneId')?.value || null,
        duration_minutes: document.getElementById('editDurationMinutes')?.value || null,
    };
    try {
        await apiRequest('api/tasks.php?id=' + id, 'PUT', data);
        showToast('Görev güncellendi');
        setTimeout(() => location.reload(), 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function deleteTask(id) {
    try {
        await apiRequest('api/tasks.php?id=' + id, 'DELETE');
        showToast('Görev silindi');
        setTimeout(() => location.reload(), 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function cloneTask(id) {
    try {
        await apiRequest('api/tasks.php', 'POST', { action: 'clone', task_id: id });
        showToast('Görev klonlandı');
        setTimeout(() => location.reload(), 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// --- Attachments ---
// ── Son Kontrol ────────────────────────────────────────────────────────────
// ── Açıklama düzenleme ──────────────────────────────────────────────────────
function toggleDescEdit(taskId) {
    const view = document.getElementById('desc-view-' + taskId);
    const edit = document.getElementById('desc-edit-' + taskId);
    if (!view || !edit) return;
    const isHidden = edit.classList.contains('hidden');
    view.classList.toggle('hidden', isHidden);
    edit.classList.toggle('hidden', !isHidden);
    if (isHidden) {
        const ta = document.getElementById('desc-textarea-' + taskId);
        if (ta) { ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length); }
    }
}

async function saveDescription(taskId) {
    const ta = document.getElementById('desc-textarea-' + taskId);
    if (!ta) return;
    const val = ta.value;
    try {
        await apiRequest('api/tasks.php?id=' + taskId, 'PUT', { description: val });
        const view = document.getElementById('desc-view-' + taskId);
        if (view) {
            view.innerHTML = val
                ? val.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/\n/g,'<br>')
                : '<span class="text-slate-400 italic">Açıklama eklenmemiş</span>';
        }
        toggleDescEdit(taskId);
        showToast('Açıklama güncellendi');
    } catch(e) { showToast(e.message || 'Kaydedilemedi', 'error'); }
}

async function toggleSeoApproved(taskId, btn) {
    const current = btn.getAttribute('data-approved') === '1';
    const newVal  = current ? 0 : 1;
    try {
        await apiRequest('api/tasks.php?id=' + taskId, 'PUT', { seo_approved: newVal });
        btn.setAttribute('data-approved', newVal ? '1' : '0');
        btn.title = newVal ? 'Onaylandı — kaldırmak için tıkla' : 'Son kontrolü onayla';
        if (newVal) {
            btn.className = 'w-6 h-6 rounded flex items-center justify-center mx-auto transition-all bg-emerald-500 text-white hover:bg-emerald-600';
        } else {
            btn.className = 'w-6 h-6 rounded flex items-center justify-center mx-auto transition-all border-2 border-slate-300 text-transparent hover:border-emerald-400';
        }
        showToast(newVal ? 'Son kontrol onaylandı ✓' : 'Onay kaldırıldı');
    } catch(e) { showToast(e.message, 'error'); }
}

// ── Yorumlar ────────────────────────────────────────────────────────────────
const __commentFiles = {}; // taskId → FileList

document.addEventListener('change', function(e) {
    if (!e.target.classList.contains('comment-file-input')) return;
    const taskId  = e.target.getAttribute('data-task-id');
    const files   = Array.from(e.target.files);
    __commentFiles[taskId] = (__commentFiles[taskId] || []).concat(files);
    renderFileChips(taskId);
});

function renderFileChips(taskId) {
    const container = document.getElementById('comment-files-' + taskId);
    if (!container) return;
    const files = __commentFiles[taskId] || [];
    container.innerHTML = files.map((f, i) => `
        <span class="inline-flex items-center gap-1 text-xs bg-slate-100 text-slate-600 px-2 py-0.5 rounded-full">
            ${escHtml(f.name.length > 16 ? f.name.slice(0,14)+'…' : f.name)}
            <button type="button" onclick="removeCommentFile(${taskId}, ${i})" class="text-slate-400 hover:text-red-500 ml-0.5">×</button>
        </span>`).join('');
}

function removeCommentFile(taskId, idx) {
    __commentFiles[taskId] = (__commentFiles[taskId] || []).filter((_, i) => i !== idx);
    renderFileChips(taskId);
}

async function loadComments(taskId) {
    const container = document.getElementById('comments-' + taskId);
    if (!container) return;
    try {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const res  = await fetch('api/task_comments.php?task_id=' + taskId, { headers: { 'X-CSRF-Token': csrf } });
        const comments = await res.json();

        // Görüldü olarak işaretle
        fetch('api/task_comments.php', {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ task_id: taskId })
        }).then(() => {
            // Badge'i hemen gizle
            const badge = document.getElementById('unread-badge-' + taskId);
            if (badge) { badge.classList.add('hidden'); badge.classList.remove('inline-flex'); }
            // Milestone badge'ini güncelle
            updateMsBadgeForTask(taskId);
        });

        if (!Array.isArray(comments) || comments.length === 0) {
            container.innerHTML = '<p class="text-xs text-slate-400 italic">Henüz yorum yok</p>';
            return;
        }
        container.innerHTML = comments.map(cm => renderComment(cm)).join('');
    } catch(e) {
        container.innerHTML = '<p class="text-xs text-red-400 italic">Yorumlar yüklenemedi</p>';
    }
}

function getInitials(name) {
    return (name || '?').split(' ').map(w => w[0]).join('').substring(0,2).toUpperCase();
}

function avatarColor(name) {
    const colors = [
        ['#3b82f6','#1d4ed8'], ['#8b5cf6','#6d28d9'], ['#ec4899','#be185d'],
        ['#f59e0b','#b45309'], ['#10b981','#047857'], ['#ef4444','#b91c1c'],
        ['#06b6d4','#0e7490'], ['#f97316','#c2410c'],
    ];
    let h = 0; for (let c of (name||'')) h = (h*31 + c.charCodeAt(0)) & 0xffff;
    const [bg, border] = colors[h % colors.length];
    return { bg, border };
}

function renderComment(cm, replyTarget) {
    const isSeo       = ['admin','staff'].includes(cm.user_role);
    const displayName = cm.user_display_name || cm.user_name || '?';
    const initials    = getInitials(displayName);
    const { bg, border } = avatarColor(displayName);

    const dt = new Date(cm.created_at.replace(' ','T'));
    const dateStr = dt.toLocaleDateString('tr-TR',{day:'2-digit',month:'2-digit',year:'numeric'})
                  + ' ' + dt.toLocaleTimeString('tr-TR',{hour:'2-digit',minute:'2-digit'});

    // Alıntı (yanıtla)
    let quoteHtml = '';
    if (cm.reply_to && cm.reply_to_body) {
        const quoteName = cm.reply_to_display_name || cm.reply_to_name || '';
        const quoteBody = cm.reply_to_body.length > 80 ? cm.reply_to_body.substring(0,80)+'…' : cm.reply_to_body;
        quoteHtml = `<div class="mb-2 px-2 py-1.5 rounded-lg border-l-2 ${isSeo ? 'border-white/40 bg-white/10' : 'border-brand-300 bg-brand-50'} text-xs">
            <span class="font-semibold ${isSeo ? 'text-white/80' : 'text-brand-600'}">${escHtml(quoteName)}</span>
            <p class="${isSeo ? 'text-white/70' : 'text-slate-500'} mt-0.5 leading-relaxed">${escHtml(quoteBody)}</p>
        </div>`;
    }

    // Ekler
    let attachHtml = '';
    if (cm.attachments && cm.attachments.length > 0) {
        attachHtml = '<div class="flex flex-wrap gap-1.5 mt-2">' + cm.attachments.map(att => {
            const mime = att.mime_type || '';
            const url  = att.file_path;
            if (mime.startsWith('image/')) {
                return `<a href="${escHtml(url)}" target="_blank" onclick="event.stopPropagation()">
                    <img src="${escHtml(url)}" class="max-h-36 max-w-[200px] rounded-xl object-cover cursor-zoom-in shadow-sm" loading="lazy">
                </a>`;
            } else if (mime.startsWith('video/')) {
                return `<video src="${escHtml(url)}" controls class="max-h-44 max-w-[280px] rounded-xl shadow-sm" preload="metadata" onclick="event.stopPropagation()"></video>`;
            } else {
                return `<a href="${escHtml(url)}" target="_blank" onclick="event.stopPropagation()"
                    class="inline-flex items-center gap-1.5 text-xs px-2.5 py-1.5 rounded-lg font-medium ${isSeo ? 'bg-white/15 text-white hover:bg-white/25' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'} transition-colors">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    ${escHtml(att.file_name)}
                </a>`;
            }
        }).join('') + '</div>';
    }

    const canDelete = <?= json_encode($isSeoTeam) ?> || <?= json_encode((int)($_SESSION['user_id'] ?? 0)) ?> == cm.user_id;

    // SEO: sağda mavi, Müşteri: solda beyaz/gri
    if (isSeo) {
        return `<div class="flex flex-col items-end gap-0.5 group">
            <div class="flex items-end gap-2 flex-row-reverse max-w-[82%]">
                <div class="w-7 h-7 rounded-full flex-shrink-0 flex items-center justify-center text-white text-xs font-bold shadow-sm" style="background:${bg};border:2px solid ${border}">
                    ${initials}
                </div>
                <div class="flex flex-col items-end gap-1">
                    <div class="flex items-center gap-2 flex-row-reverse">
                        <span class="text-xs font-semibold text-brand-600">${escHtml(displayName)}</span>
                        <span class="text-xs text-slate-400">${dateStr}</span>
                        <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                            <button onclick="event.stopPropagation(); startReplyBtn(this)" data-task="${cm.task_id}" data-id="${cm.id}" data-name="${escHtml(displayName).replace(/"/g,'&quot;')}" data-body="${escHtml(cm.body).replace(/"/g,'&quot;')}"
                                class="text-xs text-slate-400 hover:text-brand-500 px-1.5 py-0.5 rounded transition-colors flex items-center gap-0.5">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                Yanıtla
                            </button>
                            ${canDelete ? `<button onclick="event.stopPropagation(); deleteComment(${cm.id}, ${cm.task_id})" class="text-xs text-slate-300 hover:text-red-400 px-1 py-0.5 rounded transition-colors">✕</button>` : ''}
                        </div>
                    </div>
                    <div class="bg-brand-600 text-white px-3.5 py-2.5 rounded-2xl rounded-tr-sm shadow-md">
                        ${quoteHtml}
                        <p class="text-sm whitespace-pre-wrap leading-relaxed" style="overflow-wrap:anywhere">${escHtml(cm.body)}</p>
                        ${attachHtml}
                    </div>
                </div>
            </div>
        </div>`;
    } else {
        return `<div class="flex flex-col items-start gap-0.5 group">
            <div class="flex items-end gap-2 max-w-[82%]">
                <div class="w-7 h-7 rounded-full flex-shrink-0 flex items-center justify-center text-white text-xs font-bold shadow-sm" style="background:${bg};border:2px solid ${border}">
                    ${initials}
                </div>
                <div class="flex flex-col items-start gap-1">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold text-slate-600">${escHtml(displayName)}</span>
                        <span class="text-xs text-slate-400">${dateStr}</span>
                        <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                            <button onclick="event.stopPropagation(); startReplyBtn(this)" data-task="${cm.task_id}" data-id="${cm.id}" data-name="${escHtml(displayName).replace(/"/g,'&quot;')}" data-body="${escHtml(cm.body).replace(/"/g,'&quot;')}"
                                class="text-xs text-slate-400 hover:text-brand-500 px-1.5 py-0.5 rounded transition-colors flex items-center gap-0.5">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                Yanıtla
                            </button>
                            ${canDelete ? `<button onclick="event.stopPropagation(); deleteComment(${cm.id}, ${cm.task_id})" class="text-xs text-slate-300 hover:text-red-400 px-1 py-0.5 rounded transition-colors">✕</button>` : ''}
                        </div>
                    </div>
                    <div class="bg-white border border-slate-200 text-slate-800 px-3.5 py-2.5 rounded-2xl rounded-tl-sm shadow-sm">
                        ${quoteHtml}
                        <p class="text-sm whitespace-pre-wrap leading-relaxed" style="overflow-wrap:anywhere">${escHtml(cm.body)}</p>
                        ${attachHtml}
                    </div>
                </div>
            </div>
        </div>`;
    }
}

async function submitComment(taskId) {
    const textarea  = document.getElementById('comment-input-' + taskId);
    const body      = textarea ? textarea.value.trim() : '';
    if (!body) { showToast('Yorum boş olamaz', 'error'); return; }

    const csrf    = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const fd      = new FormData();
    fd.append('task_id', taskId);
    fd.append('body', body);
    // reply_to
    const replyId = textarea.dataset.replyTo;
    if (replyId) fd.append('reply_to', replyId);
    const files = __commentFiles[taskId] || [];
    files.forEach(f => fd.append('files[]', f));

    try {
        const res  = await fetch('api/task_comments.php', { method:'POST', headers:{'X-CSRF-Token':csrf}, body:fd });
        const json = await res.json();
        if (json.error) { showToast(json.error, 'error'); return; }

        textarea.value = '';
        delete textarea.dataset.replyTo;
        cancelReply(taskId);
        __commentFiles[taskId] = [];
        renderFileChips(taskId);

        const container = document.getElementById('comments-' + taskId);
        if (container) {
            const placeholder = container.querySelector('p.italic');
            if (placeholder) placeholder.remove();
            container.insertAdjacentHTML('beforeend', renderComment(json));
            container.lastElementChild.scrollIntoView({ behavior:'smooth', block:'nearest' });
        }
    } catch(e) { showToast('Yorum gönderilemedi', 'error'); }
}

function startReplyBtn(btn) {
    const taskId    = parseInt(btn.dataset.task);
    const commentId = parseInt(btn.dataset.id);
    const name      = btn.dataset.name;
    const body      = btn.dataset.body;
    startReply(taskId, commentId, name, body);
}

function startReply(taskId, commentId, name, body) {
    const textarea = document.getElementById('comment-input-' + taskId);
    if (!textarea) return;
    textarea.dataset.replyTo = commentId;
    textarea.focus();

    // Mevcut önizlemeyi kaldır
    cancelReply(taskId);

    // Yanıtla önizlemesi
    const preview = document.createElement('div');
    preview.id = 'reply-preview-' + taskId;
    preview.className = 'flex items-start gap-2 px-3 py-2 bg-brand-50 border border-brand-200 rounded-lg text-xs';
    const short = body.length > 60 ? body.substring(0,60) + '…' : body;
    preview.innerHTML = `
        <div class="flex-1 min-w-0">
            <span class="font-semibold text-brand-600">${escHtml(name)}</span>
            <span class="text-slate-500 ml-1">${escHtml(short)}</span>
        </div>
        <button onclick="event.stopPropagation(); cancelReply(${taskId})" class="text-slate-400 hover:text-red-500 flex-shrink-0">✕</button>`;
    textarea.parentNode.insertBefore(preview, textarea);
}

function cancelReply(taskId) {
    const el = document.getElementById('reply-preview-' + taskId);
    if (el) el.remove();
    const ta = document.getElementById('comment-input-' + taskId);
    if (ta) delete ta.dataset.replyTo;
}

async function deleteComment(commentId, taskId) {
    if (!confirm('Bu yorum silinsin mi?')) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    try {
        await apiRequest('api/task_comments.php?id=' + commentId, 'DELETE');
        showToast('Yorum silindi');
        loadComments(taskId);
    } catch(e) { showToast(e.message, 'error'); }
}

async function loadAttachments(taskId) {
    const container = document.getElementById('attachments-' + taskId);
    if (!container) return;
    try {
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
        const res = await fetch('api/attachments.php?task_id=' + taskId, {
            headers: { 'X-CSRF-Token': csrfToken }
        });
        const attachments = await res.json();
        if (!Array.isArray(attachments) || attachments.length === 0) {
            container.innerHTML = '<p class="text-xs text-slate-400 italic">Henüz ek eklenmemiş</p>';
            return;
        }
        container.innerHTML = attachments.map(att => {
            const icon = att.type === 'link' ? linkIcon() : fileIcon(att.file_name);
            const name = att.file_name || att.url || 'Dosya';
            const href = att.type === 'link' ? att.url : (att.file_path ? (att.file_path.startsWith('/') || att.file_path.startsWith('http') ? att.file_path : '/' + att.file_path) : '');
            const target = att.type === 'link' ? ' target="_blank" rel="noopener"' : ' target="_blank"';
            const size = att.file_size ? ' <span class="text-slate-400">(' + formatSize(att.file_size) + ')</span>' : '';
            const mime = att.mime_type || '';
            const ext = (att.file_name || '').split('.').pop().toLowerCase();
            const isImage = mime.startsWith('image/') || ['jpg','jpeg','png','gif','webp'].includes(ext);
            const isVideo = mime.startsWith('video/') || ['mp4','webm','mov','avi'].includes(ext);

            if (isImage) {
                return `<div class="relative group rounded-xl overflow-hidden border border-slate-200 hover:border-slate-300 transition-colors">
                    <a href="${href}" target="_blank" onclick="event.stopPropagation()">
                        <img src="${href}" class="w-full max-h-48 object-cover cursor-zoom-in" loading="lazy" alt="${escHtml(name)}">
                    </a>
                    <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/50 to-transparent px-2 py-1.5 flex items-center justify-between opacity-0 group-hover:opacity-100 transition-opacity">
                        <span class="text-xs text-white truncate">${escHtml(name)}</span>
                        <button onclick="event.stopPropagation(); deleteAttachment(${att.id}, ${taskId})" class="p-1 text-white/70 hover:text-red-400 rounded transition-colors" title="Sil">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>`;
            }

            if (isVideo) {
                return `<div class="relative group rounded-xl overflow-hidden border border-slate-200">
                    <video src="${href}" controls class="w-full max-h-48 rounded-xl" preload="metadata" onclick="event.stopPropagation()"></video>
                    <div class="flex items-center justify-between gap-2 px-2 py-1.5 bg-slate-50">
                        <span class="text-xs text-slate-600 truncate">${escHtml(name)}</span>
                        <button onclick="event.stopPropagation(); deleteAttachment(${att.id}, ${taskId})" class="p-1 text-slate-400 hover:text-red-500 rounded transition-colors" title="Sil">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>`;
            }

            return `<div class="flex items-center justify-between gap-2 p-2 rounded-lg bg-white border border-slate-200 hover:border-slate-300 transition-colors group">
                <a href="${escHtml(href)}"${target} class="flex items-center gap-2 min-w-0 flex-1 text-xs text-slate-700 hover:text-brand-600 transition-colors" onclick="event.stopPropagation()">
                    ${icon}
                    <span class="truncate">${escHtml(name)}</span>${size}
                </a>
                <button onclick="event.stopPropagation(); deleteAttachment(${att.id}, ${taskId})" class="opacity-0 group-hover:opacity-100 p-1 text-slate-400 hover:text-red-500 rounded transition-all" title="Sil">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>`;
        }).join('');
    } catch (err) {
        container.innerHTML = '<p class="text-xs text-red-500">Ekler yüklenemedi</p>';
    }
}

function fileIcon(name) {
    const ext = (name || '').split('.').pop().toLowerCase();
    const colors = { pdf: 'text-red-500', xlsx: 'text-green-600', xls: 'text-green-600', csv: 'text-green-600', doc: 'text-blue-600', docx: 'text-blue-600', zip: 'text-amber-600' };
    const color = colors[ext] || 'text-slate-500';
    return `<svg class="w-4 h-4 flex-shrink-0 ${color}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>`;
}

function linkIcon() {
    return `<svg class="w-4 h-4 flex-shrink-0 text-brand-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>`;
}

function formatSize(bytes) {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / 1048576).toFixed(1) + ' MB';
}

function escHtml(s) {
    const d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
}

function openAttachFileModal(taskId) {
    document.getElementById('attachFileTaskId').value = taskId;
    document.getElementById('attachFileInput').value = '';
    openModal('attachFileModal');
}

function openAttachLinkModal(taskId) {
    document.getElementById('attachLinkTaskId').value = taskId;
    document.getElementById('attachLinkUrl').value = '';
    document.getElementById('attachLinkName').value = '';
    openModal('attachLinkModal');
}

async function submitAttachFile(e) {
    e.preventDefault();
    const form = e.target;
    const taskId = document.getElementById('attachFileTaskId').value;
    const fileInput = document.getElementById('attachFileInput');

    if (!fileInput.files.length) return;

    const formData = new FormData();
    formData.append('task_id', taskId);
    formData.append('type', 'file');
    formData.append('file', fileInput.files[0]);

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    const btn = document.getElementById('attachFileBtn');
    btn.textContent = 'Yükleniyor...';
    btn.disabled = true;

    try {
        const res = await fetch('api/attachments.php?task_id=' + taskId, {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrfToken },
            body: formData
        });
        const json = await res.json();
        if (!res.ok) throw new Error(json.error || 'Yükleme başarısız');
        showToast('Dosya yüklendi');
        closeModal('attachFileModal');
        loadAttachments(taskId);
    } catch (err) {
        showToast(err.message, 'error');
    } finally {
        btn.textContent = 'Yükle';
        btn.disabled = false;
    }
}

async function submitAttachLink(e) {
    e.preventDefault();
    const taskId = document.getElementById('attachLinkTaskId').value;
    const url = document.getElementById('attachLinkUrl').value;
    const name = document.getElementById('attachLinkName').value;

    const formData = new FormData();
    formData.append('task_id', taskId);
    formData.append('type', 'link');
    formData.append('url', url);
    formData.append('file_name', name || url);

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    try {
        const res = await fetch('api/attachments.php?task_id=' + taskId, {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrfToken },
            body: formData
        });
        const json = await res.json();
        if (!res.ok) throw new Error(json.error || 'Ekleme başarısız');
        showToast('Link eklendi');
        closeModal('attachLinkModal');
        loadAttachments(taskId);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function deleteAttachment(id, taskId) {
    if (!confirm('Bu eki silmek istediğinize emin misiniz?')) return;
    try {
        await apiRequest('api/attachments.php?id=' + id, 'DELETE');
        showToast('Ek silindi');
        loadAttachments(taskId);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// --- Target Pages ---
async function submitCreateTargetPage(e) {
    e.preventDefault();
    const f = e.target;
    const data = {
        project_id: projectId,
        url: f.url.value,
        keyword: f.keyword.value,
        group_id: f.group_id.value || null,
    };
    try {
        await apiRequest('api/target_pages.php', 'POST', data);
        showToast('Hedef sayfa eklendi');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function editTargetPage(tp) {
    document.getElementById('editTargetPageId').value = tp.id;
    document.getElementById('editTargetPageUrl').value = tp.url;
    document.getElementById('editTargetPageKeyword').value = tp.keyword;
    const groupSelect = document.getElementById('editTargetPageGroup');
    if (groupSelect) groupSelect.value = tp.group_id || '';
    openModal('editTargetPageModal');
}

async function submitEditTargetPage(e) {
    e.preventDefault();
    const id = document.getElementById('editTargetPageId').value;
    const groupSelect = document.getElementById('editTargetPageGroup');
    const data = {
        url: document.getElementById('editTargetPageUrl').value,
        keyword: document.getElementById('editTargetPageKeyword').value,
        group_id: groupSelect ? (groupSelect.value || null) : null,
    };
    try {
        await apiRequest('api/target_pages.php?id=' + id, 'PUT', data);
        showToast('Hedef sayfa güncellendi');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function deleteTargetPage(id) {
    try {
        await apiRequest('api/target_pages.php?id=' + id, 'DELETE');
        showToast('Hedef sayfa silindi');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// --- Groups ---
function toggleGroup(groupId) {
    const content = document.getElementById('groupContent-' + groupId);
    const chevron = document.getElementById('groupChevron-' + groupId);
    if (!content) return;
    const isHidden = content.classList.contains('hidden');
    if (isHidden) {
        content.classList.remove('hidden');
        if (chevron) chevron.style.transform = 'rotate(0deg)';
    } else {
        content.classList.add('hidden');
        if (chevron) chevron.style.transform = 'rotate(-90deg)';
    }
}

async function submitCreateGroup(e) {
    e.preventDefault();
    const f = e.target;
    const data = {
        project_id: projectId,
        name: f.name.value,
    };
    try {
        await apiRequest('api/target_page_groups.php', 'POST', data);
        showToast('Grup oluşturuldu');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function editGroup(group) {
    document.getElementById('editGroupId').value = group.id;
    document.getElementById('editGroupName').value = group.name;
    openModal('editGroupModal');
}

async function submitEditGroup(e) {
    e.preventDefault();
    const id = document.getElementById('editGroupId').value;
    const data = {
        name: document.getElementById('editGroupName').value,
    };
    try {
        await apiRequest('api/target_page_groups.php?id=' + id, 'PUT', data);
        showToast('Grup güncellendi');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function deleteGroup(id) {
    try {
        await apiRequest('api/target_page_groups.php?id=' + id, 'DELETE');
        showToast('Grup silindi');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// --- Drag-and-drop for target pages within groups ---
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.tp-sortable').forEach(function(tbody) {
        new Sortable(tbody, {
            handle: '.handle',
            animation: 200,
            ghostClass: 'sortable-ghost',
            chosenClass: 'sortable-chosen',
            dragClass: 'sortable-drag',
            group: 'target-pages',
            filter: '.tp-empty-placeholder',
            onAdd: function(evt) {
                const placeholder = evt.to.querySelector('.tp-empty-placeholder');
                if (placeholder) placeholder.remove();
            },
            onEnd: async function(evt) {
                const fromGroupId = evt.from.dataset.groupId;
                const toGroupId = evt.to.dataset.groupId;
                const allItems = [];
                [evt.from, evt.to].forEach(function(container) {
                    const gId = container.dataset.groupId;
                    Array.from(container.querySelectorAll('.tp-row')).forEach(function(el, i) {
                        allItems.push({
                            id: parseInt(el.dataset.id),
                            order: i,
                            group_id: gId === '0' ? null : parseInt(gId),
                        });
                    });
                });
                try {
                    await apiRequest('api/target_pages.php', 'POST', { action: 'reorder', items: allItems });
                    if (evt.from !== evt.to) {
                        setTimeout(() => location.reload(), 300);
                    }
                } catch (err) {
                    showToast('Sıralama güncellenemedi', 'error');
                }
            }
        });
    });
});
</script>

<?php if ($activeTab === 'metrics'): ?>
<?php
$metricPaletteFull = [
    ['line'=>'bg-violet-400','bar'=>'bg-violet-400','text'=>'text-violet-700','ring'=>'ring-violet-200','light'=>'bg-violet-50'],
    ['line'=>'bg-sky-400',   'bar'=>'bg-sky-400',   'text'=>'text-sky-700',   'ring'=>'ring-sky-200',   'light'=>'bg-sky-50'],
    ['line'=>'bg-teal-400',  'bar'=>'bg-teal-400',  'text'=>'text-teal-700',  'ring'=>'ring-teal-200',  'light'=>'bg-teal-50'],
    ['line'=>'bg-amber-400', 'bar'=>'bg-amber-400', 'text'=>'text-amber-700', 'ring'=>'ring-amber-200', 'light'=>'bg-amber-50'],
    ['line'=>'bg-pink-400',  'bar'=>'bg-pink-400',  'text'=>'text-pink-700',  'ring'=>'ring-pink-200',  'light'=>'bg-pink-50'],
    ['line'=>'bg-indigo-400','bar'=>'bg-indigo-400','text'=>'text-indigo-700','ring'=>'ring-indigo-200','light'=>'bg-indigo-50'],
];
// Mevcut ay için work_month
$metricsTabCurMonth = $isPeriodik && !empty($projectDuration) ? $projectDuration['currentMonth'] : null;
?>

<?php if (empty($projectMetrics)): ?>
<div class="text-center py-20">
    <svg class="w-12 h-12 text-slate-200 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
    <p class="text-slate-400 font-medium">Henüz veri eklenmemiş</p>
    <?php if ($isSeoTeam): ?>
    <button onclick="openMetricModal()" class="mt-3 inline-flex items-center gap-1.5 px-4 py-2 bg-brand-600 text-white text-xs font-medium rounded-lg hover:bg-brand-700">
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        İlk Veriyi Ekle
    </button>
    <?php endif; ?>
</div>
<?php else: ?>

<div class="space-y-2" id="metricsList">
    <?php foreach ($projectMetrics as $idx => $m):
        $pal        = $metricPaletteFull[$idx % count($metricPaletteFull)];
        $monthTotal = $metricsTabCurMonth ? ($m['monthly_totals'][$metricsTabCurMonth] ?? 0) : null;
        $mJsonRaw   = json_encode(['id'=>$m['id'],'label'=>$m['label'],'current_month'=>$metricsTabCurMonth]);
    ?>
    <div class="bg-white rounded-xl border border-slate-200 p-4 group" id="metric-row-<?= $m['id'] ?>">
        <div class="flex items-center gap-4">
            <div class="w-1 self-stretch <?= $pal['line'] ?> rounded-full flex-shrink-0"></div>

            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-slate-700 truncate"><?= htmlspecialchars($m['label']) ?></p>
                <p class="text-xs text-slate-400 mt-0.5">Son güncelleme: <?= !empty($m['updated_at']) ? date('d.m.Y', strtotime($m['updated_at'])) : '—' ?></p>
            </div>

            <div class="text-right flex-shrink-0">
                <p class="text-2xl font-black text-slate-800 tabular-nums leading-none">
                    <?= number_format($m['value']) ?>
                    <?php if (!empty($m['target_value'])): ?>
                    <span class="text-sm font-normal text-slate-400"><?= htmlspecialchars($m['target_value']) ?></span>
                    <?php endif; ?>
                </p>
                <p class="text-xs text-slate-400 mt-0.5">Genel Toplam</p>
            </div>

            <?php if ($metricsTabCurMonth !== null): ?>
            <div class="text-right flex-shrink-0 min-w-[80px]">
                <p class="text-2xl font-black <?= $pal['text'] ?> tabular-nums leading-none"><?= number_format($monthTotal) ?></p>
                <p class="text-xs text-slate-400 mt-0.5"><?= $metricsTabCurMonth ?>. Ay</p>
            </div>
            <?php endif; ?>

            <div class="flex items-center gap-2 flex-shrink-0">
                <?php if ($isSeoTeam): ?>
                <button onclick="openAddEntryModal(window.__metrics[<?= $m['id'] ?>])"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-brand-600 hover:bg-brand-700 text-white text-xs font-medium rounded-lg transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Giriş Ekle
                </button>
                <?php endif; ?>
                <button onclick="openHistoryModal(window.__metrics[<?= $m['id'] ?>])"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-medium rounded-lg transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Geçmiş
                </button>
                <div class="flex items-center gap-1" title="Özet'te göster">
                    <span class="text-xs text-slate-400">Özet</span>
                    <button onclick="toggleMetricOverview(<?= $m['id'] ?>, this)"
                        class="relative w-8 h-4 rounded-full transition-colors <?= $m['show_on_overview'] ? 'bg-brand-500' : 'bg-slate-200' ?>"
                        data-active="<?= $m['show_on_overview'] ?>">
                        <span class="absolute top-0.5 left-0.5 w-3 h-3 bg-white rounded-full shadow transition-transform <?= $m['show_on_overview'] ? 'translate-x-4' : '' ?>"></span>
                    </button>
                </div>
                <?php if ($isSeoTeam): ?>
                <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                    <button onclick="openMetricModal(<?= htmlspecialchars(json_encode($m)) ?>)"
                        class="p-1.5 text-slate-400 hover:text-brand-600 rounded-md hover:bg-brand-50 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </button>
                    <button onclick="deleteMetric(<?= $m['id'] ?>)"
                        class="p-1.5 text-slate-400 hover:text-red-500 rounded-md hover:bg-red-50 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php
        $hasMonthData = !empty($projectDuration) && !empty($m['monthly_totals']) && array_sum($m['monthly_totals']) > 0;
        if ($hasMonthData):
            $maxMv = max(array_values($m['monthly_totals'])) ?: 1;
        ?>
        <div class="mt-3 pl-4">
            <div class="flex items-end gap-0.5 h-10">
                <?php for ($mo = 1; $mo <= $projectDuration['totalMonths']; $mo++):
                    $mv    = $m['monthly_totals'][$mo] ?? 0;
                    $mhPct = $mv > 0 ? max(14, round($mv / $maxMv * 100)) : 0;
                    $isNow = ($mo === $metricsTabCurMonth);
                ?>
                <div class="flex-1 flex flex-col justify-end cursor-default group/bar relative"
                     title="<?= $mo ?>. Ay: <?= number_format($mv) ?>">
                    <?php if ($mhPct > 0): ?>
                    <div class="w-full rounded-t-sm <?= $isNow ? $pal['line'] : 'bg-slate-200' ?> transition-all group-hover/bar:opacity-70"
                         style="height:<?= $mhPct ?>%"></div>
                    <?php else: ?>
                    <div class="w-full rounded-t-sm bg-slate-100" style="height:3px"></div>
                    <?php endif; ?>
                </div>
                <?php endfor; ?>
            </div>
            <div class="flex gap-0.5 mt-1">
                <?php for ($mo = 1; $mo <= $projectDuration['totalMonths']; $mo++): ?>
                <div class="flex-1 text-center <?= $mo === $metricsTabCurMonth ? $pal['text'].' font-bold' : 'text-slate-300' ?>" style="font-size:9px"><?= $mo ?></div>
                <?php endfor; ?>
            </div>
        </div>
        <?php endif; ?>
    <script>window.__metrics = window.__metrics || {}; window.__metrics[<?= $m['id'] ?>] = <?= $mJsonRaw ?>;</script>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php endif; // metrics tab ?>


<!-- ══════════════════════════════════════════════════════════
     NOTLAR SEKMESİ
══════════════════════════════════════════════════════════ -->
<?php if ($activeTab === 'notes'): ?>
<div class="flex items-center justify-between mb-5">
    <div>
        <h3 class="text-base font-semibold text-slate-900">Proje Notları</h3>
        <p class="text-xs text-slate-400 mt-0.5">Yapılacaklar, fikirler, hatırlatmalar</p>
    </div>
    <?php if ($isSeoTeam): ?>
    <button onclick="openNoteModal()"
        class="inline-flex items-center gap-1.5 bg-brand-600 hover:bg-brand-700 text-white font-medium py-1.5 px-3 rounded-lg text-xs transition-colors shadow-sm">
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        Yeni Not
    </button>
    <?php endif; ?>
</div>
<div id="notesList" class="space-y-3">
    <div class="text-center py-10 text-slate-300 text-sm">Yükleniyor...</div>
</div>

<!-- NOTE MODAL -->
<div id="noteModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeNoteModal()"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900" id="noteModalTitle">Yeni Not</h3>
                <button onclick="closeNoteModal()" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="space-y-4">
                <input type="hidden" id="noteId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlık</label>
                    <input type="text" id="noteTitle" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Not başlığı...">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Açıklama</label>
                    <textarea id="noteBody" rows="4" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none" placeholder="Detaylar..."></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Kategori</label>
                    <select id="noteCategoryId" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        <option value="">Kategori Seçin</option>
                        <?php foreach ($categories ?? [] as $cat): ?>
                        <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button onclick="closeNoteModal()" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button onclick="saveNote()" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
var __noteProjectId = <?= $projectId ?>;
var __isSeoTeam = <?= $isSeoTeam ? 'true' : 'false' ?>;

async function loadNotes() {
    const list = document.getElementById('notesList');
    try {
        const notes = await apiRequest('api/project_notes.php?project_id=' + __noteProjectId, 'GET');
        if (!notes.length) {
            list.innerHTML = '<div class="text-center py-12 text-slate-300"><svg class="w-10 h-10 mx-auto mb-3 opacity-40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg><p class="text-sm">Henüz not yok</p></div>';
            return;
        }
        list.innerHTML = notes.map(n => renderNote(n)).join('');
        // Ekler yükle
        notes.forEach(n => loadNoteAtts(n.id));
    } catch(e) {
        list.innerHTML = '<div class="text-xs text-red-500 py-4">Notlar yüklenemedi</div>';
    }
}

function renderNote(n) {
    const isDone = n.is_done == 1;
    const bg = isDone ? 'bg-red-50 border-red-200' : 'bg-blue-50 border-blue-200';
    const titleCls = isDone ? 'line-through text-slate-400' : 'text-slate-800';
    const catBadge = n.category_name
        ? `<span class="text-xs px-2 py-0.5 rounded-full font-medium" style="background:${n.category_color || '#e2e8f0'}20;color:${n.category_color || '#64748b'}">${escHtml(n.category_name)}</span>`
        : '';
    const doneBadge = isDone
        ? '<span class="text-xs px-2 py-0.5 rounded-full bg-red-100 text-red-600 font-medium">Yapıldı</span>'
        : '<span class="text-xs px-2 py-0.5 rounded-full bg-blue-100 text-blue-600 font-medium">Açık</span>';
    const seoActions = __isSeoTeam ? `
        <button onclick="editNote(${n.id})" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-lg hover:bg-white transition-colors" title="Düzenle">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
        </button>
        <button onclick="deleteNote(${n.id})" class="p-1.5 text-slate-400 hover:text-red-500 rounded-lg hover:bg-white transition-colors" title="Sil">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        </button>` : '';
    return `
    <div class="rounded-2xl border ${bg} overflow-hidden" id="note-${n.id}">
        <!-- Başlık satırı -->
        <div class="flex items-start gap-3 px-4 py-3 cursor-pointer" onclick="toggleNoteExpand(${n.id})">
            ${__isSeoTeam ? `<input type="checkbox" ${isDone?'checked':''} onclick="event.stopPropagation(); toggleNoteDone(${n.id}, this)" class="mt-0.5 rounded border-slate-300 text-brand-600 cursor-pointer flex-shrink-0">` : `<div class="w-2 h-2 mt-1.5 rounded-full flex-shrink-0 ${isDone?'bg-red-400':'bg-blue-400'}"></div>`}
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <p class="text-sm font-semibold ${titleCls}">${escHtml(n.title)}</p>
                    ${doneBadge}
                    ${catBadge}
                </div>
                ${n.body ? `<p class="text-xs text-slate-500 mt-0.5 line-clamp-1">${escHtml(n.body)}</p>` : ''}
            </div>
            <div class="flex items-center gap-1 flex-shrink-0">
                ${n.att_count > 0 ? `<span class="text-xs text-slate-400">${n.att_count} ek</span>` : ''}
                ${seoActions}
                <svg class="w-4 h-4 text-slate-400 transition-transform note-chevron-${n.id}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </div>
        </div>
        <!-- Genişleme alanı -->
        <div id="note-expand-${n.id}" class="hidden border-t border-current border-opacity-10 px-5 py-4 space-y-3 bg-white/50">
            ${n.body ? `<p class="text-sm text-slate-600 whitespace-pre-wrap">${escHtml(n.body)}</p>` : ''}
            <div id="note-atts-${n.id}" class="space-y-1.5"></div>
            ${__isSeoTeam ? `
            <div class="flex gap-2 pt-1">
                <button onclick="openNoteAttFile(${n.id})" class="inline-flex items-center gap-1.5 text-xs text-brand-600 font-medium px-2.5 py-1.5 rounded-lg border border-brand-200 hover:bg-brand-50 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>Dosya
                </button>
                <button onclick="openNoteAttLink(${n.id})" class="inline-flex items-center gap-1.5 text-xs text-slate-500 font-medium px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-brand-200 hover:bg-brand-50 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>Bağlantı
                </button>
            </div>` : ''}
        </div>
    </div>`;
}

async function loadNoteAtts(noteId) {
    const container = document.getElementById('note-atts-' + noteId);
    if (!container) return;
    try {
        const atts = await apiRequest('api/note_attachments.php?note_id=' + noteId, 'GET');
        if (!atts.length) { container.innerHTML = ''; return; }
        container.innerHTML = atts.map(a => {
            const icon = a.type === 'link'
                ? `<svg class="w-4 h-4 flex-shrink-0 text-brand-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101"/></svg>`
                : fileIcon(a.file_name);
            const href = a.type === 'link' ? a.url : a.file_path;
            const delBtn = __isSeoTeam ? `<button onclick="deleteNoteAtt(${a.id},${noteId})" class="opacity-0 group-hover:opacity-100 p-1 text-slate-400 hover:text-red-500 rounded transition-all"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>` : '';
            return `<div class="flex items-center gap-2 p-2 rounded-lg bg-white border border-slate-200 group">
                <a href="${href}" target="_blank" class="flex items-center gap-2 flex-1 min-w-0 text-xs text-slate-700 hover:text-brand-600">${icon}<span class="truncate">${escHtml(a.file_name)}</span></a>
                ${delBtn}
            </div>`;
        }).join('');
    } catch(e) {}
}

function toggleNoteExpand(id) {
    const el = document.getElementById('note-expand-' + id);
    const ch = document.querySelector('.note-chevron-' + id);
    el.classList.toggle('hidden');
    if (ch) ch.style.transform = el.classList.contains('hidden') ? '' : 'rotate(180deg)';
}

async function toggleNoteDone(id, cb) {
    try {
        await apiRequest('api/project_notes.php?id=' + id, 'PUT', {is_done: cb.checked ? 1 : 0});
        loadNotes();
    } catch(e) { showToast(e.message, 'error'); }
}

var __editingNoteId = null;
function openNoteModal() {
    __editingNoteId = null;
    document.getElementById('noteModalTitle').textContent = 'Yeni Not';
    document.getElementById('noteId').value = '';
    document.getElementById('noteTitle').value = '';
    document.getElementById('noteBody').value = '';
    document.getElementById('noteCategoryId').value = '';
    openModal('noteModal');
}

async function editNote(id) {
    const res = await apiRequest('api/project_notes.php?project_id=' + __noteProjectId, 'GET');
    const n = res.find(x => x.id == id);
    if (!n) return;
    __editingNoteId = id;
    document.getElementById('noteModalTitle').textContent = 'Notu Düzenle';
    document.getElementById('noteId').value = id;
    document.getElementById('noteTitle').value = n.title;
    document.getElementById('noteBody').value = n.body || '';
    document.getElementById('noteCategoryId').value = n.category_id || '';
    openModal('noteModal');
}

async function saveNote() {
    const title = document.getElementById('noteTitle').value.trim();
    if (!title) { showToast('Başlık gerekli', 'error'); return; }
    const data = {
        project_id: __noteProjectId,
        title, body: document.getElementById('noteBody').value,
        category_id: document.getElementById('noteCategoryId').value || null
    };
    try {
        if (__editingNoteId) {
            await apiRequest('api/project_notes.php?id=' + __editingNoteId, 'PUT', data);
        } else {
            await apiRequest('api/project_notes.php', 'POST', data);
        }
        closeNoteModal();
        loadNotes();
    } catch(e) { showToast(e.message, 'error'); }
}

function closeNoteModal() { closeModal('noteModal'); }

async function deleteNote(id) {
    if (!confirm('Bu notu silmek istediğinizden emin misiniz?')) return;
    try {
        await apiRequest('api/project_notes.php?id=' + id, 'DELETE');
        loadNotes();
    } catch(e) { showToast(e.message, 'error'); }
}

// Note attachment upload
var __noteAttTarget = null;
function openNoteAttFile(noteId) {
    __noteAttTarget = noteId;
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.accept = '.pdf,.png,.jpg,.jpeg,.gif,.webp,.xlsx,.xls,.csv,.doc,.docx,.zip,.txt';
    inp.onchange = async () => {
        const file = inp.files[0];
        if (!file) return;
        const fd = new FormData();
        fd.append('note_id', noteId);
        fd.append('type', 'file');
        fd.append('file', file);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        try {
            const r = await fetch('api/note_attachments.php', {method:'POST', headers:{'X-CSRF-Token':csrf}, body:fd});
            const j = await r.json();
            if (!r.ok) throw new Error(j.error);
            loadNoteAtts(noteId);
        } catch(e) { showToast(e.message, 'error'); }
    };
    inp.click();
}

async function openNoteAttLink(noteId) {
    const url = prompt('Bağlantı URL:');
    if (!url) return;
    const name = prompt('Başlık (boş bırakabilirsiniz):') || url;
    try {
        await apiRequest('api/note_attachments.php', 'POST', {note_id: noteId, type:'link', url, file_name: name});
        loadNoteAtts(noteId);
    } catch(e) { showToast(e.message, 'error'); }
}

async function deleteNoteAtt(id, noteId) {
    try {
        await apiRequest('api/note_attachments.php?id=' + id, 'DELETE');
        loadNoteAtts(noteId);
    } catch(e) { showToast(e.message, 'error'); }
}

// Sayfa açılınca yükle
document.addEventListener('DOMContentLoaded', loadNotes);
</script>
<?php endif; // notes tab ?>

<!-- ══════════════════════════════════════════════════════════
     TİMELINE SEKMESİ
══════════════════════════════════════════════════════════ -->
<?php if ($activeTab === 'timeline'): ?>
<div class="flex items-center justify-between mb-5">
    <div>
        <h3 class="text-base font-semibold text-slate-900">Proje Yol Haritası</h3>
        <p class="text-xs text-slate-400 mt-0.5">Temel Aşamalar ve Alt Aşamalar</p>
    </div>
    <?php if ($isSeoTeam): ?>
    <button onclick="openAddNodeModal()"
        class="inline-flex items-center gap-1.5 bg-brand-600 hover:bg-brand-700 text-white font-medium py-1.5 px-3 rounded-lg text-xs transition-colors shadow-sm">
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        Yeni Aşama
    </button>
    <?php endif; ?>
</div>
<div id="timelineContainer" class="relative">
    <div class="text-center py-10 text-slate-300 text-sm">Yükleniyor...</div>
</div>

<!-- ADD/EDIT NODE MODAL -->
<div id="nodeModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('nodeModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900" id="nodeModalTitle">Yeni Aşama</h3>
                <button onclick="closeModal('nodeModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <div class="space-y-4">
                <input type="hidden" id="nodeId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlık</label>
                    <input type="text" id="nodeTitle" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Ör: 1. Ay — Teknik SEO">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlangıç</label>
                        <input type="date" id="nodeDateStart" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Bitiş</label>
                        <input type="date" id="nodeDateEnd" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <label class="flex items-center gap-2.5 cursor-pointer">
                    <input type="checkbox" id="nodeIsDone" class="w-4 h-4 rounded accent-emerald-500">
                    <span class="text-sm text-slate-700">Tamamlandı olarak işaretle</span>
                </label>
                <div class="flex justify-end gap-3 pt-2">
                    <button onclick="closeModal('nodeModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                    <button onclick="saveNode()" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Kaydet</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ADD/EDIT ITEM MODAL -->
<div id="itemModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('itemModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900" id="itemModalTitle">Yeni Alt Aşama</h3>
                <button onclick="closeModal('itemModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <div class="space-y-4">
                <input type="hidden" id="itemId">
                <input type="hidden" id="itemNodeId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlık</label>
                    <input type="text" id="itemLabel" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Ör: Kırık Bağlantıların Temizlenmesi">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Not <span class="text-slate-400 font-normal">(opsiyonel)</span></label>
                    <input type="text" id="itemNote" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Ör: 1. Hafta">
                </div>
                <label class="flex items-center gap-2.5 cursor-pointer">
                    <input type="checkbox" id="itemIsDone" class="w-4 h-4 rounded accent-emerald-500">
                    <span class="text-sm text-slate-700">Tamamlandı olarak işaretle</span>
                </label>
                <div class="flex justify-end gap-3 pt-2">
                    <button onclick="closeModal('itemModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                    <button onclick="saveItem()" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Kaydet</button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.tl-node-wrap { cursor: grab; }
.tl-node-wrap:active { cursor: grabbing; }
.tl-item-row { cursor: grab; }
.tl-item-row:active { cursor: grabbing; }

/* Milestone checkmark çizim animasyonu */
.ms-check-path {
    stroke-dasharray: 30;
    stroke-dashoffset: 30;
    animation: drawCheck 0.4s ease forwards;
}
@keyframes drawCheck {
    to { stroke-dashoffset: 0; }
}
/* Milestone başlığı tamamlandı stili */
.ms-done-header { background: #059669 !important; }

.sortable-ghost { opacity: 0.35; }
.sortable-chosen { opacity: 0.9; }
.tl-drop-zone {
    border: 2px dashed #cbd5e1;
    border-radius: 12px;
    transition: border-color .15s, background .15s;
}
.tl-drop-zone.drag-over {
    border-color: #3b82f6;
    background: #eff6ff;
}
</style>

<script>
var __tlProjectId = <?= $projectId ?>;
var __isSeoTeamTl = <?= $isSeoTeam ? 'true' : 'false' ?>;
var __editingNodeId = null;
var __editingItemId = null;
var __tlNodes = []; // cached data

async function loadTimeline() {
    const container = document.getElementById('timelineContainer');
    try {
        __tlNodes = await apiRequest('api/project_timeline.php?project_id=' + __tlProjectId, 'GET');
        renderTimeline();
    } catch(e) {
        container.innerHTML = '<div class="text-xs text-red-500 py-4">Yüklenemedi</div>';
    }
}

function renderTimeline() {
    const container = document.getElementById('timelineContainer');
    if (!__tlNodes.length) {
        container.innerHTML = '<div class="text-center py-16 text-slate-300"><svg class="w-10 h-10 mx-auto mb-3 opacity-40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg><p class="text-sm">Henüz aşama eklenmemiş</p></div>';
        return;
    }
    container.innerHTML =
        '<div class="relative pl-8" id="tlNodeList">'
        + '<div class="absolute left-3 top-2 bottom-2 w-0.5 bg-slate-200 rounded-full"></div>'
        + __tlNodes.map(renderNode).join('')
        + '</div>';
    initNodeSortable();
    document.querySelectorAll('.tl-item-list').forEach(initItemSortable);
}

function renderNode(node) {
    const done = parseInt(node.is_done) === 1;
    const dotCl = done
        ? 'bg-emerald-400 border-emerald-200 shadow-emerald-100'
        : 'bg-slate-200 border-slate-100';
    const titleCl = done ? 'text-slate-800' : 'text-slate-800';
    const dateStr = formatNodeDates(node.date_start, node.date_end);

    const seoNodeBtns = __isSeoTeamTl ? `
        <button onclick="toggleNodeDone(${node.id},${done?0:1})" class="p-1 rounded transition-colors ${done ? 'text-emerald-500 hover:text-slate-400' : 'text-slate-300 hover:text-emerald-500'}" title="${done ? 'Tamamlandı işaretini kaldır' : 'Tamamlandı işaretle'}">
            <svg class="w-3.5 h-3.5" fill="${done?'currentColor':'none'}" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        </button>
        <button onclick="editNode(${node.id})" class="p-1 text-slate-400 hover:text-brand-600 rounded" title="Düzenle">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
        </button>
        <button onclick="deleteNode(${node.id})" class="p-1 text-slate-400 hover:text-red-500 rounded" title="Sil">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        </button>` : '';

    const addItemBtn = __isSeoTeamTl ? `
        <button onclick="openAddItemModal(${node.id})" class="mt-1.5 inline-flex items-center gap-1 text-xs text-slate-400 hover:text-brand-600 transition-colors pl-1">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> Alt Aşama Ekle
        </button>` : '';

    const items = (node.items || []).map(it => renderItem(it, node.id)).join('');

    return `
    <div class="relative mb-5 tl-node-wrap" data-id="${node.id}">
        <div class="absolute -left-5 top-3.5 w-3.5 h-3.5 rounded-full border-2 border-white shadow-sm transition-colors ${dotCl}"></div>
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden hover:shadow-sm transition-shadow">
            <div class="flex items-start justify-between gap-3 px-5 py-3.5 ${done ? 'bg-slate-50/60' : ''}">
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-bold ${titleCl}">${escHtml(node.title)}</p>
                    ${dateStr ? `<p class="text-xs text-slate-400 mt-0.5">${dateStr}</p>` : ''}
                    ${done ? '<span class="inline-flex items-center gap-1 text-xs text-emerald-600 font-medium mt-1"><svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>Tamamlandı</span>' : ''}
                </div>
                <div class="flex items-center gap-0.5 flex-shrink-0">${seoNodeBtns}</div>
            </div>
            <div class="px-5 pb-3 pt-2 space-y-0.5 border-t border-slate-50">
                <div class="tl-item-list min-h-[4px]" data-node-id="${node.id}">
                    ${items}
                </div>
                ${addItemBtn}
            </div>
        </div>
    </div>`;
}

function renderItem(item, nodeId) {
    const done = parseInt(item.is_done) === 1;
    const dotCl = done ? 'bg-emerald-400' : 'bg-slate-200';
    const labelCl = done ? 'text-slate-600' : 'text-slate-600';

    const seoItemBtns = __isSeoTeamTl ? `
        <button onclick="toggleItemDone(${item.id},${nodeId},${done?0:1})" class="opacity-0 group-hover:opacity-100 p-1 rounded transition-all ${done ? 'text-emerald-400 hover:text-slate-400' : 'text-slate-300 hover:text-emerald-500'}" title="${done ? 'Geri al' : 'Tamamlandı'}">
            <svg class="w-3 h-3" fill="${done?'currentColor':'none'}" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        </button>
        <button onclick="editItem(${item.id},${nodeId})" class="opacity-0 group-hover:opacity-100 p-1 text-slate-400 hover:text-brand-600 rounded transition-all">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
        </button>
        <button onclick="deleteItem(${item.id})" class="opacity-0 group-hover:opacity-100 p-1 text-slate-400 hover:text-red-500 rounded transition-all">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        </button>` : '';

    return `<div class="flex items-center gap-2 group py-1 px-1 rounded-lg hover:bg-slate-50 tl-item-row" data-id="${item.id}" data-node-id="${nodeId}">
        <svg class="w-3.5 h-3.5 text-slate-300 flex-shrink-0 cursor-grab" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"/></svg>
        <div class="w-1.5 h-1.5 rounded-full flex-shrink-0 transition-colors ${dotCl}"></div>
        <span class="text-sm flex-1 ${labelCl}">${escHtml(item.label)}</span>
        ${item.note ? `<span class="text-xs text-brand-500 font-medium px-2 py-0.5 bg-brand-50 rounded-full flex-shrink-0">${escHtml(item.note)}</span>` : ''}
        <div class="flex gap-0.5 flex-shrink-0">${seoItemBtns}</div>
    </div>`;
}

// ── Sortable ──────────────────────────────────────────────────
function initNodeSortable() {
    if (!__isSeoTeamTl) return;
    const list = document.getElementById('tlNodeList');
    if (!list || !window.Sortable) return;
    new Sortable(list, {
        animation: 200,
        handle: '.tl-node-wrap',
        draggable: '.tl-node-wrap',
        ghostClass: 'sortable-ghost',
        chosenClass: 'sortable-chosen',
        onEnd: async function() {
            const items = Array.from(list.querySelectorAll('.tl-node-wrap')).map((el, i) => ({
                id: parseInt(el.dataset.id), sort_order: i
            }));
            await apiRequest('api/project_timeline.php?action=reorder_nodes', 'POST', { items });
        }
    });
}

function initItemSortable(itemList) {
    if (!__isSeoTeamTl || !window.Sortable) return;
    new Sortable(itemList, {
        animation: 200,
        draggable: '.tl-item-row',
        ghostClass: 'sortable-ghost',
        group: 'tl-items', // cross-node drag
        onEnd: async function(evt) {
            // Tüm item listelerini tara, yeni sıra + node_id'yi topla
            const allItems = [];
            document.querySelectorAll('.tl-item-list').forEach(list => {
                const nodeId = parseInt(list.dataset.nodeId);
                Array.from(list.querySelectorAll('.tl-item-row')).forEach((el, i) => {
                    allItems.push({ id: parseInt(el.dataset.id), sort_order: i, node_id: nodeId });
                });
            });
            await apiRequest('api/project_timeline.php?action=reorder_items', 'POST', { items: allItems });
            // Sadece data güncelle, DOM'u yeniden render etme (Sortable zaten taşıdı)
            allItems.forEach(it => {
                __tlNodes.forEach(n => {
                    n.items = n.items.filter(i => i.id != it.id);
                });
            });
        }
    });
}

// ── Toggle Done ───────────────────────────────────────────────
async function toggleNodeDone(id, val) {
    await apiRequest('api/project_timeline.php?action=update_node&id=' + id, 'PUT', { is_done: val });
    const n = __tlNodes.find(x => x.id == id);
    if (n) n.is_done = val;
    renderTimeline();
}

async function toggleItemDone(id, nodeId, val) {
    await apiRequest('api/project_timeline.php?action=update_item&id=' + id, 'PUT', { is_done: val });
    const n = __tlNodes.find(x => x.id == nodeId);
    if (n) { const it = n.items.find(i => i.id == id); if (it) it.is_done = val; }
    renderTimeline();
}

// ── Formatters ────────────────────────────────────────────────
function formatNodeDates(s, e) {
    if (!s && !e) return '';
    const fmt = d => { if (!d) return ''; const p = d.split('-'); return p[2]+'.'+p[1]+'.'+p[0]; };
    if (s && e) return fmt(s) + ' – ' + fmt(e);
    return fmt(s) || fmt(e);
}

// ── Node CRUD ─────────────────────────────────────────────────
function openAddNodeModal() {
    __editingNodeId = null;
    document.getElementById('nodeModalTitle').textContent = 'Yeni Aşama';
    document.getElementById('nodeId').value = '';
    document.getElementById('nodeTitle').value = '';
    document.getElementById('nodeDateStart').value = '';
    document.getElementById('nodeDateEnd').value = '';
    document.getElementById('nodeIsDone').checked = false;
    openModal('nodeModal');
}

async function editNode(id) {
    const n = __tlNodes.find(x => x.id == id);
    if (!n) return;
    __editingNodeId = id;
    document.getElementById('nodeModalTitle').textContent = 'Aşamayı Düzenle';
    document.getElementById('nodeId').value = id;
    document.getElementById('nodeTitle').value = n.title;
    document.getElementById('nodeDateStart').value = n.date_start || '';
    document.getElementById('nodeDateEnd').value = n.date_end || '';
    document.getElementById('nodeIsDone').checked = parseInt(n.is_done) === 1;
    openModal('nodeModal');
}

async function saveNode() {
    const title = document.getElementById('nodeTitle').value.trim();
    if (!title) { showToast('Başlık gerekli', 'error'); return; }
    const data = {
        project_id: __tlProjectId,
        title,
        date_start: document.getElementById('nodeDateStart').value || null,
        date_end:   document.getElementById('nodeDateEnd').value   || null,
        is_done:    document.getElementById('nodeIsDone').checked ? 1 : 0
    };
    try {
        if (__editingNodeId) {
            await apiRequest('api/project_timeline.php?action=update_node&id=' + __editingNodeId, 'PUT', data);
        } else {
            await apiRequest('api/project_timeline.php?action=add_node', 'POST', data);
        }
        closeModal('nodeModal');
        await loadTimeline();
    } catch(e) { showToast(e.message, 'error'); }
}

async function deleteNode(id) {
    if (!confirm('Bu aşama ve tüm alt aşamaları silinecek. Emin misiniz?')) return;
    await apiRequest('api/project_timeline.php?action=delete_node&id=' + id, 'DELETE');
    await loadTimeline();
}

// ── Item CRUD ─────────────────────────────────────────────────
function openAddItemModal(nodeId) {
    __editingItemId = null;
    document.getElementById('itemModalTitle').textContent = 'Yeni Alt Aşama';
    document.getElementById('itemId').value = '';
    document.getElementById('itemNodeId').value = nodeId;
    document.getElementById('itemLabel').value = '';
    document.getElementById('itemNote').value = '';
    document.getElementById('itemIsDone').checked = false;
    openModal('itemModal');
}

async function editItem(id, nodeId) {
    const node = __tlNodes.find(n => n.id == nodeId);
    const item = node?.items.find(i => i.id == id);
    if (!item) return;
    __editingItemId = id;
    document.getElementById('itemModalTitle').textContent = 'Alt Aşamayı Düzenle';
    document.getElementById('itemId').value = id;
    document.getElementById('itemNodeId').value = nodeId;
    document.getElementById('itemLabel').value = item.label;
    document.getElementById('itemNote').value = item.note || '';
    document.getElementById('itemIsDone').checked = parseInt(item.is_done) === 1;
    openModal('itemModal');
}

async function saveItem() {
    const label = document.getElementById('itemLabel').value.trim();
    if (!label) { showToast('Başlık gerekli', 'error'); return; }
    const data = {
        node_id:  document.getElementById('itemNodeId').value,
        label,
        note:     document.getElementById('itemNote').value || null,
        is_done:  document.getElementById('itemIsDone').checked ? 1 : 0
    };
    try {
        if (__editingItemId) {
            await apiRequest('api/project_timeline.php?action=update_item&id=' + __editingItemId, 'PUT', data);
        } else {
            await apiRequest('api/project_timeline.php?action=add_item', 'POST', data);
        }
        closeModal('itemModal');
        await loadTimeline();
    } catch(e) { showToast(e.message, 'error'); }
}

async function deleteItem(id) {
    if (!confirm('Bu alt aşamayı silmek istediğinizden emin misiniz?')) return;
    await apiRequest('api/project_timeline.php?action=delete_item&id=' + id, 'DELETE');
    await loadTimeline();
}

document.addEventListener('DOMContentLoaded', loadTimeline);
</script>
<?php endif; // timeline tab ?>


<?php if ($activeTab === 'contract'): ?>
<?php
$contractTypeLabel = ['periodik' => 'Aylık Periyodik', 'sabit' => 'Sabit'];
$statusPayColors = [
    'beklemede' => 'bg-amber-50 text-amber-700 border-amber-200',
    'odendi'    => 'bg-emerald-50 text-emerald-700 border-emerald-200',
    'gecikti'   => 'bg-red-50 text-red-700 border-red-200',
    'iptal'     => 'bg-slate-100 text-slate-500 border-slate-200',
];
$statusPayLabels = ['beklemede' => 'Beklemede', 'odendi' => 'Ödendi', 'gecikti' => 'Gecikti', 'iptal' => 'İptal'];
?>

<!-- CONTRACT INFO CARD -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
    <!-- Sözleşme Bilgileri -->
    <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-semibold text-slate-900 flex items-center gap-2">
                <svg class="w-5 h-5 text-brand-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Sözleşme Bilgileri
            </h3>
            <button onclick="openModal('editContractModal')" class="inline-flex items-center gap-1.5 text-xs text-brand-600 hover:text-brand-700 font-medium px-3 py-1.5 rounded-lg hover:bg-brand-50 border border-brand-200 transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Düzenle
            </button>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <div>
                <p class="text-xs text-slate-500 mb-1">Sözleşme Tipi</p>
                <?php if ($project['contract_type']): ?>
                <span class="inline-flex items-center text-sm font-medium text-slate-800">
                    <?php if ($project['contract_type'] === 'periodik'): ?>
                    <span class="w-2 h-2 rounded-full bg-blue-500 mr-1.5"></span>Aylık Periyodik
                    <?php else: ?>
                    <span class="w-2 h-2 rounded-full bg-purple-500 mr-1.5"></span>Sabit
                    <?php endif; ?>
                </span>
                <?php else: ?>
                <span class="text-sm text-slate-400 italic">Tanımsız</span>
                <?php endif; ?>
            </div>
            <div>
                <p class="text-xs text-slate-500 mb-1">Süre</p>
                <?php if ($project['contract_duration']): ?>
                <span class="text-sm font-medium text-slate-800">
                    <?= $project['contract_duration'] ?> <?= $project['contract_type'] === 'periodik' ? 'ay' : 'gün' ?>
                </span>
                <?php else: ?>
                <span class="text-sm text-slate-400 italic">—</span>
                <?php endif; ?>
            </div>
            <div>
                <p class="text-xs text-slate-500 mb-1">Başlangıç</p>
                <span class="text-sm font-medium text-slate-800">
                    <?= $project['contract_start_date'] ? date('d.m.Y', strtotime($project['contract_start_date'])) : '—' ?>
                </span>
            </div>
            <div>
                <p class="text-xs text-slate-500 mb-1">Bitiş</p>
                <?php if ($project['contract_end_date']): ?>
                <?php
                    $today = new DateTime();
                    $endDt = new DateTime($project['contract_end_date']);
                    $diff  = $today->diff($endDt);
                    $daysLeft = (int)$diff->days * ($endDt >= $today ? 1 : -1);
                ?>
                <span class="text-sm font-medium <?= $daysLeft < 0 ? 'text-red-600' : ($daysLeft <= 30 ? 'text-amber-600' : 'text-slate-800') ?>">
                    <?= date('d.m.Y', strtotime($project['contract_end_date'])) ?>
                    <span class="text-xs font-normal ml-1">(<?= $daysLeft < 0 ? abs($daysLeft).' gün geçti' : $daysLeft.' gün kaldı' ?>)</span>
                </span>
                <?php else: ?>
                <span class="text-sm text-slate-400 italic">—</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Güncel Ödeme Durumu -->
    <div class="bg-white rounded-xl border border-slate-200 p-6 overflow-hidden">
        <h3 class="font-semibold text-slate-900 mb-4 flex items-center gap-2">
            <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            Güncel Ödeme
        </h3>
        <?php if (empty($payments)): ?>
        <p class="text-sm text-slate-400 italic">Henüz ödeme tanımlanmamış</p>
        <?php else: ?>
        <?php
        $today3 = new DateTime('today');
        $overduePayments = array_values(array_filter($payments, fn($p) => $p['status'] === 'gecikti'));
        $pendingPayments = array_values(array_filter($payments, fn($p) => $p['status'] === 'beklemede'));
        $paidPayments    = array_values(array_filter($payments, fn($p) => $p['status'] === 'odendi'));
        $daysUntil = null;
        if (!empty($overduePayments)) {
            $featured = $overduePayments[0];
            $cardState = 'overdue';
        } elseif (!empty($pendingPayments)) {
            usort($pendingPayments, fn($a,$b) => strcmp($a['due_date'] ?? '9999', $b['due_date'] ?? '9999'));
            $featured = $pendingPayments[0];
            if ($featured['due_date']) {
                $dueDt = new DateTime($featured['due_date']);
                $daysUntil = (int)$today3->diff($dueDt)->days * ($dueDt >= $today3 ? 1 : -1);
            }
            $cardState = ($daysUntil !== null && $daysUntil <= 7) ? 'upcoming' : 'pending';
        } elseif (!empty($paidPayments)) {
            usort($paidPayments, fn($a,$b) => strcmp($b['due_date'] ?? '', $a['due_date'] ?? ''));
            $featured = $paidPayments[0];
            $cardState = 'paid';
        } else { $featured = null; $cardState = 'none'; }
        ?>
        <?php if ($featured): ?>
        <?php
        $cardStyles = [
            'paid'     => ['border' => 'border-emerald-300 bg-emerald-50', 'icon' => 'text-emerald-500'],
            'pending'  => ['border' => 'border-slate-200 bg-slate-50',   'icon' => 'text-slate-400'],
            'upcoming' => ['border' => 'border-amber-400 bg-amber-50',   'icon' => 'text-amber-500'],
            'overdue'  => ['border' => 'border-red-400 bg-red-50',       'icon' => 'text-red-500'],
        ];
        $cs = $cardStyles[$cardState];
        ?>
        <div class="rounded-xl border-2 <?= $cs['border'] ?> p-4">
            <?php if ($cardState === 'paid'): ?>
            <div class="flex items-start gap-2 mb-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5 <?= $cs['icon'] ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <p class="text-sm font-semibold text-emerald-700">Ödemenizi yaptığınız için teşekkürler!</p>
                    <p class="text-xs text-emerald-600 mt-0.5">Son ödeme: <strong><?= htmlspecialchars($featured['period_label'] ?? ($featured['due_date'] ? date('d.m.Y', strtotime($featured['due_date'])) : '—')) ?></strong></p>
                </div>
            </div>
            <?php elseif ($cardState === 'upcoming'): ?>
            <div class="flex items-start gap-2 mb-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5 <?= $cs['icon'] ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                <div>
                    <p class="text-sm font-semibold text-amber-700">Yaklaşan ödemeniz var</p>
                    <p class="text-xs text-amber-600 mt-0.5"><?= $daysUntil === 0 ? 'Bugün son gün!' : ($daysUntil === 1 ? 'Yarın!' : $daysUntil.' gün içinde') ?><?= $featured['period_label'] ? ' — '.$featured['period_label'] : '' ?></p>
                </div>
            </div>
            <?php elseif ($cardState === 'overdue'): ?>
            <div class="flex items-start gap-2 mb-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5 <?= $cs['icon'] ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <p class="text-sm font-semibold text-red-700">Ödemeniz gecikmiştir</p>
                    <p class="text-xs text-red-600 mt-0.5">Ödeme yapmanız beklenmektedir<?= $featured['period_label'] ? ' — '.$featured['period_label'] : '' ?></p>
                </div>
            </div>
            <?php else: ?>
            <div class="flex items-start gap-2 mb-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5 <?= $cs['icon'] ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <div>
                    <p class="text-sm font-semibold text-slate-700">Yaklaşan ödeme</p>
                    <p class="text-xs text-slate-500 mt-0.5"><?= htmlspecialchars($featured['period_label'] ?? '') ?></p>
                </div>
            </div>
            <?php endif; ?>
            <div class="flex items-baseline justify-between mt-2">
                <span class="text-2xl font-bold text-slate-900"><?= number_format($featured['amount_total'], 2, ',', '.') ?> ₺</span>
                <?php if ($featured['due_date']): ?>
                <span class="text-xs text-slate-400"><?= date('d.m.Y', strtotime($featured['due_date'])) ?></span>
                <?php endif; ?>
            </div>
            <p class="text-xs text-slate-400 mt-0.5"><?= $featured['vat_enabled'] ? 'KDV dahil (%20)' : 'KDV dahil değil' ?></p>
        </div>
        <?php
        $paidCnt2  = count(array_filter($payments, fn($p) => $p['status'] === 'odendi'));
        $totalCnt2 = count(array_filter($payments, fn($p) => $p['status'] !== 'iptal'));
        $pct2      = $totalCnt2 > 0 ? round($paidCnt2/$totalCnt2*100) : 0;
        ?>
        <div class="mt-4">
            <div class="flex justify-between text-xs text-slate-400 mb-1.5">
                <span><?= $paidCnt2 ?>/<?= $totalCnt2 ?> ödeme tamamlandı</span>
                <span><?= $pct2 ?>%</span>
            </div>
            <div class="h-1.5 bg-slate-100 rounded-full overflow-hidden">
                <div class="h-full bg-emerald-500 rounded-full" style="width:<?= $pct2 ?>%"></div>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- PAYMENTS TABLE -->
<div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
    <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
        <h3 class="font-semibold text-slate-900">Ödemeler</h3>
        <div class="flex items-center gap-2">
            <?php if ($project['contract_type'] === 'periodik'): ?>
            <button onclick="openModal('setupPeriodicPaymentsModal')" class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 px-3 py-1.5 rounded-lg transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Periyodik Ödemeleri Oluştur
            </button>
            <?php endif; ?>
            <button onclick="openModal('addPaymentModal')" class="inline-flex items-center gap-1.5 text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Ödeme Ekle
            </button>
        </div>
    </div>

    <?php if (empty($payments)): ?>
    <div class="text-center py-16">
        <svg class="w-12 h-12 text-slate-200 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
        <p class="text-slate-400 text-sm">Henüz ödeme tanımlanmamış</p>
        <?php if ($project['contract_type'] === 'periodik'): ?>
        <p class="text-slate-400 text-xs mt-1">Periyodik ödemeleri otomatik oluşturabilirsiniz</p>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-200">
                    <th class="text-left px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Dönem / Tarih</th>
                    <th class="text-left px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Vade</th>
                    <th class="text-right px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">KDV Hariç</th>
                    <th class="text-right px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">KDV</th>
                    <th class="text-right px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Toplam</th>
                    <th class="text-center px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Durum</th>
                    <th class="px-4 py-3 w-20"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payments as $pay): ?>
                <?php
                    $vatAmt = $pay['vat_enabled'] ? ($pay['amount_total'] - $pay['amount_net']) : 0;
                    $dueLabel = '';
                    if ($pay['due_date']) {
                        $dueLabel = date('d.m.Y', strtotime($pay['due_date']));
                        if ($pay['grace_days'] > 0) $dueLabel .= ' <span class="text-slate-400">(+'.$pay['grace_days'].' gün)</span>';
                    }
                ?>
                <tr class="border-b border-slate-100 hover:bg-slate-50/50 transition-colors">
                    <td class="px-4 py-3">
                        <div class="font-medium text-slate-800"><?= htmlspecialchars($pay['period_label'] ?? '—') ?></div>
                        <?php if ($pay['payment_day']): ?>
                        <div class="text-xs text-slate-400">Her ayın <?= $pay['payment_day'] ?>. günü</div>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-sm text-slate-600"><?= $dueLabel ? "<span>$dueLabel</span>" : '<span class="text-slate-300">—</span>' ?></td>
                    <td class="px-4 py-3 text-right text-sm text-slate-700"><?= number_format($pay['amount_net'], 2, ',', '.') ?> ₺</td>
                    <td class="px-4 py-3 text-right text-sm text-slate-500">
                        <?php if ($pay['vat_enabled']): ?>
                        <?= number_format($vatAmt, 2, ',', '.') ?> ₺
                        <span class="text-xs text-slate-400">(%20)</span>
                        <?php else: ?>
                        <span class="text-slate-300 text-xs">KDV'siz</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-right font-semibold text-slate-900"><?= number_format($pay['amount_total'], 2, ',', '.') ?> ₺</td>
                    <td class="px-4 py-3 text-center">
                        <select onchange="updatePaymentStatus(<?= $pay['id'] ?>, this.value, this)"
                            class="text-xs font-medium rounded-full px-2.5 py-1 border cursor-pointer focus:outline-none focus:ring-2 focus:ring-brand-500 <?= $statusPayColors[$pay['status']] ?? '' ?>">
                            <?php foreach ($statusPayLabels as $sv => $sl): ?>
                            <option value="<?= $sv ?>" <?= $pay['status'] === $sv ? 'selected' : '' ?>><?= $sl ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <div class="flex items-center justify-end gap-1">
                            <button onclick="editPayment(<?= htmlspecialchars(json_encode($pay)) ?>)" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-md hover:bg-brand-50 transition-colors" title="Düzenle">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </button>
                            <button onclick="if(confirm('Bu ödemeyi silmek istediğinize emin misiniz?')) deletePayment(<?= $pay['id'] ?>)" class="p-1.5 text-slate-400 hover:text-red-500 rounded-md hover:bg-red-50 transition-colors" title="Sil">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- EDIT CONTRACT MODAL -->
<div id="editContractModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editContractModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-xl p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Sözleşme Bilgilerini Düzenle</h3>
                <button onclick="closeModal('editContractModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="editContractForm" onsubmit="submitEditContract(event)" class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Sözleşme Tipi</label>
                        <select name="contract_type" id="editContractType" onchange="updateDurationLabel()"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Seçin</option>
                            <option value="periodik" <?= ($project['contract_type'] ?? '') === 'periodik' ? 'selected' : '' ?>>Aylık Periyodik</option>
                            <option value="sabit" <?= ($project['contract_type'] ?? '') === 'sabit' ? 'selected' : '' ?>>Sabit</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Süre <span id="durationUnitLabel">(<?= $project['contract_type'] === 'sabit' ? 'gün' : 'ay' ?>)</span></label>
                        <input type="number" name="contract_duration" min="1" value="<?= htmlspecialchars($project['contract_duration'] ?? '') ?>"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
                            placeholder="Örn: 12">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlangıç Tarihi</label>
                        <input type="date" name="contract_start_date" value="<?= htmlspecialchars($project['contract_start_date'] ?? '') ?>"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
                            onchange="autoCalcEndDate()">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Bitiş Tarihi <span class="text-xs text-slate-400">(otomatik)</span></label>
                        <input type="date" name="contract_end_date" id="editContractEndDate" value="<?= htmlspecialchars($project['contract_end_date'] ?? '') ?>"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editContractModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ADD PAYMENT MODAL -->
<div id="addPaymentModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('addPaymentModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Ödeme Ekle</h3>
                <button onclick="closeModal('addPaymentModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="addPaymentForm" onsubmit="submitAddPayment(event)" class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Dönem / Açıklama</label>
                        <input type="text" name="period_label" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: Mart 2026">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ödeme Günü <span class="text-xs text-slate-400">(periodik)</span></label>
                        <input type="number" name="payment_day" min="1" max="31" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: 17">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ödeme Tarihi</label>
                        <input type="date" name="due_date" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Vade <span class="text-xs text-slate-400">(+gün)</span></label>
                        <input type="number" name="grace_days" min="0" value="0" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <!-- KDV Toggle -->
                <div class="bg-slate-50 rounded-lg p-4">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-sm font-medium text-slate-700">KDV (%20)</span>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="addVatToggle" name="vat_enabled" value="1" checked class="sr-only peer" onchange="recalcPaymentAdd()">
                            <div class="w-10 h-5 bg-slate-200 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-brand-500 rounded-full peer peer-checked:after:translate-x-5 peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-brand-600"></div>
                        </label>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-slate-500 mb-1" id="addNetLabel">KDV Hariç Tutar (₺)</label>
                            <input type="number" name="amount_net" id="addAmountNet" step="0.01" min="0" oninput="recalcPaymentAdd()"
                                class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="0.00">
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Toplam Tutar (₺)</label>
                            <input type="number" name="amount_total" id="addAmountTotal" step="0.01" min="0"
                                class="w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm bg-slate-100 focus:outline-none" readonly placeholder="0.00">
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Not <span class="text-xs text-slate-400">(isteğe bağlı)</span></label>
                    <textarea name="note" rows="2" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none" placeholder="Ödeme notu..."></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('addPaymentModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Ekle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- EDIT PAYMENT MODAL -->
<div id="editPaymentModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editPaymentModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Ödeme Düzenle</h3>
                <button onclick="closeModal('editPaymentModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="editPaymentForm" onsubmit="submitEditPayment(event)" class="space-y-4">
                <input type="hidden" id="editPaymentId">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Dönem / Açıklama</label>
                        <input type="text" id="editPeriodLabel" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ödeme Günü</label>
                        <input type="number" id="editPaymentDay" min="1" max="31" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ödeme Tarihi</label>
                        <input type="date" id="editDueDate" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Vade (+gün)</label>
                        <input type="number" id="editGraceDays" min="0" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="bg-slate-50 rounded-lg p-4">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-sm font-medium text-slate-700">KDV (%20)</span>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="editVatToggle" value="1" class="sr-only peer" onchange="recalcPaymentEdit()">
                            <div class="w-10 h-5 bg-slate-200 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-brand-500 rounded-full peer peer-checked:after:translate-x-5 peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-brand-600"></div>
                        </label>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">KDV Hariç Tutar (₺)</label>
                            <input type="number" id="editAmountNet" step="0.01" min="0" oninput="recalcPaymentEdit()"
                                class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Toplam Tutar (₺)</label>
                            <input type="number" id="editAmountTotal" step="0.01" min="0"
                                class="w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm bg-slate-100 focus:outline-none" readonly>
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Durum</label>
                    <select id="editPaymentStatus" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        <option value="beklemede">Beklemede</option>
                        <option value="odendi">Ödendi</option>
                        <option value="gecikti">Gecikti</option>
                        <option value="iptal">İptal</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Not</label>
                    <textarea id="editPaymentNote" rows="2" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none"></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editPaymentModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- SETUP PERIODIC PAYMENTS MODAL -->
<div id="setupPeriodicPaymentsModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('setupPeriodicPaymentsModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Periyodik Ödemeleri Oluştur</h3>
                <button onclick="closeModal('setupPeriodicPaymentsModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="bg-amber-50 border border-amber-200 text-amber-700 rounded-lg px-4 py-3 text-sm mb-5">
                Bu işlem mevcut ödemeleri silip yeniden oluşturacaktır. Devam etmek istiyor musunuz?
            </div>
            <form id="setupPeriodicForm" onsubmit="submitSetupPeriodic(event)" class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlangıç Ayı</label>
                        <input type="month" name="start_month" value="<?= date('Y-m', strtotime($project['contract_start_date'] ?? 'now')) ?>"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ay Sayısı</label>
                        <input type="number" name="months" min="1" max="60" value="<?= (int)($project['contract_duration'] ?? 12) ?>"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ödeme Günü</label>
                        <input type="number" name="payment_day" min="1" max="28" value="1"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: 17">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Vade (+gün)</label>
                        <input type="number" name="grace_days" min="0" value="0"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="bg-slate-50 rounded-lg p-4">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-sm font-medium text-slate-700">KDV (%20)</span>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="periodicVatToggle" name="vat_enabled" value="1" checked class="sr-only peer" onchange="recalcPeriodicTotal()">
                            <div class="w-10 h-5 bg-slate-200 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-brand-500 rounded-full peer peer-checked:after:translate-x-5 peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-brand-600"></div>
                        </label>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Aylık KDV Hariç Tutar (₺)</label>
                            <input type="number" name="amount_net" id="periodicAmountNet" step="0.01" min="0" oninput="recalcPeriodicTotal()"
                                class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="0.00">
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Aylık Toplam (₺)</label>
                            <input type="number" id="periodicAmountTotal" step="0.01" readonly
                                class="w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm bg-slate-100 focus:outline-none" placeholder="0.00">
                        </div>
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('setupPeriodicPaymentsModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Ödemeleri Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const contractType = '<?= $project['contract_type'] ?? '' ?>';

// --- Contract Edit ---
function updateDurationLabel() {
    const type = document.getElementById('editContractType').value;
    document.getElementById('durationUnitLabel').textContent = type === 'sabit' ? '(gün)' : '(ay)';
}

function autoCalcEndDate() {
    const type   = document.getElementById('editContractType').value;
    const start  = document.querySelector('[name="contract_start_date"]').value;
    const dur    = parseInt(document.querySelector('[name="contract_duration"]').value);
    if (!start || !dur || !type) return;
    const d = new Date(start);
    if (type === 'periodik') d.setMonth(d.getMonth() + dur);
    else d.setDate(d.getDate() + dur);
    document.getElementById('editContractEndDate').value = d.toISOString().slice(0, 10);
}

async function submitEditContract(e) {
    e.preventDefault();
    const f = e.target;
    const data = {
        contract_type:         f.contract_type.value,
        contract_duration:     f.contract_duration.value,
        contract_start_date:   f.contract_start_date.value,
        contract_end_date:     f.contract_end_date.value,
    };
    try {
        await apiRequest('api/projects.php?id=<?= $projectId ?>', 'PUT', data);
        showToast('Sözleşme bilgileri güncellendi');
        setTimeout(() => location.reload(), 600);
    } catch (err) { showToast(err.message, 'error'); }
}

// --- Payment Calc ---
function recalcPaymentAdd() {
    const vat = document.getElementById('addVatToggle').checked;
    const net = parseFloat(document.getElementById('addAmountNet').value) || 0;
    const total = vat ? Math.round(net * 1.20 * 100) / 100 : net;
    const totalEl = document.getElementById('addAmountTotal');
    totalEl.value = total > 0 ? total.toFixed(2) : '';
    // If no VAT, make total editable
    totalEl.readOnly = vat;
    totalEl.className = vat
        ? 'w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm bg-slate-100 focus:outline-none'
        : 'w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500';
}

function recalcPaymentEdit() {
    const vat = document.getElementById('editVatToggle').checked;
    const net = parseFloat(document.getElementById('editAmountNet').value) || 0;
    const total = vat ? Math.round(net * 1.20 * 100) / 100 : net;
    const totalEl = document.getElementById('editAmountTotal');
    totalEl.value = total > 0 ? total.toFixed(2) : '';
    totalEl.readOnly = vat;
    totalEl.className = vat
        ? 'w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm bg-slate-100 focus:outline-none'
        : 'w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500';
}

function recalcPeriodicTotal() {
    const vat = document.getElementById('periodicVatToggle').checked;
    const net = parseFloat(document.getElementById('periodicAmountNet').value) || 0;
    const total = vat ? Math.round(net * 1.20 * 100) / 100 : net;
    document.getElementById('periodicAmountTotal').value = total > 0 ? total.toFixed(2) : '';
}

// --- Add Payment ---
async function submitAddPayment(e) {
    e.preventDefault();
    const f = e.target;
    const vatEnabled = f.vat_enabled.checked ? 1 : 0;
    const amountNet  = parseFloat(f.amount_net.value) || 0;
    const amountTotal = vatEnabled
        ? Math.round(amountNet * 1.20 * 100) / 100
        : (parseFloat(f.amount_total.value) || amountNet);
    const data = {
        project_id:   <?= $projectId ?>,
        period_label: f.period_label.value,
        payment_day:  f.payment_day.value || null,
        due_date:     f.due_date.value || null,
        grace_days:   parseInt(f.grace_days.value) || 0,
        vat_enabled:  vatEnabled,
        amount_net:   amountNet,
        amount_total: amountTotal,
        note:         f.note.value,
    };
    try {
        await apiRequest('api/payments.php', 'POST', data);
        showToast('Ödeme eklendi');
        setTimeout(() => location.reload(), 600);
    } catch (err) { showToast(err.message, 'error'); }
}

// --- Edit Payment ---
function editPayment(pay) {
    document.getElementById('editPaymentId').value    = pay.id;
    document.getElementById('editPeriodLabel').value  = pay.period_label || '';
    document.getElementById('editPaymentDay').value   = pay.payment_day || '';
    document.getElementById('editDueDate').value      = pay.due_date || '';
    document.getElementById('editGraceDays').value    = pay.grace_days || 0;
    document.getElementById('editVatToggle').checked  = pay.vat_enabled == 1;
    document.getElementById('editAmountNet').value    = parseFloat(pay.amount_net).toFixed(2);
    document.getElementById('editAmountTotal').value  = parseFloat(pay.amount_total).toFixed(2);
    document.getElementById('editPaymentStatus').value = pay.status;
    document.getElementById('editPaymentNote').value  = pay.note || '';
    recalcPaymentEdit();
    openModal('editPaymentModal');
}

async function submitEditPayment(e) {
    e.preventDefault();
    const id = document.getElementById('editPaymentId').value;
    const vatEnabled = document.getElementById('editVatToggle').checked ? 1 : 0;
    const amountNet  = parseFloat(document.getElementById('editAmountNet').value) || 0;
    const amountTotal = vatEnabled
        ? Math.round(amountNet * 1.20 * 100) / 100
        : (parseFloat(document.getElementById('editAmountTotal').value) || amountNet);
    const data = {
        period_label: document.getElementById('editPeriodLabel').value,
        payment_day:  document.getElementById('editPaymentDay').value || null,
        due_date:     document.getElementById('editDueDate').value || null,
        grace_days:   parseInt(document.getElementById('editGraceDays').value) || 0,
        vat_enabled:  vatEnabled,
        amount_net:   amountNet,
        amount_total: amountTotal,
        status:       document.getElementById('editPaymentStatus').value,
        note:         document.getElementById('editPaymentNote').value,
    };
    try {
        await apiRequest('api/payments.php?id=' + id, 'PUT', data);
        showToast('Ödeme güncellendi');
        setTimeout(() => location.reload(), 600);
    } catch (err) { showToast(err.message, 'error'); }
}

async function updatePaymentStatus(id, status, el) {
    const originalClass = el.className;
    try {
        await apiRequest('api/payments.php?id=' + id, 'PUT', { status });
        const colors = {
            'beklemede': 'bg-amber-50 text-amber-700 border-amber-200',
            'odendi':    'bg-emerald-50 text-emerald-700 border-emerald-200',
            'gecikti':   'bg-red-50 text-red-700 border-red-200',
            'iptal':     'bg-slate-100 text-slate-500 border-slate-200',
        };
        el.className = el.className.replace(/bg-\S+|text-\S+|border-\S+/g, '').trim();
        el.className += ' ' + (colors[status] || '');
        showToast('Durum güncellendi');
    } catch (err) { showToast(err.message, 'error'); }
}

async function deletePayment(id) {
    try {
        await apiRequest('api/payments.php?id=' + id, 'DELETE');
        showToast('Ödeme silindi');
        setTimeout(() => location.reload(), 500);
    } catch (err) { showToast(err.message, 'error'); }
}

// --- Setup Periodic ---
async function submitSetupPeriodic(e) {
    e.preventDefault();
    const f = e.target;
    const startMonth = f.start_month.value; // "2026-01"
    const months     = parseInt(f.months.value);
    const payDay     = parseInt(f.payment_day.value) || 1;
    const graceDays  = parseInt(f.grace_days.value) || 0;
    const vatEnabled = f.vat_enabled.checked ? 1 : 0;
    const amountNet  = parseFloat(f.amount_net.value) || 0;
    const amountTotal = vatEnabled ? Math.round(amountNet * 1.20 * 100) / 100 : amountNet;

    const trMonths = ['Ocak','Şubat','Mart','Nisan','Mayıs','Haziran','Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];
    const payments = [];

    for (let i = 0; i < months; i++) {
        const d = new Date(startMonth + '-01');
        d.setMonth(d.getMonth() + i);
        const year  = d.getFullYear();
        const month = d.getMonth(); // 0-indexed
        const day   = Math.min(payDay, new Date(year, month + 1, 0).getDate());
        const dueDate = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        payments.push({
            payment_day:  payDay,
            grace_days:   graceDays,
            amount_net:   amountNet,
            vat_enabled:  vatEnabled,
            amount_total: amountTotal,
            due_date:     dueDate,
            period_label: trMonths[month] + ' ' + year,
        });
    }

    try {
        await apiRequest('api/payments.php', 'POST', { action: 'bulk_create', project_id: <?= $projectId ?>, payments });
        showToast(months + ' ödeme oluşturuldu');
        setTimeout(() => location.reload(), 600);
    } catch (err) { showToast(err.message, 'error'); }
}
</script>

<?php endif; // contract tab ?>
<?php if ($isSeoTeam && !empty($availableTemplates)): ?>
<!-- Şablon Uygula Modal — tek tıkla onay -->
<div id="applyTplModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('applyTplModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-semibold text-slate-900">Şablon Uygula</h3>
                <button onclick="closeModal('applyTplModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Şablon listesi -->
            <div class="space-y-2 max-h-80 overflow-y-auto">
                <?php foreach ($availableTemplates as $tpl): ?>
                <div class="flex items-center justify-between p-3 border border-slate-200 rounded-lg hover:border-brand-300 hover:bg-brand-50/30 transition-colors group">
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-semibold text-slate-800"><?= htmlspecialchars($tpl['name']) ?></p>
                        <p class="text-xs text-slate-400 mt-0.5">
                            <?= htmlspecialchars($tpl['type_name'] ?? 'Genel') ?>
                            <?php if ($tpl['milestone_count'] > 0): ?>
                            &middot; <span class="text-brand-500"><?= $tpl['milestone_count'] ?> milestone</span>
                            <?php endif; ?>
                            &middot; <?= $tpl['task_count'] ?> görev
                        </p>
                    </div>
                    <button onclick="applyTemplate(<?= $tpl['id'] ?>, '<?= addslashes(htmlspecialchars($tpl['name'])) ?>', <?= $tpl['task_count'] ?>, <?= $tpl['milestone_count'] ?>)"
                        class="ml-3 px-3 py-1.5 text-xs font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors opacity-0 group-hover:opacity-100 flex-shrink-0">
                        Uygula
                    </button>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-100">
                <p class="text-xs text-slate-400">Şablon uygulandığında tüm görevler ve milestone'lar projeye aktarılır. İstemediğinizi sonradan silebilirsiniz.</p>
            </div>
        </div>
    </div>
</div>

<!-- Onay Modal -->
<div id="confirmTplModal" class="fixed inset-0 z-[60] hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/40 backdrop-blur-sm"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-sm p-5">
            <div class="text-center mb-5">
                <div class="w-12 h-12 bg-brand-50 rounded-full flex items-center justify-center mx-auto mb-3">
                    <svg class="w-6 h-6 text-brand-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                </div>
                <p class="text-sm font-semibold text-slate-900" id="confirmTplTitle"></p>
                <p class="text-xs text-slate-400 mt-1" id="confirmTplDesc"></p>
            </div>
            <div class="flex gap-2">
                <button onclick="closeModal('confirmTplModal')" class="flex-1 px-4 py-2 text-xs font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                <button onclick="confirmApply()" id="confirmApplyBtn" class="flex-1 px-4 py-2 text-xs font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Uygula</button>
            </div>
        </div>
    </div>
</div>

<script>
let _pendingTplId = null;

function openApplyTplModal() {
    openModal('applyTplModal');
}

function applyTemplate(tplId, tplName, taskCount, msCount) {
    _pendingTplId = tplId;
    document.getElementById('confirmTplTitle').textContent = '"' + tplName + '" uygulanacak';
    let desc = taskCount + ' görev projeye eklenecek';
    if (msCount > 0) desc += ', ' + msCount + ' yeni milestone oluşturulacak';
    document.getElementById('confirmTplDesc').textContent = desc + '. Devam edilsin mi?';
    openModal('confirmTplModal');
}

async function confirmApply() {
    if (!_pendingTplId) return;
    const btn = document.getElementById('confirmApplyBtn');
    btn.textContent = 'Uygulanıyor...';
    btn.disabled = true;

    try {
        const res = await apiRequest('api/apply_template.php', 'POST', {
            project_id:  <?= $projectId ?>,
            template_id: _pendingTplId,
        });
        showToast(res.created + ' görev eklendi' + (res.milestones > 0 ? ', ' + res.milestones + ' milestone oluşturuldu' : '') + '!');
        closeModal('confirmTplModal');
        closeModal('applyTplModal');
        setTimeout(() => location.reload(), 600);
    } catch(err) {
        showToast(err.message, 'error');
        btn.textContent = 'Uygula';
        btn.disabled = false;
    }
}
</script>
<?php endif; ?>



<?php if ($activeTab === 'gsc' && $project['gsc_enabled']): ?>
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
<?php endif; // gsc tab ?>



<?php if ($isSeoTeam): ?>
<!-- Create Milestone Modal -->
<div id="createMilestoneModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createMilestoneModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <div>
                    <h3 class="text-lg font-semibold text-slate-900">Yeni Milestone</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Bu noktaya kadar olan tüm görevler bu milestone'a dahil olacak</p>
                </div>
                <button onclick="closeModal('createMilestoneModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form onsubmit="submitCreateMilestone(event)" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlık *</label>
                    <input type="text" id="msTitle" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: Teknik SEO Altyapısı Güçlendirildi">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Açıklama <span class="text-xs text-slate-400">(opsiyonel)</span></label>
                    <textarea id="msDesc" rows="4" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none" placeholder="Bu aşamada yapılan çalışmaları özetleyin..."></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('createMilestoneModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Milestone Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Milestone Modal -->
<!-- Milestone Klonlama Modal -->
<div id="cloneMilestoneModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('cloneMilestoneModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Milestone'ı Klonla</h3>
                <button onclick="closeModal('cloneMilestoneModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <div class="space-y-4">
                <input type="hidden" id="cloneMsSourceId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Yeni Milestone Başlığı</label>
                    <input type="text" id="cloneMsTitle" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <p class="text-xs text-slate-500">Milestone içindeki tüm görevler yeni milestone'a kopyalanacak.</p>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('cloneMilestoneModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="button" onclick="submitCloneMilestone()" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Klonla</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Toplu Hedef Sayfa Değiştirme Modal -->
<div id="bulkTargetPageModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('bulkTargetPageModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-slate-900">Toplu Hedef Sayfa Değiştir</h3>
                <button onclick="closeModal('bulkTargetPageModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Yeni Hedef Sayfa</label>
                    <select id="bulkTargetPageSelect" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        <option value="">Site Geneli (Hedef sayfa yok)</option>
                        <?php foreach ($targetPages as $tp):
                            $tpSlug = parse_url($tp['url'], PHP_URL_PATH) ?: $tp['url'];
                        ?>
                        <option value="<?= $tp['id'] ?>"><?= htmlspecialchars($tpSlug) ?> (<?= htmlspecialchars($tp['keyword']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="text-sm font-medium text-slate-700">Görevleri Seç</label>
                        <button type="button" onclick="toggleSelectAllBulk()" class="text-xs text-brand-600 hover:underline" id="selectAllBulkBtn">Tümünü Seç</button>
                    </div>
                    <div id="bulkTaskList" class="space-y-1 max-h-56 overflow-y-auto border border-slate-200 rounded-lg p-2"></div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('bulkTargetPageModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="button" onclick="submitBulkTargetPage()" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Uygula</button>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="editMilestoneModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editMilestoneModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Milestone Düzenle</h3>
                <button onclick="closeModal('editMilestoneModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form onsubmit="submitEditMilestone(event)" class="space-y-4">
                <input type="hidden" id="editMsId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlık *</label>
                    <input type="text" id="editMsTitle" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Açıklama</label>
                    <textarea id="editMsDesc" rows="3" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none"></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Bitiş Tarihi</label>
                    <input type="date" id="editMsDueDate" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editMilestoneModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
// --- Görev Süresi Inline Edit ---
var _durPopup = null;

function openDurationEdit(taskId, currentVal) {
    closeDurationEdit();
    var badge = document.getElementById('dur-badge-' + taskId);
    if (!badge) return;

    var popup = document.createElement('div');
    popup.id  = 'dur-popup';
    popup.className = 'fixed z-50 bg-white border border-slate-200 rounded-xl shadow-lg p-3 flex items-center gap-2';
    popup.style.cssText = 'min-width:160px';
    popup.onclick = function(e) { e.stopPropagation(); };

    var input = document.createElement('input');
    input.type = 'number';
    input.min  = '1';
    input.placeholder = 'Dakika';
    input.value = currentVal || '';
    input.className = 'w-20 px-2 py-1 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-500';

    var label = document.createElement('span');
    label.textContent = 'dk';
    label.className = 'text-xs text-slate-400';

    var btn = document.createElement('button');
    btn.textContent = '✓';
    btn.className = 'px-2 py-1 text-xs font-bold text-white bg-brand-600 hover:bg-brand-700 rounded-lg transition-colors';
    btn.onclick = function() { saveDuration(taskId, input.value); };

    input.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') saveDuration(taskId, input.value);
        if (e.key === 'Escape') closeDurationEdit();
    });

    popup.appendChild(input);
    popup.appendChild(label);
    popup.appendChild(btn);
    document.body.appendChild(popup);
    _durPopup = popup;

    // Pozisyon — badge'in altına, scroll'u hesaba kat
    var rect = badge.getBoundingClientRect();
    popup.style.top  = (rect.bottom + window.scrollY + 6) + 'px';
    popup.style.left = Math.min(rect.left + window.scrollX, window.innerWidth - 200) + 'px';
    popup.style.position = 'absolute';
    document.body.style.position = 'relative';
    input.focus();
    input.select();
}

function closeDurationEdit() {
    if (_durPopup) { _durPopup.remove(); _durPopup = null; }
}

async function saveDuration(taskId, val) {
    closeDurationEdit();
    var minutes = val === '' ? null : parseInt(val);
    try {
        await apiRequest('api/tasks.php?id=' + taskId, 'PUT', { duration_minutes: minutes });
        // Badge güncelle
        var badge = document.getElementById('dur-badge-' + taskId);
        if (badge) {
            var span = badge.querySelector('span');
            if (span) span.textContent = minutes ? minutes + ' dk' : '—';
            if (minutes) badge.classList.remove('text-slate-400');
        }
        showToast('Süre kaydedildi');
    } catch(e) {
        showToast('Kaydedilemedi', 'error');
    }
}

document.addEventListener('click', function() { closeDurationEdit(); });

// --- Okunmamış Yorum Bildirimleri ---
(function initUnreadPolling() {
    var _projectId = <?= $projectId ?>;
    var _csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // Milestone → görev listesi haritası (badge toplamı için)
    var _msTaskMap = {};
    document.querySelectorAll('.milestone-block[data-ms-id]').forEach(function(ms) {
        var msId = ms.dataset.msId;
        var taskIds = Array.from(ms.querySelectorAll('.task-row[data-id]')).map(function(r) { return parseInt(r.dataset.id); });
        _msTaskMap[msId] = taskIds;
    });

    function updateBadges(counts) {
        // Görev badge'leri
        document.querySelectorAll('.unread-badge').forEach(function(badge) {
            var taskId = badge.id.replace('unread-badge-', '');
            var count  = counts[taskId] || 0;
            if (count > 0) {
                badge.querySelector('.badge-count').textContent = count;
                badge.classList.remove('hidden');
                badge.classList.add('inline-flex');
            } else {
                badge.classList.add('hidden');
                badge.classList.remove('inline-flex');
            }
        });

        // Milestone badge'leri
        document.querySelectorAll('.ms-unread-badge').forEach(function(badge) {
            var msId = badge.id.replace('ms-unread-', '');
            var taskIds = _msTaskMap[msId] || [];
            var total = taskIds.reduce(function(sum, tid) { return sum + (counts[tid] || 0); }, 0);
            if (total > 0) {
                var taskCount = taskIds.filter(function(tid) { return (counts[tid] || 0) > 0; }).length;
                badge.querySelector('.ms-badge-count').textContent = total;
                badge.classList.remove('hidden');
                badge.classList.add('inline-flex');
            } else {
                badge.classList.add('hidden');
                badge.classList.remove('inline-flex');
            }
        });
    }

    function fetchUnread() {
        fetch('api/task_comments.php?unread_counts=1&project_id=' + _projectId, {
            headers: { 'X-CSRF-Token': _csrf }
        })
        .then(function(r) { return r.json(); })
        .then(function(data) { if (data.counts) updateBadges(data.counts); })
        .catch(function() {});
    }

    // İlk yükleme
    fetchUnread();
    // 30 saniyede bir kontrol
    setInterval(fetchUnread, 30000);

    // Global: bir görev okunduğunda milestone badge güncelle
    window.updateMsBadgeForTask = function(taskId) {
        setTimeout(fetchUnread, 500);
    };
})();

// --- Milestone Toggle (localStorage hafızalı) ---
var _msStorageKey = 'ms_hidden_<?= $projectId ?>';

function _getMsHidden() {
    try { return JSON.parse(localStorage.getItem(_msStorageKey) || '[]'); } catch(e) { return []; }
}
function _setMsHidden(arr) {
    localStorage.setItem(_msStorageKey, JSON.stringify(arr));
}

function _applyMsState(msId, hidden) {
    var tasks  = document.getElementById('ms-tasks-' + msId);
    var btn    = document.getElementById('toggle-btn-' + msId);
    var knob   = document.getElementById('toggle-knob-' + msId);
    if (tasks) tasks.classList.toggle('hidden', hidden);
    if (btn)   btn.style.background = hidden ? 'rgba(255,255,255,0.15)' : 'rgba(255,255,255,0.35)';
    if (knob)  knob.classList.toggle('translate-x-4', !hidden);
    if (knob)  knob.classList.toggle('translate-x-0.5', hidden);
}

// --- Milestone Tamamlandı Toggle ---
// ── Milestone Klonlama ───────────────────────────────────────────
function openCloneMilestoneModal(msId, title) {
    document.getElementById('cloneMsSourceId').value = msId;
    document.getElementById('cloneMsTitle').value = title + ' (Kopya)';
    openModal('cloneMilestoneModal');
    setTimeout(() => document.getElementById('cloneMsTitle').select(), 100);
}

async function submitCloneMilestone() {
    const srcId = document.getElementById('cloneMsSourceId').value;
    const title = document.getElementById('cloneMsTitle').value.trim();
    if (!title) { alert('Başlık gereklidir'); return; }
    try {
        const res = await apiRequest('api/milestones.php?action=clone', 'POST', { milestone_id: parseInt(srcId), title });
        showToast(res.task_count + ' görevle birlikte klonlandı');
        closeModal('cloneMilestoneModal');
        setTimeout(() => location.reload(), 600);
    } catch(e) { showToast(e.message, 'error'); }
}

// ── Toplu Hedef Sayfa Değiştirme ─────────────────────────────────
var _bulkMsId = null;
var _bulkChoices = null;

function openBulkTargetPageModal(msId) {
    _bulkMsId = msId;
    // Görev listesini doldur
    const taskList = document.getElementById('bulkTaskList');
    const rows = document.querySelectorAll('#ms-block-' + msId + ' .task-row');
    taskList.innerHTML = '';
    if (rows.length === 0) {
        taskList.innerHTML = "<p class='text-xs text-slate-400 text-center py-3'>Bu milestone’da görev yok</p>";
    } else {
        rows.forEach(function(row) {
            const id = row.dataset.id;
            const titleEl = row.querySelector('.task-title, td .font-medium, td:nth-child(2) span, td:nth-child(2)');
            const title = titleEl ? titleEl.textContent.trim() : 'Görev #' + id;
            const div = document.createElement('label');
            div.className = 'flex items-center gap-2 px-2 py-1.5 rounded hover:bg-slate-50 cursor-pointer';
            div.innerHTML = '<input type="checkbox" class="bulk-task-cb rounded" value="' + id + '" checked> <span class="text-xs text-slate-700 truncate">' + title + '</span>';
            taskList.appendChild(div);
        });
    }
    // Choices.js init
    openModal('bulkTargetPageModal');
    setTimeout(function() {
        var el = document.getElementById('bulkTargetPageSelect');
        if (el && !el._bulkChoices) {
            el._bulkChoices = new Choices(el, {
                searchEnabled: true,
                searchPlaceholderValue: 'URL veya anahtar kelime ara...',
                itemSelectText: '',
                noResultsText: 'Sonuç bulunamadı',
                shouldSort: false,
                allowHTML: false,
            });
        }
    }, 50);
}

function toggleSelectAllBulk() {
    const cbs = document.querySelectorAll('.bulk-task-cb');
    const allChecked = Array.from(cbs).every(cb => cb.checked);
    cbs.forEach(cb => cb.checked = !allChecked);
    document.getElementById('selectAllBulkBtn').textContent = allChecked ? 'Tümünü Seç' : 'Seçimi Kaldır';
}

async function submitBulkTargetPage() {
    const tpVal = document.getElementById('bulkTargetPageSelect').value;
    const selected = Array.from(document.querySelectorAll('.bulk-task-cb:checked')).map(cb => cb.value);
    if (selected.length === 0) { alert('En az bir görev seçin'); return; }
    try {
        await Promise.all(selected.map(id =>
            apiRequest('api/tasks.php?id=' + id, 'PUT', { target_page_id: tpVal || null })
        ));
        showToast(selected.length + ' görev güncellendi');
        closeModal('bulkTargetPageModal');
        setTimeout(() => location.reload(), 600);
    } catch(e) { showToast(e.message, 'error'); }
}

async function toggleMilestoneDone(msId, isDone) {
    try {
        await apiRequest('api/milestones.php?id=' + msId, 'PUT', { is_done: isDone });
        // Sayfayı yenile — ikon ve stil güncellensin
        location.reload();
    } catch(e) {
        showToast('Kaydedilemedi', 'error');
    }
}

function toggleMilestone(msId) {
    var hidden = _getMsHidden();
    var idx    = hidden.indexOf(msId);
    var isNowHidden = idx === -1;
    if (isNowHidden) hidden.push(msId); else hidden.splice(idx, 1);
    _setMsHidden(hidden);
    _applyMsState(msId, isNowHidden);
}

// Sayfa yüklenince localStorage'dan durumu uygula (tasks)
(function() {
    var hidden = _getMsHidden();
    hidden.forEach(function(msId) { _applyMsState(msId, true); });
})();

// Firma görevleri toggle - localStorage
var _ctMsStorageKey = 'ct_ms_hidden_<?= $projectId ?>';
function _getCtMsHidden() {
    try { return JSON.parse(localStorage.getItem(_ctMsStorageKey) || '[]'); } catch(e) { return []; }
}
function _setCtMsHidden(arr) { localStorage.setItem(_ctMsStorageKey, JSON.stringify(arr)); }
function _applyCtMsState(msId, hidden) {
    var body = document.getElementById('ct-ms-body-' + msId);
    var btn  = document.getElementById('ct-toggle-btn-' + msId);
    var knob = document.getElementById('ct-toggle-knob-' + msId);
    if (body) body.classList.toggle('hidden', hidden);
    if (btn)  btn.style.background = hidden ? 'rgba(255,255,255,0.15)' : 'rgba(255,255,255,0.3)';
    if (knob) { knob.style.transform = hidden ? 'translateX(2px)' : 'translateX(18px)'; }
}

// Sayfa yüklenince firma sekmesi durumu uygula
(function() {
    var hidden = _getCtMsHidden();
    hidden.forEach(function(msId) { _applyCtMsState(msId, true); });
})();

function toggleCtMilestone(msId) {
    var hidden = _getCtMsHidden();
    var idx = hidden.indexOf(msId);
    var isNowHidden = idx === -1;
    if (isNowHidden) hidden.push(msId); else hidden.splice(idx, 1);
    _setCtMsHidden(hidden);
    _applyCtMsState(msId, isNowHidden);
}

// --- Milestone Sürükle-Bırak Sıralaması ---
(function initMilestoneSortable() {
    function bindSortable(container) {
        if (!container || typeof Sortable === 'undefined') return;
        if (container._msSortable) return;
        container._msSortable = true;
        Sortable.create(container, {
            animation: 150,
            handle: '.ms-drag-handle',
            draggable: '.milestone-block',
            ghostClass: 'opacity-40',
            onEnd: async function() {
                var blocks = container.querySelectorAll('.milestone-block[data-ms-id]');
                var order  = Array.from(blocks).map(function(el, i) {
                    return { id: parseInt(el.dataset.msId), sort_order: i };
                });
                try {
                    await apiRequest('api/milestones.php?action=reorder', 'POST', { order: order });
                    showToast('Sıralama kaydedildi');
                } catch(e) {
                    showToast('Sıralama kaydedilemedi', 'error');
                }
            }
        });
    }
    bindSortable(document.getElementById('taskTableWrap'));
    bindSortable(document.getElementById('ctMilestoneWrap'));
})();

function openEditMilestoneModal(ms) {
    document.getElementById('editMsId').value       = ms.id;
    document.getElementById('editMsTitle').value    = ms.title;
    document.getElementById('editMsDesc').value     = ms.description || '';
    document.getElementById('editMsDueDate').value  = ms.due_date || '';
    openModal('editMilestoneModal');
}

async function submitCreateMilestone(e) {
    e.preventDefault();
    try {
        await apiRequest('api/milestones.php', 'POST', {
            project_id:  projectId,
            title:       document.getElementById('msTitle').value,
            description: document.getElementById('msDesc').value,
        });
        showToast('Milestone oluşturuldu');
        setTimeout(() => location.reload(), 500);
    } catch(err) { showToast(err.message, 'error'); }
}

async function submitEditMilestone(e) {
    e.preventDefault();
    const id = document.getElementById('editMsId').value;
    try {
        await apiRequest('api/milestones.php?id=' + id, 'PUT', {
            title:       document.getElementById('editMsTitle').value,
            due_date:    document.getElementById('editMsDueDate').value || null,
            description: document.getElementById('editMsDesc').value,
        });
        showToast('Milestone güncellendi');
        setTimeout(() => location.reload(), 500);
    } catch(err) { showToast(err.message, 'error'); }
}

async function deleteMilestone(id) {
    try {
        await apiRequest('api/milestones.php?id=' + id, 'DELETE');
        showToast('Milestone silindi');
        setTimeout(() => location.reload(), 500);
    } catch(err) { showToast(err.message, 'error'); }
}
</script>

<!-- Metrik Modal -->
<?php if ($isSeoTeam): ?>
<div id="metricModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('metricModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-sm p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 id="metricModalTitle" class="text-base font-semibold text-slate-900">Veri Ekle</h3>
                <button onclick="closeModal('metricModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form onsubmit="submitMetric(event)" class="space-y-3">
                <input type="hidden" id="metricId">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Etiket *</label>
                    <input type="text" id="metricLabel" required placeholder="ör: Title etiketi optimize edildi"
                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Birim <span class="text-slate-400">(opsiyonel)</span></label>
                    <input type="text" id="metricTarget" placeholder="ör: sayfa, adet, URL"
                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <p class="text-xs text-slate-400 mt-1">Değerler giriş ekleyerek otomatik toplanır</p>
                </div>
                <label class="flex items-center gap-2 cursor-pointer pt-1">
                    <div class="relative">
                        <input type="checkbox" id="metricShowOnOverview" class="sr-only peer">
                        <div class="w-8 h-4 bg-slate-200 rounded-full peer peer-checked:bg-brand-500 transition-colors"></div>
                        <div class="absolute top-0.5 left-0.5 w-3 h-3 bg-white rounded-full shadow transition-transform peer-checked:translate-x-4"></div>
                    </div>
                    <span class="text-xs text-slate-600">Özet sekmesinde göster</span>
                </label>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeModal('metricModal')" class="px-3 py-2 text-xs font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                    <button type="submit" class="px-4 py-2 text-xs font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
// ─── Proje Metrikleri ─────────────────────────────────────────────
function openMetricModal(metric) {
    document.getElementById('metricModalTitle').textContent = metric ? 'Veriyi Düzenle' : 'Veri Ekle';
    document.getElementById('metricId').value         = metric?.id || '';
    document.getElementById('metricLabel').value      = metric?.label || '';
    document.getElementById('metricTarget').value     = metric?.target_value ?? '';
    document.getElementById('metricShowOnOverview').checked = metric ? !!parseInt(metric.show_on_overview) : false;
    openModal('metricModal');
}

async function submitMetric(e) {
    e.preventDefault();
    const id   = document.getElementById('metricId').value;
    const data = {
        project_id:       <?= $projectId ?>,
        label:            document.getElementById('metricLabel').value,
        target_value:     document.getElementById('metricTarget').value.trim() || null,
        show_on_overview: document.getElementById('metricShowOnOverview').checked ? 1 : 0,
    };
    try {
        if (id) {
            await apiRequest('api/project_metrics.php?id=' + id, 'PUT', data);
            showToast('Güncellendi');
        } else {
            await apiRequest('api/project_metrics.php', 'POST', data);
            showToast('Eklendi');
        }
        closeModal('metricModal');
        setTimeout(() => location.reload(), 400);
    } catch(err) { showToast(err.message, 'error'); }
}

async function deleteMetric(id) {
    if (!confirm('Bu veriyi silmek istiyor musunuz?')) return;
    try {
        await apiRequest('api/project_metrics.php?id=' + id, 'DELETE');
        document.getElementById('metric-row-' + id)?.remove();
        showToast('Silindi');
    } catch(err) { showToast(err.message, 'error'); }
}

async function toggleMetricOverview(id, btn) {
    const current = parseInt(btn.dataset.active);
    const newVal  = current ? 0 : 1;
    try {
        await apiRequest('api/project_metrics.php?id=' + id, 'PUT', { show_on_overview: newVal });
        btn.dataset.active = newVal;
        btn.classList.toggle('bg-brand-500', !!newVal);
        btn.classList.toggle('bg-slate-200', !newVal);
        btn.querySelector('span').classList.toggle('translate-x-4', !!newVal);
        showToast(newVal ? 'Özette gösterilecek' : 'Özetten kaldırıldı');
    } catch(err) { showToast(err.message, 'error'); }
}

// ─── Metrik Giriş & Geçmiş ────────────────────────────────────────
let _entryMetric = null;
let _historyMetric = null;

function openAddEntryModal(metricData) {
    _entryMetric = metricData;
    document.getElementById('entryMetricLabel').textContent = metricData.label;
    document.getElementById('entryAmount').value = '';
    document.getElementById('entryNote').value = '';
    document.getElementById('entryDate').value = new Date().toISOString().split('T')[0];
    // Mevcut ay varsa default doldur
    if (metricData.current_month) {
        document.getElementById('entryMonthInfo').textContent = metricData.current_month + ". Aya eklenecek";
        document.getElementById('entryMonthInfo').classList.remove('hidden');
    } else {
        document.getElementById('entryMonthInfo').classList.add('hidden');
    }
    openModal('addEntryModal');
    setTimeout(() => document.getElementById('entryAmount').focus(), 100);
}

async function submitAddEntry(e) {
    e.preventDefault();
    const amount = parseInt(document.getElementById('entryAmount').value);
    if (!amount || amount <= 0) { showToast('Geçerli bir miktar girin', 'error'); return; }
    try {
        const res = await apiRequest('api/metric_history.php', 'POST', {
            metric_id:   _entryMetric.id,
            amount:      amount,
            work_month:  _entryMetric.current_month || null,
            note:        document.getElementById('entryNote').value,
            recorded_at: document.getElementById('entryDate').value,
        });
        showToast('+' + amount.toLocaleString() + ' eklendi');
        closeModal('addEntryModal');
        setTimeout(() => location.reload(), 400);
    } catch(err) { showToast(err.message, 'error'); }
}

async function openHistoryModal(metricData) {
    _historyMetric = metricData;
    document.getElementById('historyMetricLabel').textContent = metricData.label;
    document.getElementById('historyBody').innerHTML = '<tr><td colspan="4" class="text-center py-8 text-slate-300">Yükleniyor...</td></tr>';
    openModal('historyModal');
    try {
        const res = await apiRequest('api/metric_history.php?metric_id=' + metricData.id, 'GET');
        renderHistory(res.history, res.by_month);
    } catch(err) {
        document.getElementById('historyBody').innerHTML = '<tr><td colspan="4" class="text-center py-6 text-red-400">Yüklenemedi</td></tr>';
    }
}

function renderHistory(history, byMonth) {
    const tbody = document.getElementById('historyBody');
    if (!history.length) {
        tbody.innerHTML = '<tr><td colspan="4" class="text-center py-10 text-slate-300">Henüz giriş yok</td></tr>';
        return;
    }
    // Ay başlıklarıyla grupla
    let currentMonth = null;
    let html = '';
    for (const h of history) {
        const mo = h.work_month;
        if (mo !== currentMonth) {
            currentMonth = mo;
            const monthTotal = byMonth[mo] || 0;
            html += `<tr class="bg-slate-50">
                <td colspan="3" class="px-4 py-1.5 text-xs font-bold text-slate-500 uppercase tracking-wide">
                    ${mo ? mo + '. Ay' : 'Ay belirtilmemiş'} <span class="font-normal text-slate-400 ml-1">Toplam: ${monthTotal.toLocaleString('tr')}</span>
                </td>
                <td class="px-4 py-1.5"></td>
            </tr>`;
        }
        const dateStr = h.recorded_at ? new Date(h.recorded_at).toLocaleDateString('tr-TR') : '—';
        html += `<tr class="border-t border-slate-100 hover:bg-slate-50 group">
            <td class="px-4 py-2.5 text-sm font-bold text-slate-800 tabular-nums">+${parseInt(h.amount).toLocaleString('tr')}</td>
            <td class="px-4 py-2.5 text-xs text-slate-500">${h.note || '<span class="text-slate-300">—</span>'}</td>
            <td class="px-4 py-2.5 text-xs text-slate-400">${dateStr} ${h.user_name ? '<span class="text-slate-300">·</span> ' + h.user_name : ''}</td>
            <td class="px-4 py-2.5 text-right">
                ${window._isSeoTeam ? `<button onclick="deleteHistoryEntry(${h.id})" class="opacity-0 group-hover:opacity-100 text-slate-300 hover:text-red-500 transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>` : ''}
            </td>
        </tr>`;
    }
    tbody.innerHTML = html;
}

async function deleteHistoryEntry(id) {
    if (!confirm('Bu kaydı silmek istiyor musunuz? Genel toplam otomatik güncellenecek.')) return;
    try {
        await apiRequest('api/metric_history.php?id=' + id, 'DELETE');
        showToast('Silindi');
        openHistoryModal(_historyMetric); // geçmişi yenile
        setTimeout(() => location.reload(), 800);
    } catch(err) { showToast(err.message, 'error'); }
}
</script>

<!-- Giriş Ekle Modalı -->
<?php if ($isSeoTeam): ?>
<div id="addEntryModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('addEntryModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-sm p-5">
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-base font-semibold text-slate-900">Giriş Ekle</h3>
                <button onclick="closeModal('addEntryModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <p id="entryMetricLabel" class="text-xs text-brand-600 font-medium mb-4 truncate"></p>
            <form onsubmit="submitAddEntry(event)" class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Eklenen Miktar *</label>
                    <input type="number" id="entryAmount" required min="1" placeholder="ör: 10"
                        class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xl font-bold text-slate-800 focus:outline-none focus:ring-2 focus:ring-brand-500 tabular-nums">
                    <p id="entryMonthInfo" class="hidden text-xs text-brand-500 font-medium mt-1"></p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Not <span class="text-slate-400">(opsiyonel)</span></label>
                    <input type="text" id="entryNote" placeholder="ör: Ana sayfa + kategori sayfaları"
                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Tarih</label>
                    <input type="date" id="entryDate"
                        class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeModal('addEntryModal')" class="px-3 py-2 text-xs font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                    <button type="submit" class="px-4 py-2 text-xs font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Ekle</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Geçmiş Modalı -->
<div id="historyModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('historyModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg">
            <div class="flex items-center justify-between p-5 border-b border-slate-100">
                <div>
                    <h3 class="text-base font-semibold text-slate-900">Giriş Geçmişi</h3>
                    <p id="historyMetricLabel" class="text-xs text-brand-600 font-medium mt-0.5 truncate"></p>
                </div>
                <button onclick="closeModal('historyModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="overflow-y-auto max-h-[60vh]">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 bg-white border-b border-slate-100">
                        <tr>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Miktar</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Not</th>
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-slate-500 uppercase tracking-wide">Tarih / Kişi</th>
                            <th class="px-4 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody id="historyBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script>window._isSeoTeam = <?= $isSeoTeam ? 'true' : 'false' ?>;</script>

<!-- Choices.js — Aranabilir select -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js@10.2.0/public/assets/styles/choices.min.css"/>
<style>
/* Choices.js UI override */
.choices { width: 100%; }
.choices__inner {
    width: 100%;
    min-height: 42px;
    padding: 6px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #fff;
    font-size: 0.875rem;
    color: #1e293b;
}
.choices__inner:focus-within {
    border-color: #3b82f6;
    box-shadow: 0 0 0 2px rgba(59,130,246,0.2);
}
.choices[data-type*="select-one"] .choices__inner { padding-right: 32px; }
.choices__list--dropdown,
.choices__list[aria-expanded] {
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    box-shadow: 0 8px 24px rgba(0,0,0,0.1);
    background: #fff;
    z-index: 9999;
    min-width: 100%;
    width: max-content;
    max-width: 480px;
}
.choices__list--dropdown .choices__item {
    padding: 8px 12px;
    font-size: 0.8rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    color: #334155;
}
.choices__list--dropdown .choices__item--selectable.is-highlighted {
    background: #eff6ff;
    color: #1d4ed8;
}
.choices__list--dropdown .choices__item--selected {
    background: #f8fafc;
    color: #64748b;
}
.choices__input {
    font-size: 0.8rem;
    padding: 4px 8px;
    margin: 0;
    background: #fff;
    border-bottom: 1px solid #e2e8f0;
    width: 100% !important;
}
.choices__placeholder { color: #94a3b8; }
.choices__list--single { padding: 0; }
.choices__list--single .choices__item { font-size: 0.8rem; color: #334155; }
.choices[data-type*="select-one"]:after {
    border-color: #64748b transparent transparent;
    right: 12px;
}
/* Seçili değer */
.choices__list--single .choices__item--selectable { padding-right: 0; }
</style>
<script src="https://cdn.jsdelivr.net/npm/choices.js@10.2.0/public/assets/scripts/choices.min.js"></script>
<script>
var STORAGE_KEY = 'lastTargetPageId_<?= $projectId ?>';
var _createChoices = null;
var _editChoices = null;

var _createMsChoices = null;
var _editMsChoices = null;

function makeChoices(el, placeholder) {
    return new Choices(el, {
        searchEnabled: true,
        searchPlaceholderValue: placeholder || 'Ara...',
        itemSelectText: '',
        noResultsText: 'Sonuç bulunamadı',
        shouldSort: false,
        allowHTML: false,
    });
}

function initTargetPageChoices() {
    var createEl = document.getElementById('createTargetPageId');
    if (createEl && !_createChoices) _createChoices = makeChoices(createEl, 'URL veya anahtar kelime ara...');

    var editEl = document.getElementById('editTargetPage');
    if (editEl && !_editChoices) _editChoices = makeChoices(editEl, 'URL veya anahtar kelime ara...');

    var createMsEl = document.getElementById('createMilestoneId');
    if (createMsEl && !_createMsChoices) _createMsChoices = makeChoices(createMsEl, 'Milestone ara...');

    var editMsEl = document.getElementById('editMilestoneId');
    if (editMsEl && !_editMsChoices) _editMsChoices = makeChoices(editMsEl, 'Milestone ara...');
}

// DOMContentLoaded'da bir kez init et
document.addEventListener('DOMContentLoaded', function() {
    initTargetPageChoices();

    // Son seçileni uygula
    var last = localStorage.getItem(STORAGE_KEY);
    if (last && _createChoices) {
        _createChoices.setChoiceByValue(last);
    }
});

// openCreateTask patch — doğrudan fonksiyonu değiştir
var _origOpenCreateTask = window.openCreateTask;
window.openCreateTask = function(milestoneId, targetPageId) {
    _origOpenCreateTask(milestoneId, targetPageId);
    setTimeout(function() {
        if (!_createChoices) initTargetPageChoices();
        // Hedef sayfa
        if (_createChoices) {
            var val = targetPageId ? String(targetPageId) : (localStorage.getItem(STORAGE_KEY) || '');
            if (val) _createChoices.setChoiceByValue(val);
        }
        // Milestone
        if (_createMsChoices && milestoneId) {
            _createMsChoices.setChoiceByValue(String(milestoneId));
        }
    }, 100);
};

// Görev oluşturulunca son seçileni kaydet
var _origSubmitCreateTask = window.submitCreateTask;
window.submitCreateTask = function(e) {
    var el = document.getElementById('createTargetPageId');
    if (el && el.value) localStorage.setItem(STORAGE_KEY, el.value);
    return _origSubmitCreateTask(e);
};

// Edit modal açılınca choices'ı güncelle
var _origOpenModal = window.openModal;
window.openModal = function(id) {
    _origOpenModal(id);
    if (id === 'createTaskModal') {
        setTimeout(function() {
            if (!_createChoices) initTargetPageChoices();
            var last = localStorage.getItem(STORAGE_KEY);
            if (last && _createChoices) _createChoices.setChoiceByValue(last);
        }, 100);
    }
};
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
