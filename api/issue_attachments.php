<?php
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

$userId   = $_SESSION['user_id'];
$userRole = $_SESSION['user_role'];
$isSeoTeam = in_array($userRole, ['admin', 'staff']);

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        $issueId = (int)($_GET['issue_id'] ?? 0);
        if (!$issueId) { echo json_encode([]); exit; }
        $stmt = $pdo->prepare("SELECT * FROM issue_attachments WHERE issue_id = ? ORDER BY created_at DESC");
        $stmt->execute([$issueId]);
        echo json_encode($stmt->fetchAll());
        break;

    case 'POST':
        if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }

        $issueId = (int)($_POST['issue_id'] ?? $_GET['issue_id'] ?? 0);
        if (!$issueId) { http_response_code(400); echo json_encode(['error' => 'issue_id gereklidir']); exit; }

        $type = $_POST['type'] ?? 'file';

        if ($type === 'link') {
            $url  = trim($_POST['url'] ?? '');
            $name = trim($_POST['name'] ?? $url);
            if (!$url) { http_response_code(400); echo json_encode(['error' => 'URL gereklidir']); exit; }

            $stmt = $pdo->prepare("INSERT INTO issue_attachments (issue_id, type, file_name, url) VALUES (?, 'link', ?, ?)");
            $stmt->execute([$issueId, $name, $url]);
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId(), 'type' => 'link', 'file_name' => $name, 'url' => $url]);
        } else {
            if (empty($_FILES['file'])) { http_response_code(400); echo json_encode(['error' => 'Dosya gereklidir']); exit; }

            $file     = $_FILES['file'];
            $maxSize  = 20 * 1024 * 1024; // 20MB
            if ($file['size'] > $maxSize) { http_response_code(400); echo json_encode(['error' => 'Dosya 20MB\'dan büyük olamaz']); exit; }

            $uploadDir = __DIR__ . '/../uploads/issues/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
            $safeName = uniqid('issue_') . '.' . $ext;
            $destPath = $uploadDir . $safeName;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                http_response_code(500); echo json_encode(['error' => 'Dosya kaydedilemedi']); exit;
            }

            $relPath = 'uploads/issues/' . $safeName;
            $stmt = $pdo->prepare("INSERT INTO issue_attachments (issue_id, type, file_name, file_path, file_size) VALUES (?, 'file', ?, ?, ?)");
            $stmt->execute([$issueId, $file['name'], $relPath, $file['size']]);
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId(), 'type' => 'file', 'file_name' => $file['name'], 'file_path' => $relPath]);
        }
        break;

    case 'DELETE':
        if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }

        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }

        $stmt = $pdo->prepare("SELECT file_path FROM issue_attachments WHERE id = ?");
        $stmt->execute([$id]);
        $att = $stmt->fetch();
        if ($att && $att['file_path']) {
            $fullPath = __DIR__ . '/../' . $att['file_path'];
            if (file_exists($fullPath)) @unlink($fullPath);
        }

        $pdo->prepare("DELETE FROM issue_attachments WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
