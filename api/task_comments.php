<?php
ini_set('display_errors', 0);
error_reporting(0);
set_error_handler(function($errno, $errstr) {
    if ($errno & (E_ERROR | E_WARNING | E_PARSE)) {
        if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); http_response_code(500); }
        echo json_encode(['error' => "Sunucu hatası: $errstr"]); exit;
    }
    return true;
});

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

$userId   = (int)$_SESSION['user_id'];
$userRole = $_SESSION['user_role'];

// Kullanıcının göreve erişim yetkisi var mı?
function canAccessTask($pdo, $taskId, $userId, $userRole, $companyId) {
    if (in_array($userRole, ['admin', 'staff'])) return true;
    $stmt = $pdo->prepare("SELECT t.project_id FROM tasks t WHERE t.id = ?");
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();
    if (!$task) return false;

    // company_id üzerinden proje erişimi
    if ($companyId) {
        $stmt = $pdo->prepare("SELECT id FROM projects WHERE id = ? AND company_id = ?");
        $stmt->execute([$task['project_id'], $companyId]);
        if ($stmt->fetch()) return true;
    }
    // project_members fallback
    $stmt = $pdo->prepare("SELECT 1 FROM project_members WHERE project_id = ? AND user_id = ?");
    $stmt->execute([$task['project_id'], $userId]);
    if ($stmt->fetch()) return true;

    // client_id fallback (eski yapı)
    $stmt = $pdo->prepare("SELECT id FROM projects WHERE id = ? AND client_id = ?");
    $stmt->execute([$task['project_id'], $userId]);
    return (bool)$stmt->fetch();
}

$method = $_SERVER['REQUEST_METHOD'];

