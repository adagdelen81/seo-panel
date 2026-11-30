<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/header.php';
requireLogin();
$user = currentUser();

$targetPageId = (int)($_GET['id'] ?? 0);
if (!$targetPageId) { header('Location: dashboard.php'); exit; }

$stmt = $pdo->prepare("SELECT tp.*, p.name as project_name, p.contract_start_date, p.contract_type, p.company_id, p.gsc_enabled FROM target_pages tp JOIN projects p ON tp.project_id = p.id WHERE tp.id = ?");
$stmt->execute([$targetPageId]);
$targetPage = $stmt->fetch();
if (!$targetPage) { header('Location: dashboard.php'); exit; }

$projectId = (int)$targetPage['project_id'];

$isSeoTeam = in_array($user['role'], ['admin', 'staff']);
$isAdmin   = $user['role'] === 'admin';
if (!$isSeoTeam) {
    $stmt = $pdo->prepare("SELECT 1 FROM projects WHERE id = ? AND (company_id = ? OR id IN (SELECT project_id FROM project_members WHERE user_id = ?))");
    $stmt->execute([$projectId, $user['company_id'], $user['id']]);
    if (!$stmt->fetch()) { header('Location: dashboard.php'); exit; }
}

$slug = parse_url($targetPage['url'], PHP_URL_PATH) ?: $targetPage['url'];
$pageTitle = htmlspecialchars($slug . ' — ' . $targetPage['project_name']);

