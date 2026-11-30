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

function canAccessTask($pdo, $taskId, $userId, $userRole) {
    if (in_array($userRole, ['admin', 'staff'])) return true;
    $stmt = $pdo->prepare("SELECT t.project_id FROM tasks t WHERE t.id = ?");
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();
    if (!$task) return false;
    $companyId = $_SESSION['user_company_id'] ?? null;
    if ($companyId) {
        $stmt = $pdo->prepare("SELECT id FROM projects WHERE id = ? AND company_id = ?");
        $stmt->execute([$task['project_id'], $companyId]);
        if ($stmt->fetch()) return true;
    }
    // project_members fallback
    $stmt = $pdo->prepare("SELECT 1 FROM project_members WHERE project_id = ? AND user_id = ?");
    $stmt->execute([$task['project_id'], $userId]);
    if ($stmt->fetch()) return true;
    // client_id fallback
    $stmt = $pdo->prepare("SELECT id FROM projects WHERE id = ? AND client_id = ?");
    $stmt->execute([$task['project_id'], $userId]);
    return (bool)$stmt->fetch();
}

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        $taskId = (int)($_GET['task_id'] ?? 0);
        if (!$taskId || !canAccessTask($pdo, $taskId, $userId, $userRole)) {
            http_response_code(403);
            echo json_encode(['error' => 'Erişim yetkiniz yok']);
            exit;
        }
        $stmt = $pdo->prepare("SELECT * FROM task_attachments WHERE task_id = ? ORDER BY created_at DESC");
        $stmt->execute([$taskId]);
        echo json_encode($stmt->fetchAll());
        break;

    case 'POST':
        $taskId = (int)($_POST['task_id'] ?? $_GET['task_id'] ?? 0);
        if (!$taskId || !canAccessTask($pdo, $taskId, $userId, $userRole)) {
            http_response_code(403);
            echo json_encode(['error' => 'Erişim yetkiniz yok']);
            exit;
        }

        $type = $_POST['type'] ?? 'file';

        if ($type === 'link') {
            $url = trim($_POST['url'] ?? '');
            $fileName = trim($_POST['file_name'] ?? $url);
            if (!$url) {
                http_response_code(400);
                echo json_encode(['error' => 'URL gereklidir']);
                exit;
            }
            $stmt = $pdo->prepare("INSERT INTO task_attachments (task_id, type, file_name, url) VALUES (?, 'link', ?, ?)");
            $stmt->execute([$taskId, $fileName, $url]);
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        } else {
            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                http_response_code(400);
                echo json_encode(['error' => 'Dosya yüklenemedi']);
                exit;
            }

            $file = $_FILES['file'];
            $allowedExts = ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'xlsx', 'xls', 'csv', 'doc', 'docx', 'zip', 'txt'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($ext, $allowedExts)) {
                http_response_code(400);
                echo json_encode(['error' => 'Bu dosya türü desteklenmiyor']);
                exit;
            }

            $maxSize = 10 * 1024 * 1024;
            if ($file['size'] > $maxSize) {
                http_response_code(400);
                echo json_encode(['error' => 'Dosya boyutu en fazla 10MB olabilir']);
                exit;
            }

            $uploadDir = __DIR__ . '/../uploads/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $uniqueName = uniqid('att_') . '_' . time() . '.' . $ext;
            $destPath = $uploadDir . $uniqueName;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                http_response_code(500);
                echo json_encode(['error' => 'Dosya kaydedilemedi']);
                exit;
            }

            $stmt = $pdo->prepare("INSERT INTO task_attachments (task_id, type, file_name, file_path, file_size) VALUES (?, 'file', ?, ?, ?)");
            $stmt->execute([$taskId, $file['name'], 'uploads/' . $uniqueName, $file['size']]);
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        }
        break;

    case 'DELETE':
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['error' => 'ID gereklidir']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT a.*, t.project_id FROM task_attachments a JOIN tasks t ON a.task_id = t.id WHERE a.id = ?");
        $stmt->execute([$id]);
        $att = $stmt->fetch();

        if (!$att) {
            http_response_code(404);
            echo json_encode(['error' => 'Ek bulunamadı']);
            exit;
        }

        if ($userRole !== 'admin') {
            $stmt = $pdo->prepare("SELECT id FROM projects WHERE id = ? AND (client_id = ? OR id IN (SELECT project_id FROM project_members WHERE user_id = ?))");
            $stmt->execute([$att['project_id'], $userId, $userId]);
            if (!$stmt->fetch()) {
                http_response_code(403);
                echo json_encode(['error' => 'Erişim yetkiniz yok']);
                exit;
            }
        }

        if ($att['type'] === 'file' && $att['file_path']) {
            $filePath = __DIR__ . '/../' . $att['file_path'];
            if (file_exists($filePath)) unlink($filePath);
        }

        $pdo->prepare("DELETE FROM task_attachments WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
