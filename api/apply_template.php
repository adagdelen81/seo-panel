<?php
ini_set('display_errors', 0); error_reporting(E_ALL);
set_error_handler(function($no,$str,$file,$line){
    if(!headers_sent()){header('Content-Type: application/json; charset=utf-8');http_response_code(500);}
    echo json_encode(['error'=>"$str (satır $line)"]);exit;
});
register_shutdown_function(function(){
    $e=error_get_last();
    if($e&&in_array($e['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR])){
        if(!headers_sent()){header('Content-Type: application/json; charset=utf-8');http_response_code(500);}
        echo json_encode(['error'=>"Fatal: ".$e['message']]);
    }
});

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';
header('Content-Type: application/json; charset=utf-8');

if (!in_array($_SESSION['user_role'], ['admin','staff'])) {
    http_response_code(403); echo json_encode(['error'=>'Yetkisiz']); exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); echo json_encode(['error'=>'Sadece POST']); exit;
}

$data       = json_decode(file_get_contents('php://input'), true);
$projectId  = (int)($data['project_id']  ?? 0);
$templateId = (int)($data['template_id'] ?? 0);

if (!$projectId || !$templateId) {
    http_response_code(400); echo json_encode(['error'=>'project_id ve template_id gereklidir']); exit;
}

// Şablon milestone'larını getir
$msStmt = $pdo->prepare("SELECT * FROM project_template_milestones WHERE template_id = ? ORDER BY sort_order ASC");
$msStmt->execute([$templateId]);
$tplMilestones = $msStmt->fetchAll();

// Şablon görevlerini getir
$tsStmt = $pdo->prepare("SELECT * FROM project_template_tasks WHERE template_id = ? ORDER BY template_milestone_id ASC, sort_order ASC");
$tsStmt->execute([$templateId]);
$tplTasks = $tsStmt->fetchAll();

if (empty($tplTasks)) {
    echo json_encode(['success'=>true, 'created'=>0, 'message'=>'Şablonda görev yok']); exit;
}

// Mevcut max sort_order
$maxOrd = $pdo->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM tasks WHERE project_id=?");
$maxOrd->execute([$projectId]);
$startOrder = (int)$maxOrd->fetchColumn();

// Şablon milestone → proje milestone eşleştirme haritası
$msMap = []; // template_milestone_id => project milestone_id

foreach ($tplMilestones as $tplMs) {
    // Aynı isimli milestone projede var mı?
    $existing = $pdo->prepare("SELECT id FROM project_milestones WHERE project_id = ? AND title = ? LIMIT 1");
    $existing->execute([$projectId, $tplMs['title']]);
    $existingMs = $existing->fetchColumn();

    if ($existingMs) {
        // Çakışma var — yeni isimle oluştur
        $suffix = 2;
        $newTitle = $tplMs['title'] . ' (' . $suffix . ')';
        while (true) {
            $check = $pdo->prepare("SELECT COUNT(*) FROM project_milestones WHERE project_id = ? AND title = ?");
            $check->execute([$projectId, $newTitle]);
            if ((int)$check->fetchColumn() === 0) break;
            $suffix++;
            $newTitle = $tplMs['title'] . ' (' . $suffix . ')';
        }
        $ins = $pdo->prepare("INSERT INTO project_milestones (project_id, title) VALUES (?,?)");
        $ins->execute([$projectId, $newTitle]);
        $msMap[$tplMs['id']] = (int)$pdo->lastInsertId();
    } else {
        $ins = $pdo->prepare("INSERT INTO project_milestones (project_id, title) VALUES (?,?)");
        $ins->execute([$projectId, $tplMs['title']]);
        $msMap[$tplMs['id']] = (int)$pdo->lastInsertId();
    }
}

// Görevleri ekle
$insert = $pdo->prepare("INSERT INTO tasks
    (project_id, milestone_id, title, description, priority, category_id, status, sort_order)
    VALUES (?,?,?,?,?,?,'beklemede',?)");

$created = 0;
foreach ($tplTasks as $i => $t) {
    $milestoneId = null;
    if (!empty($t['template_milestone_id']) && isset($msMap[$t['template_milestone_id']])) {
        $milestoneId = $msMap[$t['template_milestone_id']];
    }
    $insert->execute([
        $projectId,
        $milestoneId,
        $t['title'],
        $t['description'],
        $t['priority'],
        $t['category_id'],
        $startOrder + $i,
    ]);
    $created++;
}

// Şablon özet bilgisi
$tplInfo = $pdo->prepare("SELECT name FROM project_templates WHERE id=?");
$tplInfo->execute([$templateId]);
$tplName = $tplInfo->fetchColumn();

echo json_encode([
    'success'    => true,
    'created'    => $created,
    'milestones' => count($msMap),
    'template'   => $tplName,
]);