$stmt = $pdo->prepare("SELECT t.*, tc.name as category_name, tc.color as category_color, u.name as assignee_name
    FROM tasks t
    LEFT JOIN task_categories tc ON t.category_id = tc.id
    LEFT JOIN users u ON t.assignee_id = u.id
    WHERE t.target_page_id = ?
    ORDER BY t.sort_order ASC, t.created_at DESC");
$stmt->execute([$targetPageId]);
$tasks = $stmt->fetchAll();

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
$assignableUsers = $pdo->prepare("SELECT u.id, u.name, u.role, u.title, c.name as company_name
    FROM users u LEFT JOIN companies c ON u.company_id = c.id
    WHERE u.role IN ('admin','staff')
       OR u.company_id = ?
    ORDER BY u.role, u.name");
$assignableUsers->execute([$targetPage['company_id'] ?? 0]);
$users = $assignableUsers->fetchAll();
$isPeriodik = ($targetPage['contract_type'] === 'periodik');
$contractStart = $targetPage['contract_start_date'] ?? null;

// Firma kullanıcıları var mı?
$companyUserIds = [];
if (!empty($targetPage['company_id'])) {
    $cuStmt = $pdo->prepare("SELECT id FROM users WHERE company_id = ?");
    $cuStmt->execute([$targetPage['company_id']]);
    $companyUserIds = array_column($cuStmt->fetchAll(), 'id');
}

// Sidebar
$sidebarProject = ['id' => $projectId, 'name' => $targetPage['project_name'], 'tabs' => []];
$sidebarProject['tabs'][] = ['slug'=>'overview',      'label'=>'Proje Özeti',         'icon'=>'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z'];
$sidebarProject['tabs'][] = ['slug'=>'tasks',         'label'=>'Proje Görevleri',     'icon'=>'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'];
if (!empty($companyUserIds)) $sidebarProject['tabs'][] = ['slug'=>'company_tasks','label'=>'Firma Görevleri',   'icon'=>'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'];
$sidebarProject['tabs'][] = ['slug'=>'timeline',      'label'=>'Yol Haritası',        'icon'=>'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'];
$sidebarProject['tabs'][] = ['slug'=>'issues',        'label'=>'Kritik Tespitler',    'icon'=>'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'];
$sidebarProject['tabs'][] = ['slug'=>'metrics',       'label'=>'Önemli Veriler',      'icon'=>'M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z'];
$sidebarProject['tabs'][] = ['slug'=>'notes',         'label'=>'Proje Notları',       'icon'=>'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'];
$sidebarProject['tabs'][] = ['slug'=>'pages',         'label'=>'Hedef Sayfalar',      'icon'=>'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1'];
if (!empty($targetPage['gsc_enabled'])) $sidebarProject['tabs'][] = ['slug'=>'gsc','label'=>'Organik Performans','icon'=>'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'];
$sidebarProject['tabs'][] = ['slug'=>'contract',      'label'=>'Sözleşme & Ödemeler', 'icon'=>'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'];

// Optimizasyon verileri
// Mevcut opt_items

$contractStart = $targetPage['contract_start_date'] ?? null;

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
?>
<?php
$tpTab = $_GET['tptab'] ?? 'tasks'; // tasks | performance | rankings
$showCompanyTasks = false; $showTargetPages = true;
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="mb-0">
    <!-- Breadcrumb -->
    <a href="project.php?id=<?= $projectId ?>&tab=pages" class="inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-brand-600 transition-colors mb-4">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        <?= htmlspecialchars($targetPage['project_name']) ?> — Hedef Sayfalar
    </a>
    <!-- Ana başlık satırı: ikon + url/keyword + butonlar -->
    <div class="flex items-center justify-between gap-4 mb-4">
        <div class="flex items-center gap-3 min-w-0">
            <span class="inline-flex items-center justify-center w-10 h-10 rounded-lg bg-purple-100 flex-shrink-0">
                <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
            </span>
            <div class="min-w-0">
                <div class="flex items-center gap-3 flex-wrap">
                    <h2 class="text-xl font-bold text-slate-900"><?= htmlspecialchars($slug) ?></h2>
                    <!-- Keyword pill -->
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-purple-50 border border-purple-200 rounded-full text-xs font-semibold text-purple-700">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 20l4-16m2 16l4-16M6 9h14M4 15h14"/></svg>
                        <?= htmlspecialchars($targetPage['keyword']) ?>
                    </span>
                    <!-- Görev sayısı pill -->
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-slate-50 border border-slate-200 rounded-full text-xs font-medium text-slate-600">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                        <?= count($tasks) ?> Görev
                    </span>
                </div>
                <a href="<?= htmlspecialchars($targetPage['url']) ?>" target="_blank" rel="noopener" class="text-sm text-slate-400 hover:text-brand-600 transition-colors mt-0.5 block truncate"><?= htmlspecialchars($targetPage['url']) ?></a>
            </div>
        </div>
        <!-- Butonlar -->
        <div class="flex items-center gap-2 flex-shrink-0">
            <?php if ($isSeoTeam): ?>
            <button onclick="openModal('createMilestoneModal')"
                class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-600 border border-slate-200 px-3 py-2 rounded-lg hover:bg-slate-50 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/></svg>
                Milestone Ekle
            </button>
            <?php endif; ?>
            <button onclick="openCreateTask(null, <?= $targetPageId ?>)" class="inline-flex items-center gap-2 bg-brand-600 hover:bg-brand-700 text-white font-medium py-2 px-4 rounded-lg text-sm transition-colors shadow-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Görev Ekle
            </button>
        </div>
    </div>
</div>

<!-- Sekme Şeridi -->
<div class="flex items-center gap-1 border-b border-slate-200 mb-6">
    <?php
    $tpTabs = [
        'tasks'       => ['label' => 'Görevler',          'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
        'performance' => ['label' => 'Organik Performans', 'icon' => 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6'],
        'rankings'    => ['label' => 'Sıralama Takibi',   'icon' => 'M3 4h13M3 8h9m-9 4h6m4 0l4-4m0 0l4 4m-4-4v12'],
    ];
    foreach ($tpTabs as $slug => $tab):
        $isActive = $tpTab === $slug;
    ?>
    <a href="?id=<?= $targetPageId ?>&tptab=<?= $slug ?>"
        class="flex items-center gap-2 px-4 py-3 text-sm font-medium border-b-2 transition-colors -mb-px
            <?= $isActive ? 'border-brand-600 text-brand-600' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300' ?>">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="<?= $tab['icon'] ?>"/>
        </svg>
        <?= $tab['label'] ?>
        <?php if ($slug === 'tasks'): ?>
        <span class="ml-1 px-1.5 py-0.5 text-xs rounded-full <?= $isActive ? 'bg-brand-100 text-brand-700' : 'bg-slate-100 text-slate-500' ?>"><?= count($tasks) ?></span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>

<?php if ($tpTab === 'tasks'): ?>
<?php
// ── Veri Hazırlama (project.php ile uyumlu) ─────────────────────

// Milestones — bu hedef sayfaya ait görev içeren milestone'ları getir
$milestonesStmt = $pdo->prepare("
    SELECT DISTINCT pm.* FROM project_milestones pm
    INNER JOIN tasks t ON t.milestone_id = pm.id
    WHERE pm.project_id = ? AND t.target_page_id = ?
    ORDER BY pm.sort_order ASC, pm.created_at ASC
");
$milestonesStmt->execute([$projectId, $targetPageId]);
$milestones = $milestonesStmt->fetchAll();

// Görevler — hedef sayfaya ait, items_count dahil
$stmt = $pdo->prepare("SELECT t.*, tc.name as category_name, tc.color as category_color,
    COALESCE(u.display_name, u.name) as assignee_name,
    tp2.url as target_page_url, tp2.keyword as target_page_keyword,
    tsc.name as subcategory_name,
    (SELECT COUNT(*) FROM task_items ti WHERE ti.task_id = t.id) as items_count
    FROM tasks t
    LEFT JOIN task_categories tc ON t.category_id = tc.id
    LEFT JOIN task_subcategories tsc ON t.subcategory_id = tsc.id
    LEFT JOIN users u ON t.assignee_id = u.id
    LEFT JOIN target_pages tp2 ON t.target_page_id = tp2.id
    WHERE t.target_page_id = ?
    ORDER BY t.sort_order ASC, t.id DESC");
$stmt->execute([$targetPageId]);
$tasks = $stmt->fetchAll();

// Ek bilgiler
$taskIds = array_column($tasks, 'id');
$attachmentCounts = [];
if (!empty($taskIds)) {
    $placeholders = implode(',', array_fill(0, count($taskIds), '?'));
    $attStmt = $pdo->prepare("SELECT task_id, COUNT(*) as cnt FROM task_attachments WHERE task_id IN ($placeholders) GROUP BY task_id");
    $attStmt->execute($taskIds);
    foreach ($attStmt->fetchAll() as $row) $attachmentCounts[$row['task_id']] = (int)$row['cnt'];
}

// Kategoriler ve alt kategoriler
$categories = $pdo->query("SELECT * FROM task_categories ORDER BY name")->fetchAll();
try {
    $subcatsRaw = $pdo->query("SELECT * FROM task_subcategories ORDER BY category_id ASC, sort_order ASC, name ASC")->fetchAll();
} catch (Exception $e) { $subcatsRaw = []; }
$subcatMap = [];
foreach ($subcatsRaw as $sc) $subcatMap[$sc['category_id']][] = $sc;
foreach ($categories as &$cat) $cat['subcategories'] = $subcatMap[$cat['id']] ?? [];
unset($cat);

// Kullanıcılar
$assignableUsers = $pdo->prepare("SELECT u.id, u.name, u.display_name, u.role, u.title, c.name as company_name
    FROM users u LEFT JOIN companies c ON u.company_id = c.id
    WHERE u.role IN ('admin','staff') OR u.company_id = ?
    ORDER BY u.role, u.name");
$assignableUsers->execute([$targetPage['company_id'] ?? 0]);
$users = $assignableUsers->fetchAll();

$isPeriodik = ($targetPage['contract_type'] === 'periodik');
$contractStart = $targetPage['contract_start_date'] ?? null;

// Hedef sayfalar (createTask modalı için)
$targetPages = $pdo->prepare("SELECT tp.*, (SELECT COUNT(*) FROM tasks WHERE target_page_id = tp.id) as task_count FROM target_pages tp WHERE tp.project_id = ? ORDER BY tp.sort_order ASC, tp.created_at DESC");
$targetPages->execute([$projectId]);
$targetPages = $targetPages->fetchAll();

// Görev durumları DB'den
$statusOptions = ['beklemede', 'ilerliyor', 'durduruldu', 'iptal edildi', 'tamamlandı'];
try {
    $statusRows = $pdo->query("SELECT * FROM task_statuses ORDER BY sort_order ASC")->fetchAll();
    if (!empty($statusRows)) $statusOptions = array_column($statusRows, 'value');
} catch (Exception $e) { $statusRows = []; }

$priorityOptions = ['acil', 'orta', 'düşük'];
$priorityColors  = ['acil' => 'bg-red-50 text-red-700', 'orta' => 'bg-amber-50 text-amber-700', 'düşük' => 'bg-green-50 text-green-700'];
$statusColors    = ['beklemede' => 'bg-slate-100 text-slate-700', 'ilerliyor' => 'bg-blue-100 text-blue-700', 'durduruldu' => 'bg-orange-100 text-orange-700', 'iptal edildi' => 'bg-red-100 text-red-700', 'tamamlandı' => 'bg-emerald-100 text-emerald-700'];
$statusDots      = ['beklemede' => 'bg-slate-400', 'ilerliyor' => 'bg-blue-500', 'durduruldu' => 'bg-orange-500', 'iptal edildi' => 'bg-red-500', 'tamamlandı' => 'bg-emerald-500'];

$statusLabels = []; $statusInlineStyles = []; $statusDotColors = [];
if (!empty($statusRows)) {
    foreach ($statusRows as $sr) {
        $v = $sr['value'];
        $statusLabels[$v]       = $sr['label'] ?? ucfirst($v);
        $statusInlineStyles[$v] = 'background:' . ($sr['bg_color'] ?? '#f1f5f9') . ';color:' . ($sr['color'] ?? '#475569') . ';';
        $statusDotColors[$v]    = $sr['dot_color'] ?? '#94a3b8';
        if (!isset($statusColors[$v])) { $statusColors[$v] = 'bg-slate-100 text-slate-700'; $statusDots[$v] = 'bg-slate-400'; }
    }
}

// Durum filtresi
$filteredTasks = $tasks;
if (isset($_GET['status']) && $_GET['status'] !== '') {
    $filteredTasks = array_filter($tasks, fn($t) => $t['status'] === $_GET['status']);
}

// Milestone grupla
$milestoneMap      = [];
$tasksByMilestone  = [];
$noMilestoneTasks  = [];
foreach ($milestones as $ms) $milestoneMap[$ms['id']] = $ms;
foreach ($filteredTasks as $task) {
    $msId = $task['milestone_id'] ?? null;
    if (!$msId || !isset($milestoneMap[$msId])) $noMilestoneTasks[] = $task;
    else $tasksByMilestone[$msId][] = $task;
}

$colCount = 12;
?>

<?php
// milestoneMap her sekme için gerekli — tasks bloğunun dışında tanımla
$milestoneMap = [];
foreach ($milestones as $ms) { $milestoneMap[$ms['id']] = $ms; }
?>


<?php require_once __DIR__ . '/includes/render_task_row.php'; ?>

<!-- Status Filter -->
<div class="flex flex-wrap gap-2 mb-6">
    <a href="?id=<?= $targetPageId ?>" class="px-3 py-1.5 text-xs font-medium rounded-full border transition-colors <?= !isset($_GET['status']) ? 'bg-brand-600 text-white border-brand-600' : 'text-slate-600 border-slate-200 hover:border-brand-300' ?>">Tümü (<?= count($tasks) ?>)</a>
    <?php
    $statusCounts = [];
    foreach ($tasks as $t) { $statusCounts[$t['status']] = ($statusCounts[$t['status']] ?? 0) + 1; }
    foreach ($statusOptions as $s):
        $count = $statusCounts[$s] ?? 0;
        $active = ($_GET['status'] ?? '') === $s;
    ?>
    <a href="?id=<?= $targetPageId ?>&status=<?= urlencode($s) ?>" class="px-3 py-1.5 text-xs font-medium rounded-full border transition-colors capitalize <?= $active ? 'bg-brand-600 text-white border-brand-600' : 'text-slate-600 border-slate-200 hover:border-brand-300' ?>"><?= $s ?> (<?= $count ?>)</a>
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
                <?php foreach ($msTasks as $task): ?>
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

<?php if ($tpTab === 'performance'): ?>

<!-- GSC Organik Performans -->
<div id="gscPanel">
    <!-- Periyot filtresi + sync butonu -->
    <div class="flex items-center justify-between mb-5">
        <div class="flex items-center gap-1">
            <?php foreach ([30 => '30 Gün', 60 => '60 Gün', 90 => '90 Gün'] as $d => $label): ?>
            <button onclick="loadGscData(<?= $targetPageId ?>, <?= $d ?>)"
                data-days="<?= $d ?>"
                class="gsc-period-btn px-3 py-1.5 text-xs font-medium rounded-lg border transition-colors <?= ($d === 90) ? 'bg-brand-600 text-white border-brand-600' : 'text-slate-600 border-slate-200 hover:border-brand-300' ?>">
                <?= $label ?>
            </button>
            <?php endforeach; ?>
        </div>
        <?php if ($isSeoTeam): ?>
        <button onclick="syncGscData(<?= $targetPageId ?>)"
            id="gscSyncBtn"
            class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600 border border-slate-200 px-3 py-1.5 rounded-lg hover:bg-slate-50 transition-colors">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
            GSC Verileri Güncelle
        </button>
        <?php endif; ?>
    </div>

    <!-- Özet kartlar -->
    <div id="gscSummary" class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-5">
        <div class="bg-white rounded-xl border border-slate-200 p-4 text-center">
            <div class="text-2xl font-bold text-slate-800" id="gscClicks">—</div>
            <div class="text-xs text-slate-500 mt-1">Toplam Tıklama</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 text-center">
            <div class="text-2xl font-bold text-slate-800" id="gscImpressions">—</div>
            <div class="text-xs text-slate-500 mt-1">Gösterim</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 text-center">
            <div class="text-2xl font-bold text-brand-600" id="gscCtr">—</div>
            <div class="text-xs text-slate-500 mt-1">Ort. CTR</div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4 text-center">
            <div class="text-2xl font-bold text-emerald-600" id="gscPosition">—</div>
            <div class="text-xs text-slate-500 mt-1">Ort. Sıralama</div>
        </div>
    </div>

    <!-- Grafik -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 mb-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-sm font-semibold text-slate-700">Günlük Trend</h3>
            <div class="flex items-center gap-3 text-xs text-slate-500">
                <span class="flex items-center gap-1"><span class="w-3 h-0.5 bg-brand-500 inline-block rounded"></span> Tıklama</span>
                <span class="flex items-center gap-1"><span class="w-3 h-0.5 bg-slate-300 inline-block rounded"></span> Gösterim</span>
            </div>
        </div>
        <div id="gscChartWrap" class="h-52 flex items-center justify-center text-slate-400 text-sm">
            Yükleniyor...
        </div>
        <div id="gscChartContainer" class="hidden relative" style="height:200px">
            <canvas id="gscChart"></canvas>
        </div>
    </div>

    <!-- Sorgu tablosu -->
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-100 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-slate-700">Sorgular</h3>
            <span id="gscQueryCount" class="text-xs text-slate-400"></span>
        </div>
        <div id="gscQueryTable" class="text-sm">
            <div class="px-5 py-8 text-center text-slate-400 text-xs">Yükleniyor...</div>
        </div>
    </div>

    <p class="text-xs text-slate-400 mt-3" id="gscLastSync"></p>
</div>

<script>
var _gscChart = null;
var _gscCurrentDays = 90;

function _gscToast(msg, type) {
    if (typeof showToast === 'function') { showToast(msg, type); return; }
    // Fallback: basit bildirim
    var div = document.createElement('div');
    div.textContent = msg;
    div.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9999;padding:12px 20px;border-radius:8px;font-size:13px;color:#fff;background:' + (type==='error'?'#ef4444':'#10b981');
    document.body.appendChild(div);
    setTimeout(function(){ div.remove(); }, 3000);
}

function loadGscData(targetPageId, days) {
    days = days || _gscCurrentDays;
    _gscCurrentDays = days;

    // Periyot butonlarını güncelle
    document.querySelectorAll('.gsc-period-btn').forEach(function(btn) {
        var active = parseInt(btn.dataset.days) === days;
        btn.className = 'gsc-period-btn px-3 py-1.5 text-xs font-medium rounded-lg border transition-colors ' +
            (active ? 'bg-brand-600 text-white border-brand-600' : 'text-slate-600 border-slate-200 hover:border-brand-300');
    });

    document.getElementById('gscChartWrap').textContent = 'Yükleniyor...';
    document.getElementById('gscChartWrap').classList.remove('hidden');
    document.getElementById('gscChart').classList.add('hidden');
    document.getElementById('gscQueryTable').innerHTML = '<div class="px-5 py-8 text-center text-slate-400 text-xs">Yükleniyor...</div>';

    fetch('api/gsc_page.php?target_page_id=' + targetPageId + '&days=' + days)
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.error) {
                var msg = d.gsc_enabled === false
                    ? 'Bu proje için GSC entegrasyonu aktif değil.'
                    : d.error;
                document.getElementById('gscChartWrap').textContent = msg;
                document.getElementById('gscQueryTable').innerHTML = '';
                return;
            }
            renderGscSummary(d.summary);
            renderGscChart(d.daily);
            renderGscQueries(d.queries);
            // Sayfa bazlı sorgu verisi yoksa sync uyarısı
            if (d.needs_sync) {
                var syncMsg = document.createElement('div');
                syncMsg.className = 'px-5 py-4 text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg mt-3';
                syncMsg.innerHTML = '⚠️ Bu sayfaya özgü sorgu verisi henüz oluşturulmamış. <strong>GSC Verileri Güncelle</strong> butonuna basın.';
                document.getElementById('gscQueryTable').appendChild(syncMsg);
            }
            if (d.last_sync) {
                document.getElementById('gscLastSync').textContent = 'Son güncelleme: ' + d.last_sync;
            }
        })
        .catch(function() {
            document.getElementById('gscChartWrap').textContent = 'Veri yüklenemedi';
        });
}

function renderGscSummary(s) {
    if (!s) return;
    document.getElementById('gscClicks').textContent      = parseInt(s.total_clicks || 0).toLocaleString('tr-TR');
    document.getElementById('gscImpressions').textContent = parseInt(s.total_impressions || 0).toLocaleString('tr-TR');
    document.getElementById('gscCtr').textContent         = ((parseFloat(s.avg_ctr || 0)) * 100).toFixed(1) + '%';
    document.getElementById('gscPosition').textContent    = parseFloat(s.avg_position || 0).toFixed(1);
}

function renderGscChart(rows) {
    if (!rows || !rows.length) {
        document.getElementById('gscChartWrap').classList.remove('hidden');
        document.getElementById('gscChartWrap').textContent = 'Bu sayfa için veri bulunamadı.';
        document.getElementById('gscChartContainer').classList.add('hidden');
        return;
    }
    document.getElementById('gscChartWrap').classList.add('hidden');
    document.getElementById('gscChartContainer').classList.remove('hidden');
    var canvas = document.getElementById('gscChart');

    var labels  = rows.map(function(r) { return r.stat_date.substring(5); }); // MM-DD
    var clicks  = rows.map(function(r) { return parseInt(r.clicks); });
    var imps    = rows.map(function(r) { return parseInt(r.impressions); });

    if (_gscChart) { _gscChart.destroy(); }
    _gscChart = new Chart(canvas, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Tıklama',
                    data: clicks,
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37,99,235,0.08)',
                    borderWidth: 2,
                    pointRadius: 2,
                    tension: 0.3,
                    fill: true,
                    yAxisID: 'y',
                },
                {
                    label: 'Gösterim',
                    data: imps,
                    borderColor: '#cbd5e1',
                    backgroundColor: 'transparent',
                    borderWidth: 1.5,
                    pointRadius: 1,
                    tension: 0.3,
                    fill: false,
                    yAxisID: 'y1',
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { display: false }, ticks: { maxTicksLimit: 12, font: { size: 10 } } },
                y:  { position: 'left',  grid: { color: '#f1f5f9' }, ticks: { font: { size: 10 } } },
                y1: { position: 'right', grid: { display: false },   ticks: { font: { size: 10 } } },
            }
        }
    });
}

