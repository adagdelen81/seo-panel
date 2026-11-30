<?php
/**
 * project.php — Dijital Pazarlama Proje Yönetim Paneli
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
logActivity($pdo, 'Proje: ' . ($project['name'] ?? ''));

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

$stmt = $pdo->prepare("SELECT t.*, tc.name as category_name, tc.color as category_color, COALESCE(u.display_name, u.name) as assignee_name, tp.url as target_page_url, tp.keyword as target_page_keyword,
    tsc.name as subcategory_name,
    (SELECT COUNT(*) FROM task_items ti WHERE ti.task_id = t.id) as items_count
    FROM tasks t
    LEFT JOIN task_categories tc ON t.category_id = tc.id
    LEFT JOIN task_subcategories tsc ON t.subcategory_id = tsc.id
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
$companyTasks = !empty($companyUserIds)
    ? array_values(array_filter($tasks, fn($t) => in_array($t['assignee_id'], $companyUserIds)))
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

// Faz verileri
$phasesStmt = $pdo->prepare("SELECT p.*,
    (SELECT COUNT(*) FROM project_milestones WHERE phase_id = p.id) as ms_count,
    (SELECT COUNT(*) FROM project_milestones WHERE phase_id = p.id AND is_done = 1) as ms_done
    FROM project_phases p WHERE p.project_id = ? ORDER BY p.sort_order ASC, p.created_at DESC");
$phasesStmt->execute([$projectId]);
$phases = $phasesStmt->fetchAll();

// Firma sekmesi için ct_sort_order ile ayrı sıralama
$ctMilestonesStmt = $pdo->prepare("SELECT * FROM project_milestones WHERE project_id = ? ORDER BY ct_sort_order ASC, created_at ASC");
$ctMilestonesStmt->execute([$projectId]);
$ctMilestones = $ctMilestonesStmt->fetchAll();

// milestoneMap — hem tasks hem company_tasks sekmesinde kullanılır
$milestoneMap = [];
foreach ($milestones as $ms) { $milestoneMap[$ms['id']] = $ms; }

// ctMilestoneMap — firma sekmesi ct_sort_order sırası için
$ctMilestoneMap = [];
foreach ($ctMilestones as $ms) { $ctMilestoneMap[$ms['id']] = $ms; }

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

// Alt kategoriler
try {
    $subcatsRaw = $pdo->query("SELECT * FROM task_subcategories ORDER BY category_id ASC, sort_order ASC, name ASC")->fetchAll();
} catch (Exception $e) { $subcatsRaw = []; }
$subcatMap = [];
foreach ($subcatsRaw as $sc) $subcatMap[$sc['category_id']][] = $sc;
foreach ($categories as &$cat) $cat['subcategories'] = $subcatMap[$cat['id']] ?? [];
unset($cat);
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

// DB'den görev durumlarını çek (varsa statik listeyi override et)
try {
    $statusRows = $pdo->query("SELECT * FROM task_statuses ORDER BY sort_order ASC")->fetchAll();
    if (!empty($statusRows)) {
        $statusOptions = array_column($statusRows, 'value');
    }
} catch (Exception $e) { $statusRows = []; }

$priorityOptions = ['acil', 'orta', 'düşük'];

$priorityColors = [
    'acil'  => 'bg-red-50 text-red-700',
    'orta'  => 'bg-amber-50 text-amber-700',
    'düşük' => 'bg-green-50 text-green-700',
];

// renderTaskRow fonksiyonu — tasks ve company_tasks sekmelerinde ortak kullanılır
require_once __DIR__ . '/includes/render_task_row.php';

// DB'den renkleri de çek
$statusColors = [
    'beklemede'    => 'bg-slate-100 text-slate-700',
    'ilerliyor'    => 'bg-blue-100 text-blue-700',
    'durduruldu'   => 'bg-orange-100 text-orange-700',
    'iptal edildi' => 'bg-red-100 text-red-700',
    'tamamlandı'   => 'bg-emerald-100 text-emerald-700',
];
$statusDots = [
    'beklemede'    => 'bg-slate-400',
    'ilerliyor'    => 'bg-blue-500',
    'durduruldu'   => 'bg-orange-500',
    'iptal edildi' => 'bg-red-500',
    'tamamlandı'   => 'bg-emerald-500',
];
// DB'deki tüm durumlar için renk/dot/label/inline-style oluştur
$statusLabels = [];
$statusInlineStyles = []; // inline CSS için
$statusDotColors    = []; // dot inline color
if (!empty($statusRows)) {
    foreach ($statusRows as $sr) {
        $v = $sr['value'];
        $statusLabels[$v] = $sr['label'] ?? ucfirst($v);
        // Inline style (DB renkleri)
        $bgColor  = $sr['bg_color']  ?? '#f1f5f9';
        $txtColor = $sr['color']     ?? '#475569';
        $dotColor = $sr['dot_color'] ?? '#94a3b8';
        $statusInlineStyles[$v] = 'background:' . $bgColor . ';color:' . $txtColor . ';';
        $statusDotColors[$v]    = $dotColor;
        // Tailwind fallback (eski sabit durumlar için)
        if (!isset($statusColors[$v])) {
            $statusColors[$v] = 'bg-slate-100 text-slate-700';
            $statusDots[$v]   = 'bg-slate-400';
        }
    }
} else {
    $statusLabels = [
        'beklemede'    => 'Beklemede',
        'ilerliyor'    => 'İlerliyor',
        'durduruldu'   => 'Durduruldu',
        'iptal edildi' => 'İptal Edildi',
        'tamamlandı'   => 'Tamamlandı',
    ];
    $statusInlineStyles = [];
    $statusDotColors    = [];
}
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
$sidebarProject['tabs'][] = ['slug'=>'workflow',      'label'=>'İş Akışı',           'icon'=>'M4 6h16M4 10h10M4 14h6'];
if ($showCompanyTasks) $sidebarProject['tabs'][] = ['slug'=>'company_tasks', 'label'=>'Firma Görevleri',    'icon'=>'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'];
$sidebarProject['tabs'][] = ['slug'=>'timeline',      'label'=>'Yol Haritası',       'icon'=>'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'];
if ($showIssues)       $sidebarProject['tabs'][] = ['slug'=>'issues',        'label'=>'Kritik Tespitler',  'icon'=>'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'];
if ($showMetrics)      $sidebarProject['tabs'][] = ['slug'=>'metrics',       'label'=>'Önemli Veriler',    'icon'=>'M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z'];
$sidebarProject['tabs'][] = ['slug'=>'notes',         'label'=>'Proje Notları',      'icon'=>'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'];
if ($showTargetPages)  $sidebarProject['tabs'][] = ['slug'=>'pages',         'label'=>'Hedef Sayfalar',    'icon'=>'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1'];
if ($showGsc)          $sidebarProject['tabs'][] = ['slug'=>'gsc',           'label'=>'Organik Performans','icon'=>'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'];
if ($showContract)     $sidebarProject['tabs'][] = ['slug'=>'contract',      'label'=>'Sözleşme & Ödemeler','icon'=>'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'];
?>
<?php require_once __DIR__ . '/includes/navbar.php'; ?>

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
            <button onclick="openCreatePhaseModal()" class="inline-flex items-center gap-1.5 bg-white border border-slate-200 hover:border-brand-300 text-slate-600 font-medium py-1.5 px-3 rounded-lg text-xs transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>
                Faz
            </button>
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

<?php if ($activeTab === 'tasks'): ?>
<?php require __DIR__ . '/includes/tabs/tab_tasks.php'; ?>
<?php endif; // tasks tab ?>

<!-- ── İŞ AKIŞI SEKMESİ ─────────────────────────────────────── -->
<?php if ($activeTab === 'workflow'): ?>
<?php require __DIR__ . '/includes/tabs/tab_workflow.php'; ?>
<?php endif; // workflow tab ?>

<!-- ── FİRMA GÖREVLERİ SEKMESİ ──────────────────────────────── -->
<?php if ($activeTab === 'company_tasks'): ?>
<?php require __DIR__ . '/includes/tabs/tab_company_tasks.php'; ?>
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

<script>
// ── Bootstrap: PHP → JS veri köprüsü ────────────────────────────
window.APP = {
    projectId:    <?= $projectId ?>,
    isSeoTeam:    <?= $isSeoTeam ? 'true' : 'false' ?>,
    userId:       <?= (int)($user['id'] ?? 0) ?>,
    contractStart: <?= $contractStart ? '"' . $contractStart . '"' : 'null' ?>,
    contractType:  '<?= htmlspecialchars($project['contract_type'] ?? '') ?>',
    categories:   <?= json_encode(array_map(function($c) {
        return ['id'=>(int)$c['id'], 'name'=>$c['name'], 'color'=>$c['color'],
            'subcategories'=>array_map(function($s){ return ['id'=>(int)$s['id'],'name'=>$s['name']]; }, $c['subcategories'] ?? [])];
    }, $categories)) ?>,
    phases:       <?= json_encode(array_map(function($p) {
        return ['id'=>(int)$p['id'],'title'=>$p['title'],'ms_count'=>(int)$p['ms_count'],'ms_done'=>(int)$p['ms_done']];
    }, $phases)) ?>,
};
// Geriye dönük uyumluluk
var projectId = window.APP.projectId;
</script>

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



<?php endif; // issues tab ?>

<script src="assets/js/tasks.js?v=8"></script>

<script src="assets/js/issues.js?v=2"></script>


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
<?php require __DIR__ . '/includes/modals/modal_task.php'; ?>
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

<script src="assets/js/notes.js?v=2"></script>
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

<script src="assets/js/timeline.js?v=2"></script>
<?php endif; // timeline tab ?>


<?php if ($activeTab === 'contract'): ?>
<?php require __DIR__ . '/includes/tabs/tab_contract.php'; ?>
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

<?php endif; ?>



<?php if ($activeTab === 'gsc' && $project['gsc_enabled']): ?>
<?php require __DIR__ . '/includes/tabs/tab_gsc.php'; ?>
<?php endif; // gsc tab ?>



<?php if ($isSeoTeam): ?>
<?php require __DIR__ . '/includes/modals/modal_milestone.php'; ?>
<?php endif; ?>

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

<script src="assets/js/metrics.js?v=2"></script>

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

<script>
// openModal/closeModal fallback — app.js yüklenmeden önce çağrılırsa
if (typeof openModal === 'undefined') {
    window.openModal  = function(id) { var el = document.getElementById(id); if(el){ el.classList.remove('hidden'); setTimeout(function(){ el.classList.add('modal-active'); }, 10); } };
    window.closeModal = function(id) { var el = document.getElementById(id); if(el){ el.classList.remove('modal-active'); el.classList.add('hidden'); } };
}
</script>

</script>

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


<?php require_once __DIR__ . '/includes/footer.php'; ?>
