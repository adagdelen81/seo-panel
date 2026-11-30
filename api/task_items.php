<?php
ini_set('display_errors', 0);
error_reporting(0);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';
if (file_exists(__DIR__ . '/../includes/notifications.php')) require_once __DIR__ . '/../includes/notifications.php';

header('Content-Type: application/json; charset=utf-8');

// task_items tablosu yoksa oluştur
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS task_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        task_id INT NOT NULL,
        content TEXT NOT NULL,
        is_used TINYINT(1) NOT NULL DEFAULT 0,
        sort_order INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (PDOException $e) {}

$userId   = $_SESSION['user_id'] ?? 0;
$userRole = $_SESSION['user_role'] ?? '';
$method   = $_SERVER['REQUEST_METHOD'];
$id       = (int)($_GET['id'] ?? 0);
$taskId   = (int)($_GET['task_id'] ?? 0);
$isSeo    = in_array($userRole, ['admin', 'staff']);

switch ($method) {
    case 'GET':
        if (!$taskId) { http_response_code(400); echo json_encode([]); exit; }
        $stmt = $pdo->prepare("SELECT * FROM task_items WHERE task_id=? ORDER BY sort_order ASC, id ASC");
        $stmt->execute([$taskId]);
        echo json_encode($stmt->fetchAll());
        break;

    case 'POST':
        $data    = json_decode(file_get_contents('php://input'), true) ?? [];
        $taskId2 = (int)($data['task_id'] ?? 0);
        $content = trim($data['content'] ?? '');
        if (!$taskId2 || !$content) { http_response_code(400); echo json_encode(['error' => 'Eksik alan']); exit; }

        // Birden fazla satır desteği
        $lines = array_filter(array_map('trim', explode("\n", $content)));
        $maxOrd = $pdo->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM task_items WHERE task_id=?");
        $maxOrd->execute([$taskId2]);
        $order = (int)$maxOrd->fetchColumn();
        $stmt  = $pdo->prepare("INSERT INTO task_items (task_id, content, sort_order) VALUES (?,?,?)");
        $ids   = [];
        foreach ($lines as $line) {
            $stmt->execute([$taskId2, $line, $order++]);
            $ids[] = (int)$pdo->lastInsertId();
        }
        // Eklenen maddeleri döndür
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $newItems = $pdo->prepare("SELECT * FROM task_items WHERE id IN ($placeholders) ORDER BY sort_order ASC");
        $newItems->execute($ids);
        $result = $newItems->fetchAll();
        // Bildirim
        try {
            $ti = $pdo->prepare("SELECT project_id, title FROM tasks WHERE id = ?");
            $ti->execute([$taskId2]);
            $tr = $ti->fetch();
            if ($tr) {
                $uname = $_SESSION['user_name'] ?? 'SEO Ekibi';
                if (function_exists('addNotification')) addNotification($pdo, (int)$tr['project_id'], 'task_item_added',
                    count($ids) . ' madde eklendi',
                    htmlspecialchars($tr['title']), $uname);
            }
        } catch (Exception $e) {}
        echo json_encode(['success' => true, 'items' => $result]);
        break;

    case 'PUT':
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gerekli']); exit; }
        $data   = json_decode(file_get_contents('php://input'), true) ?? [];
        $fields = []; $vals = [];
        if (isset($data['content']))    { $fields[] = 'content=?';    $vals[] = $data['content']; }
        if (isset($data['is_used']))    { $fields[] = 'is_used=?';    $vals[] = $data['is_used'] ? 1 : 0; }
        if (isset($data['sort_order'])) { $fields[] = 'sort_order=?'; $vals[] = (int)$data['sort_order']; }
        if ($fields) { $vals[] = $id; $pdo->prepare("UPDATE task_items SET ".implode(',',$fields)." WHERE id=?")->execute($vals); }
        echo json_encode(['success' => true]);
        break;

    case 'DELETE':
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gerekli']); exit; }
        $pdo->prepare("DELETE FROM task_items WHERE id=?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405); echo json_encode(['error' => 'Method not allowed']);
}
