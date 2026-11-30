<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

header('Content-Type: application/json');

$user      = currentUser();
$isSeoTeam = in_array($user['role'], ['admin', 'staff']);
$method    = $_SERVER['REQUEST_METHOD'];
$action    = $_GET['action'] ?? '';
$id        = (int)($_GET['id'] ?? 0);
$body      = json_decode(file_get_contents('php://input'), true) ?? [];

// ── REORDER ──────────────────────────────────────────────────────
if ($method === 'POST' && $action === 'reorder') {
    if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }
    $order = $body['order'] ?? [];
    $stmt  = $pdo->prepare("UPDATE project_phases SET sort_order = ? WHERE id = ?");
    foreach ($order as $item) {
        $stmt->execute([(int)$item['sort_order'], (int)$item['id']]);
    }
    echo json_encode(['success' => true]);
    exit;
}

// ── MS ASSIGN (milestone'u faza ata / fazdan çıkar) ───────────────
if ($method === 'POST' && $action === 'assign_ms') {
    if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }
    $msId   = (int)($body['milestone_id'] ?? 0);
    $phaseId = $body['phase_id'] ? (int)$body['phase_id'] : null;
    if (!$msId) { http_response_code(400); echo json_encode(['error' => 'milestone_id gerekli']); exit; }
    $pdo->prepare("UPDATE project_milestones SET phase_id = ? WHERE id = ?")
        ->execute([$phaseId, $msId]);
    echo json_encode(['success' => true]);
    exit;
}

// ── GET ───────────────────────────────────────────────────────────
if ($method === 'GET') {
    $projectId = (int)($_GET['project_id'] ?? 0);
    if (!$projectId) { http_response_code(400); echo json_encode(['error' => 'project_id gerekli']); exit; }
    $stmt = $pdo->prepare("SELECT p.*,
        (SELECT COUNT(*) FROM project_milestones WHERE phase_id = p.id) as ms_count,
        (SELECT COUNT(*) FROM project_milestones WHERE phase_id = p.id AND is_done = 1) as ms_done
        FROM project_phases p
        WHERE p.project_id = ?
        ORDER BY p.sort_order ASC, p.created_at DESC");
    $stmt->execute([$projectId]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// ── CREATE ────────────────────────────────────────────────────────
if ($method === 'POST') {
    if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }
    $projectId = (int)($body['project_id'] ?? 0);
    $title     = trim($body['title'] ?? '');
    if (!$projectId || !$title) { http_response_code(400); echo json_encode(['error' => 'Eksik alan']); exit; }

    // Yeni faz en üste gelsin
    $pdo->prepare("UPDATE project_phases SET sort_order = sort_order + 1 WHERE project_id = ?")
        ->execute([$projectId]);
    $pdo->prepare("INSERT INTO project_phases (project_id, title, description, sort_order) VALUES (?, ?, ?, 0)")
        ->execute([$projectId, $title, $body['description'] ?? null]);
    $newId = $pdo->lastInsertId();
    $row = $pdo->prepare("SELECT p.*, 0 as ms_count, 0 as ms_done FROM project_phases p WHERE p.id = ?");
    $row->execute([$newId]);
    echo json_encode(['success' => true, 'phase' => $row->fetch()]);
    exit;
}

// ── UPDATE ────────────────────────────────────────────────────────
if ($method === 'PUT' && $id) {
    if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }
    $fields = []; $values = [];
    if (isset($body['title']))        { $fields[] = 'title = ?';        $values[] = $body['title']; }
    if (isset($body['description']))  { $fields[] = 'description = ?';  $values[] = $body['description']; }
    if (isset($body['is_collapsed'])) { $fields[] = 'is_collapsed = ?'; $values[] = (int)$body['is_collapsed']; }
    if (empty($fields)) { echo json_encode(['success' => true]); exit; }
    $values[] = $id;
    $pdo->prepare("UPDATE project_phases SET " . implode(', ', $fields) . " WHERE id = ?")
        ->execute($values);
    echo json_encode(['success' => true]);
    exit;
}

// ── DELETE ────────────────────────────────────────────────────────
if ($method === 'DELETE' && $id) {
    if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }
    // Milestone'ların phase_id'sini null yap
    $pdo->prepare("UPDATE project_milestones SET phase_id = NULL WHERE phase_id = ?")
        ->execute([$id]);
    $pdo->prepare("DELETE FROM project_phases WHERE id = ?")
        ->execute([$id]);
    echo json_encode(['success' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Geçersiz istek']);
