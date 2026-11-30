<?php
// Hataları JSON olarak döndür, HTML çıktısını engelle
ini_set('display_errors', 0);
error_reporting(0);
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if ($errno & (E_ERROR | E_WARNING | E_PARSE)) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(500);
        }
        echo json_encode(['error' => "Sunucu hatası: $errstr"]);
        exit;
    }
    return true;
});

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';
@ini_set('display_errors', 0);

$userId = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'];

if (!function_exists('canAccessProject')) {
function canAccessProject($pdo, $projectId, $userId, $userRole) {
    if (in_array($userRole, ['admin', 'staff'])) return true;
    $stmt = $pdo->prepare("SELECT id FROM projects WHERE id = ? AND (client_id = ? OR id IN (SELECT project_id FROM project_members WHERE user_id = ?))");
    $stmt->execute([$projectId, $userId, $userId]);
    return $stmt->fetch() !== false;
}
}

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        $projectId = (int)($_GET['project_id'] ?? 0);
        if (!$projectId) {
            http_response_code(400);
            echo json_encode(['error' => 'Proje ID gereklidir']);
            exit;
        }
        if (!canAccessProject($pdo, $projectId, $userId, $userRole)) {
            http_response_code(403);
            echo json_encode(['error' => 'Bu projeye erişim yetkiniz yok']);
            exit;
        }
        $stmt = $pdo->prepare("SELECT * FROM target_page_groups WHERE project_id = ? ORDER BY sort_order ASC, created_at ASC");
        $stmt->execute([$projectId]);
        echo json_encode($stmt->fetchAll());
        break;

    case 'POST':
        if (!in_array($userRole, ['admin', 'staff'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Yalnızca SEO ekibi grup ekleyebilir']);
            exit;
        }
        $data = json_decode(file_get_contents('php://input'), true);

        if (isset($data['action']) && $data['action'] === 'reorder') {
            $items = $data['items'] ?? [];
            foreach ($items as $item) {
                $pdo->prepare("UPDATE target_page_groups SET sort_order = ? WHERE id = ?")->execute([$item['order'], $item['id']]);
            }
            echo json_encode(['success' => true]);
            exit;
        }

        $projectId = (int)($data['project_id'] ?? 0);
        $name = trim($data['name'] ?? '');

        if (!$projectId || !$name) {
            http_response_code(400);
            echo json_encode(['error' => 'Proje ID ve grup adı gereklidir']);
            exit;
        }

        $projCheck = $pdo->prepare("SELECT id FROM projects WHERE id = ?");
        $projCheck->execute([$projectId]);
        if (!$projCheck->fetch()) {
            http_response_code(404);
            echo json_encode(['error' => 'Proje bulunamadı']);
            exit;
        }

        $maxOrder = $pdo->prepare("SELECT COALESCE(MAX(sort_order), -1) + 1 FROM target_page_groups WHERE project_id = ?");
        $maxOrder->execute([$projectId]);
        $nextOrder = (int)$maxOrder->fetchColumn();

        $stmt = $pdo->prepare("INSERT INTO target_page_groups (project_id, name, sort_order) VALUES (?, ?, ?)");
        $stmt->execute([$projectId, $name, $nextOrder]);
        echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        break;

    case 'PUT':
        if (!in_array($userRole, ['admin', 'staff'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Yalnızca SEO ekibi düzenleyebilir']);
            exit;
        }
        $id = (int)($_GET['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['error' => 'ID gereklidir']);
            exit;
        }

        $check = $pdo->prepare("SELECT id FROM target_page_groups WHERE id = ?");
        $check->execute([$id]);
        if (!$check->fetch()) {
            http_response_code(404);
            echo json_encode(['error' => 'Grup bulunamadı']);
            exit;
        }

        $fields = [];
        $values = [];
        if (isset($data['name'])) { $fields[] = 'name = ?'; $values[] = trim($data['name']); }
        if (isset($data['sort_order'])) { $fields[] = 'sort_order = ?'; $values[] = (int)$data['sort_order']; }

        if (!empty($fields)) {
            $values[] = $id;
            $stmt = $pdo->prepare("UPDATE target_page_groups SET " . implode(', ', $fields) . " WHERE id = ?");
            $stmt->execute($values);
        }
        echo json_encode(['success' => true]);
        break;

    case 'DELETE':
        if (!in_array($userRole, ['admin', 'staff'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Yalnızca SEO ekibi silebilir']);
            exit;
        }
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['error' => 'ID gereklidir']);
            exit;
        }
        $pdo->prepare("DELETE FROM target_page_groups WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