// ── GET unread_counts: Projedeki okunmamış yorum sayıları ────────
if ($method === 'GET' && isset($_GET['unread_counts'])) {
    $projectId = (int)($_GET['project_id'] ?? 0);
    if (!$projectId) { http_response_code(400); echo json_encode(['error' => 'project_id gerekli']); exit; }

    $stmt = $pdo->prepare("
        SELECT c.task_id,
               t.title as task_title,
               COUNT(*) as unread_count
        FROM task_comments c
        JOIN tasks t ON t.id = c.task_id
        WHERE t.project_id = ?
          AND c.created_at > COALESCE(
              (SELECT last_read_at FROM task_comment_reads
               WHERE user_id = ? AND task_id = c.task_id),
              '2000-01-01'
          )
          AND c.user_id != ?
        GROUP BY c.task_id, t.title
    ");
    $stmt->execute([$projectId, $userId, $userId]);
    $rows = $stmt->fetchAll();

    $counts = [];
    $tasks  = [];
    foreach ($rows as $row) {
        $tid = (int)$row['task_id'];
        $counts[$tid] = (int)$row['unread_count'];
        $tasks[$tid]  = $row['task_title'];
    }
    echo json_encode(['counts' => $counts, 'tasks' => $tasks]);
    exit;
}

// ── GET: Yorumları listele ───────────────────────────────────────────────────
if ($method === 'GET') {
    $taskId    = (int)($_GET['task_id'] ?? 0);
    $companyId = $_SESSION['user_company_id'] ?? null;
    if (!$taskId || !canAccessTask($pdo, $taskId, $userId, $userRole, $companyId)) {
        http_response_code(403); echo json_encode(['error' => 'Erişim yetkiniz yok']); exit;
    }
    $stmt = $pdo->prepare("
        SELECT c.*, u.name as user_name, u.display_name as user_display_name, u.role as user_role,
               ru.name as reply_to_name, ru.display_name as reply_to_display_name, rc.body as reply_to_body
        FROM task_comments c
        JOIN users u ON u.id = c.user_id
        LEFT JOIN task_comments rc ON rc.id = c.reply_to
        LEFT JOIN users ru ON ru.id = rc.user_id
        WHERE c.task_id = ?
        ORDER BY c.created_at ASC
    ");
    $stmt->execute([$taskId]);
    $comments = $stmt->fetchAll();

    // Her yorum için eklerini çek
    foreach ($comments as &$comment) {
        $attStmt = $pdo->prepare("SELECT * FROM task_comment_attachments WHERE comment_id = ? ORDER BY id ASC");
        $attStmt->execute([$comment['id']]);
        $comment['attachments'] = $attStmt->fetchAll();
    }
    echo json_encode($comments);
    exit;
}

// ── POST: Yorum ekle (multipart form — dosya ile) ───────────────────────────
if ($method === 'POST') {
    $taskId    = (int)($_POST['task_id'] ?? 0);
    $body      = trim($_POST['body'] ?? '');
    $replyTo   = !empty($_POST['reply_to']) ? (int)$_POST['reply_to'] : null;
    $companyId = $_SESSION['user_company_id'] ?? null;

    if (!$taskId || !$body) { http_response_code(400); echo json_encode(['error' => 'Görev ve mesaj zorunludur']); exit; }
    if (!canAccessTask($pdo, $taskId, $userId, $userRole, $companyId)) {
        http_response_code(403); echo json_encode(['error' => 'Erişim yetkiniz yok']); exit;
    }

    $pdo->prepare("INSERT INTO task_comments (task_id, user_id, body, reply_to) VALUES (?, ?, ?, ?)")
        ->execute([$taskId, $userId, $body, $replyTo]);
    $commentId = (int)$pdo->lastInsertId();

    // Dosya yükleme
    $uploadDir = __DIR__ . '/../uploads/comments/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

    $allowedMimes = [
        'image/jpeg','image/png','image/gif','image/webp',
        'application/pdf',
        'video/mp4','video/webm','video/quicktime','video/x-msvideo',
    ];
    $maxSize = 100 * 1024 * 1024; // 100 MB

    if (!empty($_FILES['files']['name'][0])) {
        $files = $_FILES['files'];
        $count = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
            if ($files['size'][$i] > $maxSize) continue;
            $mime = mime_content_type($files['tmp_name'][$i]);
            if (!in_array($mime, $allowedMimes)) continue;

            $ext      = pathinfo($files['name'][$i], PATHINFO_EXTENSION);
            $unique   = uniqid('c_', true) . '.' . strtolower($ext);
            $destPath = $uploadDir . $unique;

            if (move_uploaded_file($files['tmp_name'][$i], $destPath)) {
                $pdo->prepare("INSERT INTO task_comment_attachments (comment_id, file_name, file_path, file_size, mime_type) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$commentId, $files['name'][$i], 'uploads/comments/' . $unique, $files['size'][$i], $mime]);
            }
        }
    }

    // Yeni yorumu tüm ekleriyle döndür
    $stmt = $pdo->prepare("SELECT c.*, u.name as user_name, u.display_name as user_display_name, u.role as user_role,
        ru.name as reply_to_name, ru.display_name as reply_to_display_name, rc.body as reply_to_body
        FROM task_comments c JOIN users u ON u.id = c.user_id
        LEFT JOIN task_comments rc ON rc.id = c.reply_to
        LEFT JOIN users ru ON ru.id = rc.user_id
        WHERE c.id = ?");
    $stmt->execute([$commentId]);
    $comment = $stmt->fetch();
    $attStmt = $pdo->prepare("SELECT * FROM task_comment_attachments WHERE comment_id = ?");
    $attStmt->execute([$commentId]);
    $comment['attachments'] = $attStmt->fetchAll();

    echo json_encode($comment);
    exit;
}

// ── DELETE: Yorum sil (sadece yazar veya SEO ekibi) ─────────────────────────
if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }

    $stmt = $pdo->prepare("SELECT * FROM task_comments WHERE id = ?");
    $stmt->execute([$id]);
    $comment = $stmt->fetch();
    if (!$comment) { http_response_code(404); echo json_encode(['error' => 'Yorum bulunamadı']); exit; }

    // Yalnızca yazar veya SEO ekibi silebilir
    if ($comment['user_id'] != $userId && !in_array($userRole, ['admin','staff'])) {
        http_response_code(403); echo json_encode(['error' => 'Bu yorumu silemezsiniz']); exit;
    }

    // Ekleri disk'ten sil
    $attStmt = $pdo->prepare("SELECT file_path FROM task_comment_attachments WHERE comment_id = ?");
    $attStmt->execute([$id]);
    foreach ($attStmt->fetchAll() as $att) {
        $full = __DIR__ . '/../' . $att['file_path'];
        if (file_exists($full)) unlink($full);
    }

    $pdo->prepare("DELETE FROM task_comments WHERE id = ?")->execute([$id]);
    echo json_encode(['success' => true]);
    exit;
}

// ── PATCH: Görüldü olarak işaretle ──────────────────────────────
if ($method === 'PATCH') {
    $body_raw  = json_decode(file_get_contents('php://input'), true) ?? [];
    $taskId    = (int)($body_raw['task_id'] ?? $_GET['task_id'] ?? 0);
    $companyId = $_SESSION['user_company_id'] ?? null;
    if (!$taskId || !canAccessTask($pdo, $taskId, $userId, $userRole, $companyId)) {
        http_response_code(403); echo json_encode(['error' => 'Erişim yetkiniz yok']); exit;
    }
    $pdo->prepare("INSERT INTO task_comment_reads (user_id, task_id, last_read_at)
        VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE last_read_at = NOW()")
        ->execute([$userId, $taskId]);
    echo json_encode(['success' => true]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