function _esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s || '');
    return d.innerHTML;
}

function renderGscQueries(rows) {
    var countEl = document.getElementById('gscQueryCount');
    if (!rows || !rows.length) {
        document.getElementById('gscQueryTable').innerHTML = '<div class="px-5 py-6 text-center text-slate-400 text-xs">Sorgu verisi bulunamadı</div>';
        if (countEl) countEl.textContent = '';
        return;
    }
    if (countEl) countEl.textContent = rows.length + ' sorgu';
    var html = '<table class="w-full text-xs"><thead class="bg-slate-50 border-b border-slate-100"><tr>' +
        '<th class="text-left px-4 py-2.5 font-semibold text-slate-500">Sorgu</th>' +
        '<th class="text-right px-3 py-2.5 font-semibold text-slate-500 w-20">Tıklama</th>' +
        '<th class="text-right px-3 py-2.5 font-semibold text-slate-500 w-24">Gösterim</th>' +
        '<th class="text-right px-3 py-2.5 font-semibold text-slate-500 w-16">CTR</th>' +
        '<th class="text-right px-4 py-2.5 font-semibold text-slate-500 w-20">Sıralama</th>' +
        '</tr></thead><tbody class="divide-y divide-slate-50">';
    rows.forEach(function(r) {
        var ctr = ((parseFloat(r.avg_ctr || 0)) * 100).toFixed(1) + '%';
        var pos = parseFloat(r.avg_position || 0).toFixed(1);
        html += '<tr class="hover:bg-slate-50">' +
            '<td class="px-4 py-2 text-slate-700 font-medium">' + _esc(r.query) + '</td>' +
            '<td class="px-3 py-2 text-right text-slate-700">' + parseInt(r.clicks).toLocaleString('tr-TR') + '</td>' +
            '<td class="px-3 py-2 text-right text-slate-500">' + parseInt(r.impressions).toLocaleString('tr-TR') + '</td>' +
            '<td class="px-3 py-2 text-right text-brand-600">' + ctr + '</td>' +
            '<td class="px-4 py-2 text-right text-emerald-600 font-medium">' + pos + '</td>' +
            '</tr>';
    });
    html += '</tbody></table>';
    document.getElementById('gscQueryTable').innerHTML = html;
}

