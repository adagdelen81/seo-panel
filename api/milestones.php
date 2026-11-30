<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
header('Content-Type: application/json');

$user      = currentUser();
$isSeoTeam = in_array($user['role'], ['admin', 'staff']);
$method    = $_SERVER['REQUEST_METHOD'];
$action    = $_GET['action'] ?? '';
$id        = (int)($_GET['id'] ?? 0);
$body      = json_decode(file_get_contents('php://input'), true) ?? [];


// Sözleşme başlangıcına göre mevcut ayı hesapla
function calcCurrentMonth(PDO $pdo, int $projectId): ?int {
    $s = $pdo->prepare("SELECT contract_start_date FROM projects WHERE id = ?");
    $s->execute([$projectId]);
    $r = $s->fetch();
    if (!$r || !$r['contract_start_date']) return null;
    $start = new DateTime($r['contract_start_date']);
    $now   = new DateTime();
    $diff  = $start->diff($now);
    return $diff->y * 12 + $diff->m + 1;
}

// ── REORDER (SEO — sort_order) ────────────────────────────────────
if ($method === 'POST' && $action === 'reorder') {
    if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }
    $order = $body['order'] ?? [];
    $stmt  = $pdo->prepare("UPDATE project_milestones SET sort_order = ? WHERE id = ?");
    foreach ($order as $item) {
        $stmt->execute([(int)$item['sort_order'], (int)$item['id']]);
    }
    echo json_encode(['success' => true, 'action' => 'reorder']);
    exit;
}

// ── CT REORDER (firma — ct_sort_order) ────────────────────────────
if ($method === 'POST' && $action === 'ct_reorder') {
    $order = $body['order'] ?? [];
    $stmt  = $pdo->prepare("UPDATE project_milestones SET ct_sort_order = ? WHERE id = ?");
    foreach ($order as $item) {
        $stmt->execute([(int)$item['sort_order'], (int)$item['id']]);
    }
    echo json_encode(['success' => true, 'action' => 'ct_reorder']);
    exit;
}

// ── CLONE ─────────────────────────────────────────────────────────
if ($method === 'POST' && $action === 'clone') {
    if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }
    $srcId = (int)($body['milestone_id'] ?? 0);
    $title = trim($body['title'] ?? '');
    if (!$srcId || !$title) { http_response_code(400); echo json_encode(['error' => 'Eksik alan']); exit; }

    $src = $pdo->prepare("SELECT * FROM project_milestones WHERE id = ?");
    $src->execute([$srcId]);
    $ms = $src->fetch();
    if (!$ms) { http_response_code(404); echo json_encode(['error' => 'Milestone bulunamadı']); exit; }

    // Mevcut milestone'ları aşağı kaydır, klonlanan en üste gelsin
    $pdo->prepare("UPDATE project_milestones SET sort_order = sort_order + 1, ct_sort_order = ct_sort_order + 1 WHERE project_id = ?")
        ->execute([$ms['project_id']]);

    $ins = $pdo->prepare("INSERT INTO project_milestones (project_id, title, description, due_date, sort_order, ct_sort_order, phase_id) VALUES (?, ?, ?, ?, 0, 0, ?)");
    $ins->execute([$ms['project_id'], $title, $ms['description'], $ms['due_date'], $ms['phase_id'] ?: null]);
    $newMsId = (int)$pdo->lastInsertId();

    $tasks = $pdo->prepare("SELECT * FROM tasks WHERE milestone_id = ?");
    $tasks->execute([$srcId]);
    $taskRows = $tasks->fetchAll();

    $cloneMonth = calcCurrentMonth($pdo, $ms['project_id']);

    $insTask = $pdo->prepare("INSERT INTO tasks
        (project_id, milestone_id, title, description, status, priority, category_id, subcategory_id, assignee_id, target_page_id, work_month, sort_order)
        VALUES (?, ?, ?, ?, 'beklemede', ?, ?, ?, ?, ?, ?, ?)");
    foreach ($taskRows as $t) {
        $insTask->execute([
            $t['project_id'], $newMsId, $t['title'], $t['description'],
            $t['priority'], $t['category_id'], $t['subcategory_id'],
            $t['assignee_id'], $t['target_page_id'],
            $cloneMonth ?? $t['work_month'],
            $t['sort_order']
        ]);
    }

    echo json_encode(['success' => true, 'milestone_id' => $newMsId, 'task_count' => count($taskRows)]);
    exit;
}

// ── CREATE ────────────────────────────────────────────────────────
if ($method === 'POST') {
    if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }
    $title       = trim($body['title'] ?? '');
    $description = trim($body['description'] ?? '');
    $due_date    = $body['due_date'] ?: null;
    $project_id  = (int)($body['project_id'] ?? 0);
    if (!$title || !$project_id) { http_response_code(400); echo json_encode(['error' => 'Eksik alan']); exit; }

    // Mevcut milestone'ları aşağı kaydır, yenisi en üste gelsin
    $pdo->prepare("UPDATE project_milestones SET sort_order = sort_order + 1, ct_sort_order = ct_sort_order + 1 WHERE project_id = ?")
        ->execute([$project_id]);

    $stmt = $pdo->prepare("INSERT INTO project_milestones (project_id, title, description, due_date, sort_order, ct_sort_order) VALUES (?, ?, ?, ?, 0, 0)");
    $stmt->execute([$project_id, $title, $description, $due_date]);
    $newId = $pdo->lastInsertId();
    $ms = $pdo->prepare("SELECT * FROM project_milestones WHERE id = ?");
    $ms->execute([$newId]);
    echo json_encode(['success' => true, 'milestone' => $ms->fetch()]);
    exit;
}

// ── UPDATE ────────────────────────────────────────────────────────
if ($method === 'PUT' && $id) {
    if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }
    $title       = trim($body['title'] ?? '');
    $description = trim($body['description'] ?? '');
    $due_date    = $body['due_date'] ?: null;
    $is_done     = isset($body['is_done']) ? (int)$body['is_done'] : null;
    if ($is_done !== null) {
        $pdo->prepare("UPDATE project_milestones SET is_done = ? WHERE id = ?")->execute([$is_done, $id]);
        echo json_encode(['success' => true]);
        exit;
    }
    if (!$title) { http_response_code(400); echo json_encode(['error' => 'Başlık gerekli']); exit; }
    $pdo->prepare("UPDATE project_milestones SET title = ?, description = ?, due_date = ? WHERE id = ?")->execute([$title, $description, $due_date, $id]);
    echo json_encode(['success' => true]);
    exit;
}

// ── DELETE ────────────────────────────────────────────────────────
if ($method === 'DELETE' && $id) {
    if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }
    // Önce içindeki görevleri sil
    $pdo->prepare("DELETE FROM tasks WHERE milestone_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM project_milestones WHERE id = ?")->execute([$id]);
    echo json_encode(['success' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Geçersiz istek']);
