<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode(['error' => "PHP $errno: $errstr (line $errline)"]);
    exit;
});
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

header('Content-Type: application/json');
$userId   = $_SESSION['user_id']   ?? 0;
$userRole = $_SESSION['user_role'] ?? '';
$isSeoTeam = in_array($userRole, ['admin','staff']);
$body = json_decode(file_get_contents('php://input'), true) ?? [];
$method = $_SERVER['REQUEST_METHOD'];

if (!function_exists('canAccessProject')) {
    function canAccessProject($pdo, $pid, $uid, $role, $companyId) {
        if ($role === 'admin') return true;
        $s = $pdo->prepare("SELECT id FROM projects WHERE id=? AND (
            id IN (SELECT project_id FROM project_members WHERE user_id=?)
            OR company_id=?
        )");
        $s->execute([$pid, $uid, $companyId]);
        return $s->fetch() !== false;
    }
}
$companyId = $_SESSION['user_company_id'] ?? null;

switch ($method) {
    // ── GET: notları listele ──────────────────────────────────
    case 'GET':
        $pid = (int)($_GET['project_id'] ?? 0);
        if (!$pid || !canAccessProject($pdo, $pid, $userId, $userRole, $companyId)) {
            http_response_code(403); echo json_encode(['error'=>'Erişim yok']); exit;
        }
        $stmt = $pdo->prepare("SELECT n.*,
            COALESCE((SELECT name FROM task_categories WHERE id=n.category_id), '') as category_name,
            COALESCE((SELECT color FROM task_categories WHERE id=n.category_id), '') as category_color,
            COALESCE((SELECT name FROM users WHERE id=n.created_by), '') as creator_name,
            (SELECT COUNT(*) FROM project_note_attachments WHERE note_id=n.id) as att_count
            FROM project_notes n
            WHERE n.project_id=?
            ORDER BY n.sort_order ASC, n.created_at DESC");
        $stmt->execute([$pid]);
        echo json_encode($stmt->fetchAll());
        break;

    // ── POST: yeni not ────────────────────────────────────────
    case 'POST':
        // Firma kullanıcıları da not ekleyebilir
        $pid   = (int)($body['project_id'] ?? 0);
        $title = trim($body['title'] ?? '');
        if (!$pid || !$title) { http_response_code(400); echo json_encode(['error'=>'Başlık gerekli']); exit; }
        if (!canAccessProject($pdo, $pid, $userId, $userRole, $companyId)) {
            http_response_code(403); echo json_encode(['error'=>'Erişim yok']); exit;
        }
        // En üste ekle: mevcut sort_order'ları +1 yap
        $pdo->prepare("UPDATE project_notes SET sort_order = sort_order + 1 WHERE project_id = ?")
            ->execute([$pid]);
        $stmt = $pdo->prepare("INSERT INTO project_notes (project_id, title, body, category_id, created_by, sort_order)
            VALUES (?,?,?,?,?,0)");
        $stmt->execute([$pid, $title, $body['body'] ?? null,
            $body['category_id'] ?: null, $userId]);
        echo json_encode(['success'=>true, 'id'=>$pdo->lastInsertId()]);
        break;

    // ── PUT: güncelle / toggle done / reorder ────────────────
    case 'PUT':
        // Reorder — firma da yapabilir
        if (isset($body['reorder'])) {
            foreach ($body['reorder'] as $item) {
                $pdo->prepare("UPDATE project_notes SET sort_order=? WHERE id=?")
                    ->execute([(int)$item['sort_order'], (int)$item['id']]);
            }
            echo json_encode(['success'=>true]); exit;
        }

        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { http_response_code(400); echo json_encode(['error'=>'ID gerekli']); exit; }

        // is_done toggle — herkes yapabilir (kendi notu değilse bile)
        $fields = []; $values = [];
        if (array_key_exists('is_done', $body)) {
            $fields[]='is_done=?'; $values[]=(int)$body['is_done'];
        }
        // Düzenleme (başlık/içerik) — SEO ekibi veya notun sahibi
        if (!empty($body['title']) || isset($body['body']) || isset($body['category_id'])) {
            $noteRow = $pdo->prepare("SELECT created_by FROM project_notes WHERE id=?");
            $noteRow->execute([$id]);
            $noteOwner = (int)($noteRow->fetchColumn() ?: 0);
            if (!$isSeoTeam && $noteOwner !== (int)$userId) {
                http_response_code(403); echo json_encode(['error'=>'Yetkisiz']); exit;
            }
            if (isset($body['title']))       { $fields[]='title=?';       $values[]=$body['title']; }
            if (isset($body['body']))        { $fields[]='body=?';        $values[]=$body['body']; }
            if (isset($body['category_id'])) { $fields[]='category_id=?'; $values[]=$body['category_id'] ?: null; }
        }

        if (empty($fields)) { echo json_encode(['success'=>true]); exit; }
        $values[] = $id;
        $pdo->prepare("UPDATE project_notes SET ".implode(',',$fields)." WHERE id=?")->execute($values);
        echo json_encode(['success'=>true]);
        break;

    // ── DELETE — SEO ekibi veya notun sahibi ─────────────────
    case 'DELETE':
        $id = (int)($_GET['id'] ?? 0);
        if ($id) {
            $noteRow = $pdo->prepare("SELECT created_by FROM project_notes WHERE id=?");
            $noteRow->execute([$id]);
            $noteOwner = (int)($noteRow->fetchColumn() ?: 0);
            if (!$isSeoTeam && $noteOwner !== (int)$userId) {
                http_response_code(403); echo json_encode(['error'=>'Yetkisiz']); exit;
            }
        }
        if (!$isSeoTeam && !$id) { http_response_code(403); echo json_encode(['error'=>'Yetkisiz']); exit; }
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { http_response_code(400); echo json_encode(['error'=>'ID gerekli']); exit; }
        // Dosya eklerini sil
        $atts = $pdo->prepare("SELECT file_path FROM project_note_attachments WHERE note_id=? AND type='file'");
        $atts->execute([$id]);
        foreach ($atts->fetchAll() as $a) {
            $fp = __DIR__.'/../'.$a['file_path'];
            if (file_exists($fp)) @unlink($fp);
        }
        $pdo->prepare("DELETE FROM project_notes WHERE id=?")->execute([$id]);
        echo json_encode(['success'=>true]);
        break;
}