function syncGscData(targetPageId) {
    var btn = document.getElementById('gscSyncBtn');
    btn.disabled = true;
    btn.textContent = 'Güncelleniyor...';

    fetch('api/gsc_sync.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ project_id: <?= $projectId ?> })
    })
    .then(function(r) { return r.json(); })
    .then(function(d) {
        if (d.success) {
            _gscToast(d.message || 'GSC verileri güncellendi');
            loadGscData(targetPageId, _gscCurrentDays);
        } else {
            _gscToast(d.error || 'Güncelleme başarısız', 'error');
        }
    })
    .catch(function() { _gscToast('Bağlantı hatası', 'error'); })
    .finally(function() {
        btn.disabled = false;
        btn.innerHTML = '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg> GSC Verileri Güncelle';
    });
}

// Sekme yüklenince otomatik veri çek
document.addEventListener('DOMContentLoaded', function() {
    loadGscData(<?= $targetPageId ?>, 90);
});
</script>

<?php endif; ?>

<?php if ($tpTab === 'rankings'): ?>
<div class="bg-white rounded-xl border border-slate-200 p-12 text-center">
    <svg class="w-12 h-12 text-slate-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 4h13M3 8h9m-9 4h6m4 0l4-4m0 0l4 4m-4-4v12"/></svg>
    <h3 class="text-base font-semibold text-slate-700 mb-2">Sıralama Takibi</h3>
    <p class="text-sm text-slate-400">Serper.dev API entegrasyonu ile <strong><?= htmlspecialchars($targetPage['keyword']) ?></strong> anahtar kelimesinin Google sıralamadaki geçmişi burada izlenecek.</p>
    <p class="text-xs text-slate-300 mt-3">API key bekleniyor</p>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/modals/modal_task.php'; ?>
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

<script>
// ── Bootstrap: PHP → JS ─────────────────────────────────────────
window.APP = {
    projectId:    <?= $projectId ?>,
    isSeoTeam:    <?= $isSeoTeam ? 'true' : 'false' ?>,
    userId:       <?= (int)($user['id'] ?? 0) ?>,
    contractStart: <?= $contractStart ? '"' . $contractStart . '"' : 'null' ?>,
    contractType:  '',
    categories:   <?= json_encode(array_map(function($c) {
        return ['id'=>(int)$c['id'], 'name'=>$c['name'], 'color'=>$c['color'],
            'subcategories'=>array_map(function($s){ return ['id'=>(int)$s['id'],'name'=>$s['name']]; }, $c['subcategories'] ?? [])];
    }, $categories)) ?>,
};
const projectId = window.APP.projectId;
</script>
<script src="assets/js/tasks.js"></script>
<script src="assets/js/metrics.js"></script>


<?php require_once __DIR__ . '/includes/footer.php'; ?>
