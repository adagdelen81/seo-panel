<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';
require_once __DIR__ . '/../includes/render_task_row.php';

header('Content-Type: application/json; charset=utf-8');

$user      = currentUser();
$isSeoTeam = in_array($user['role'], ['admin', 'staff']);
$isAdmin   = $user['role'] === 'admin';
$msId      = (int)($_GET['milestone_id'] ?? 0);

if (!$msId) { http_response_code(400); echo json_encode(['error' => 'milestone_id gerekli']); exit; }

// Proje verilerini çek
$ms = $pdo->prepare("SELECT m.*, p.contract_type FROM project_milestones m JOIN projects p ON p.id = m.project_id WHERE m.id = ?");
$ms->execute([$msId]);
$milestone = $ms->fetch();
if (!$milestone) { http_response_code(404); echo json_encode(['error' => 'Bulunamadı']); exit; }

$projectId  = (int)$milestone['project_id'];
$isPeriodik = ($milestone['contract_type'] === 'periyodik');

// Görevleri çek
$stmt = $pdo->prepare("SELECT t.*,
    (SELECT name FROM task_categories WHERE id = t.category_id) as category_name,
    (SELECT color FROM task_categories WHERE id = t.category_id) as category_color,
    (SELECT name FROM task_subcategories WHERE id = t.subcategory_id) as subcategory_name,
    (SELECT name FROM users WHERE id = t.assignee_id) as assignee_name,
    (SELECT url FROM target_pages WHERE id = t.target_page_id) as target_page_url,
    (SELECT COUNT(*) FROM task_attachments WHERE task_id = t.id) as attachment_count
    FROM tasks t WHERE t.milestone_id = ?
    ORDER BY t.sort_order ASC, t.created_at ASC");
$stmt->execute([$msId]);
$tasks = $stmt->fetchAll();

// Durum seçenekleri
$statusOptions = ['beklemede','devam_ediyor','tamamlandı','iptal','bekletiliyor'];
$statusColors  = ['beklemede'=>'bg-slate-100 text-slate-600','devam_ediyor'=>'bg-blue-100 text-blue-700','tamamlandı'=>'bg-emerald-100 text-emerald-700','iptal'=>'bg-red-100 text-red-600','bekletiliyor'=>'bg-amber-100 text-amber-700'];
$statusDots    = ['beklemede'=>'bg-slate-400','devam_ediyor'=>'bg-blue-500','tamamlandı'=>'bg-emerald-500','iptal'=>'bg-red-500','bekletiliyor'=>'bg-amber-500'];
$statusLabels  = ['beklemede'=>'Beklemede','devam_ediyor'=>'Devam Ediyor','tamamlandı'=>'Tamamlandı','iptal'=>'İptal','bekletiliyor'=>'Bekletiliyor'];
$statusInlineStyles = ['beklemede'=>'background:#f1f5f9;color:#475569','devam_ediyor'=>'background:#dbeafe;color:#1d4ed8','tamamlandı'=>'background:#d1fae5;color:#065f46','iptal'=>'background:#fee2e2;color:#991b1b','bekletiliyor'=>'background:#fef3c7;color:#92400e'];
$statusDotColors    = ['beklemede'=>'#94a3b8','devam_ediyor'=>'#3b82f6','tamamlandı'=>'#10b981','iptal'=>'#ef4444','bekletiliyor'=>'#f59e0b'];
$priorityOptions = ['düşük','orta','yüksek','acil'];
$priorityColors  = ['düşük'=>'bg-slate-100 text-slate-500','orta'=>'bg-blue-100 text-blue-600','yüksek'=>'bg-orange-100 text-orange-600','acil'=>'bg-red-100 text-red-600'];

// Kategoriler + alt kategoriler (sort_order ile sıralı)
$catStmt = $pdo->query("SELECT id, name, color FROM task_categories ORDER BY name");
$categories = $catStmt->fetchAll();

$subcatsRaw = $pdo->query("SELECT * FROM task_subcategories ORDER BY category_id ASC, sort_order ASC, name ASC")->fetchAll();
$subcatMap = [];
foreach ($subcatsRaw as $sc) { $subcatMap[$sc['category_id']][] = $sc; }
foreach ($categories as &$cat) { $cat['subcategories'] = $subcatMap[$cat['id']] ?? []; }
unset($cat);

// Hedef sayfalar
$tpStmt = $pdo->prepare("SELECT id, url, keyword FROM target_pages WHERE project_id = ? ORDER BY url");
$tpStmt->execute([$projectId]);
$targetPages = $tpStmt->fetchAll();

// Atananlar
$assigneeStmt = $pdo->prepare("SELECT id, name FROM users WHERE role IN ('admin','staff') OR id IN (SELECT user_id FROM project_members WHERE project_id = ?) ORDER BY name");
$assigneeStmt->execute([$projectId]);
$assignees = $assigneeStmt->fetchAll();

// Ek sayıları
$attachmentCounts = [];
if (!empty($tasks)) {
    $ids = implode(',', array_column($tasks, 'id'));
    $attStmt = $pdo->query("SELECT task_id, COUNT(*) as cnt FROM task_attachments WHERE task_id IN ($ids) GROUP BY task_id");
    foreach ($attStmt->fetchAll() as $row) {
        $attachmentCounts[$row['task_id']] = (int)$row['cnt'];
    }
}

// HTML render
ob_start();
foreach ($tasks as $task) {
    renderTaskRow($task, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik, $statusLabels, $statusInlineStyles, $statusDotColors);
    renderTaskDetailRow($task, $isSeoTeam);
}
$html = ob_get_clean();

echo json_encode(['success' => true, 'html' => $html, 'count' => count($tasks)]);
