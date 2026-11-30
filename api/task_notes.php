<?php
ini_set('display_errors', 0);
error_reporting(0);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';
if (file_exists(__DIR__ . '/../includes/notifications.php')) require_once __DIR__ . '/../includes/notifications.php';

header('Content-Type: application/json; charset=utf-8');

// task_notes tablosu yoksa oluştur
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS task_notes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        task_id INT NOT NULL,
        content TEXT NOT NULL,
        user_id INT DEFAULT NULL,
        user_name VARCHAR(200) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (PDOException $e) {}

$userId   = $_SESSION['user_id'] ?? 0;
$userName = $_SESSION['user_name'] ?? 'Kullanıcı';
$userRole = $_SESSION['user_role'] ?? '';
$method   = $_SERVER['REQUEST_METHOD'];
$id       = (int)($_GET['id'] ?? 0);
$taskId   = (int)($_GET['task_id'] ?? 0);

switch ($method) {
    case 'GET':
        if (!$taskId) { http_response_code(400); echo json_encode([]); exit; }
        $stmt = $pdo->prepare("SELECT * FROM task_notes WHERE task_id=? ORDER BY created_at DESC");
        $stmt->execute([$taskId]);
        echo json_encode($stmt->fetchAll());
        break;

    case 'POST':
        $data    = json_decode(file_get_contents('php://input'), true) ?? [];
        $taskId2 = (int)($data['task_id'] ?? 0);
        $content = trim($data['content'] ?? '');
        if (!$taskId2 || !$content) { http_response_code(400); echo json_encode(['error' => 'Eksik alan']); exit; }
        $pdo->prepare("INSERT INTO task_notes (task_id, content, user_id, user_name) VALUES (?,?,?,?)")
            ->execute([$taskId2, $content, $userId ?: null, $userName]);
        $newId = (int)$pdo->lastInsertId();
        $note  = $pdo->prepare("SELECT * FROM task_notes WHERE id=?");
        $note->execute([$newId]);
        $noteRow = $note->fetch();
        // Bildirim
        try {
            $ti = $pdo->prepare("SELECT project_id, title FROM tasks WHERE id = ?");
            $ti->execute([$taskId2]);
            $tr = $ti->fetch();
            if ($tr) {
                if (function_exists('addNotification')) addNotification($pdo, (int)$tr['project_id'], 'task_note_added',
                    'Göreve not eklendi',
                    htmlspecialchars($tr['title']), $userName);
            }
        } catch (Exception $e) {}
        echo json_encode(['success' => true, 'note' => $noteRow]);
        break;

    case 'DELETE':
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gerekli']); exit; }
        // Sadece kendi notunu veya admin silebilir
        $check = $pdo->prepare("SELECT user_id FROM task_notes WHERE id=?");
        $check->execute([$id]);
        $note  = $check->fetch();
        if (!$note) { http_response_code(404); echo json_encode(['error' => 'Not bulunamadı']); exit; }
        if ($userRole !== 'admin' && $note['user_id'] != $userId) {
            http_response_code(403); echo json_encode(['error' => 'Yetkiniz yok']); exit;
        }
        $pdo->prepare("DELETE FROM task_notes WHERE id=?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405); echo json_encode(['error' => 'Method not allowed']);
}
