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
require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/../includes/api_auth.php';
@ini_set('display_errors', 0);

$userId = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'];
$userName  = $_SESSION['user_name'] ?? 'SEO Ekibi';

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
        $stmt = $pdo->prepare("SELECT tp.*, tpg.name as group_name, (SELECT COUNT(*) FROM tasks WHERE target_page_id = tp.id) as task_count FROM target_pages tp LEFT JOIN target_page_groups tpg ON tp.group_id = tpg.id WHERE tp.project_id = ? ORDER BY tp.sort_order ASC, tp.created_at DESC");
        $stmt->execute([$projectId]);
        echo json_encode($stmt->fetchAll());
        break;

    case 'POST':
        if (!in_array($userRole, ['admin', 'staff'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Yalnızca SEO ekibi hedef sayfa ekleyebilir']);
            exit;
        }
        $data = json_decode(file_get_contents('php://input'), true);

        if (isset($data['action']) && $data['action'] === 'reorder') {
            $items = $data['items'] ?? [];
            foreach ($items as $item) {
                $stmt = $pdo->prepare("UPDATE target_pages SET sort_order = ?, group_id = ? WHERE id = ?");
                $stmt->execute([$item['order'], $item['group_id'] ?? null, $item['id']]);
            }
            echo json_encode(['success' => true]);
            exit;
        }

        $projectId = (int)($data['project_id'] ?? 0);
        $url = trim($data['url'] ?? '');
        $keyword = trim($data['keyword'] ?? '');
        $groupId = !empty($data['group_id']) ? (int)$data['group_id'] : null;

        if (!$projectId || !$url || !$keyword) {
            http_response_code(400);
            echo json_encode(['error' => 'Proje ID, URL ve anahtar kelime gereklidir']);
            exit;
        }

        $projCheck = $pdo->prepare("SELECT id FROM projects WHERE id = ?");
        $projCheck->execute([$projectId]);
        if (!$projCheck->fetch()) {
            http_response_code(404);
            echo json_encode(['error' => 'Proje bulunamadı']);
            exit;
        }

        $maxOrder = $pdo->prepare("SELECT COALESCE(MAX(sort_order), -1) + 1 FROM target_pages WHERE project_id = ? AND " . ($groupId ? "group_id = ?" : "group_id IS NULL"));
        $params = [$projectId];
        if ($groupId) $params[] = $groupId;
        $maxOrder->execute($params);
        $nextOrder = (int)$maxOrder->fetchColumn();

        $stmt = $pdo->prepare("INSERT INTO target_pages (project_id, url, keyword, group_id, sort_order) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$projectId, $url, $keyword, $groupId, $nextOrder]);
        $newId = $pdo->lastInsertId();

        addNotification($pdo, $projectId, 'page_added',
            'Yeni hedef sayfa eklendi',
            htmlspecialchars($keyword ?: $url),
            $userName ?? ''
        );

        echo json_encode(['success' => true, 'id' => $newId]);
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

        $check = $pdo->prepare("SELECT project_id FROM target_pages WHERE id = ?");
        $check->execute([$id]);
        $page = $check->fetch();
        if (!$page) {
            http_response_code(404);
            echo json_encode(['error' => 'Hedef sayfa bulunamadı']);
            exit;
        }

        $fields = [];
        $values = [];
        if (isset($data['url'])) { $fields[] = 'url = ?'; $values[] = $data['url']; }
        if (isset($data['keyword'])) { $fields[] = 'keyword = ?'; $values[] = $data['keyword']; }
        if (array_key_exists('group_id', $data)) { $fields[] = 'group_id = ?'; $values[] = !empty($data['group_id']) ? (int)$data['group_id'] : null; }

        if (!empty($fields)) {
            $values[] = $id;
            $stmt = $pdo->prepare("UPDATE target_pages SET " . implode(', ', $fields) . " WHERE id = ?");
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
        $pdo->prepare("DELETE FROM target_pages WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
