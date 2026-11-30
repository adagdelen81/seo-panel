<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
header('Content-Type: application/json');

// project_notifications tablosu yoksa oluştur
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS project_notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        project_id INT NOT NULL,
        type VARCHAR(50) NOT NULL DEFAULT 'general',
        title VARCHAR(255) NOT NULL,
        body TEXT DEFAULT NULL,
        user_name VARCHAR(200) DEFAULT NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_project_id (project_id),
        INDEX idx_is_read (is_read)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (PDOException $e) {}

$user      = currentUser();
$body      = json_decode(file_get_contents('php://input'), true) ?? [];
$action    = $_GET['action'] ?? $body['action'] ?? '';
$projectId = (int)($_GET['project_id'] ?? $body['project_id'] ?? 0);

// GET — bildirimleri listele
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!$projectId) { echo json_encode([]); exit; }

    $limit  = min(50, (int)($_GET['limit'] ?? 20));
    $unread = isset($_GET['unread_only']);

    $sql = "SELECT * FROM project_notifications WHERE project_id = ?";
    $params = [$projectId];
    if ($unread) { $sql .= " AND is_read = 0"; }
    $sql .= " ORDER BY created_at DESC LIMIT $limit";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Okunmamış sayısı
    $unreadStmt = $pdo->prepare("SELECT COUNT(*) FROM project_notifications WHERE project_id = ? AND is_read = 0");
    $unreadStmt->execute([$projectId]);
    $unreadCount = (int)$unreadStmt->fetchColumn();

    echo json_encode(['notifications' => $rows, 'unread_count' => $unreadCount]);
    exit;
}

// POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Okundu işaretle
    if ($action === 'mark_read') {
        $notifId = (int)($body['id'] ?? 0);
        if ($notifId) {
            $pdo->prepare("UPDATE project_notifications SET is_read=1 WHERE id=?")->execute([$notifId]);
        } elseif ($projectId) {
            // Tümünü okundu yap
            $pdo->prepare("UPDATE project_notifications SET is_read=1 WHERE project_id=?")->execute([$projectId]);
        }
        echo json_encode(['success' => true]);
        exit;
    }
}

echo json_encode(['error' => 'Geçersiz istek']);
