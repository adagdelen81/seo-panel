<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

header('Content-Type: application/json');

$userId = $_SESSION['user_id'] ?? 0;
if (!$userId) { http_response_code(403); echo json_encode(['error' => 'Giriş gerekli']); exit; }

$method = $_SERVER['REQUEST_METHOD'];
$body   = json_decode(file_get_contents('php://input'), true) ?? [];

// GET — kullanıcının tüm tercihlerini getir
if ($method === 'GET') {
    $prefix = $_GET['prefix'] ?? '';
    if ($prefix) {
        $stmt = $pdo->prepare("SELECT pref_key, pref_value FROM ui_preferences WHERE user_id = ? AND pref_key LIKE ?");
        $stmt->execute([$userId, $prefix . '%']);
    } else {
        $stmt = $pdo->prepare("SELECT pref_key, pref_value FROM ui_preferences WHERE user_id = ?");
        $stmt->execute([$userId]);
    }
    $rows = $stmt->fetchAll();
    $prefs = [];
    foreach ($rows as $row) {
        $prefs[$row['pref_key']] = (bool)$row['pref_value'];
    }
    echo json_encode($prefs);
    exit;
}

// POST — tek tercih güncelle
if ($method === 'POST') {
    $key   = trim($body['key'] ?? '');
    $value = isset($body['value']) ? (int)(bool)$body['value'] : 0;
    if (!$key) { http_response_code(400); echo json_encode(['error' => 'key gerekli']); exit; }

    $pdo->prepare("INSERT INTO ui_preferences (user_id, pref_key, pref_value)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE pref_value = VALUES(pref_value), updated_at = CURRENT_TIMESTAMP")
        ->execute([$userId, $key, $value]);

    echo json_encode(['success' => true]);
    exit;
}

// POST bulk — birden fazla tercih
if ($method === 'PUT') {
    $prefs = $body['prefs'] ?? [];
    $stmt  = $pdo->prepare("INSERT INTO ui_preferences (user_id, pref_key, pref_value)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE pref_value = VALUES(pref_value), updated_at = CURRENT_TIMESTAMP");
    foreach ($prefs as $key => $value) {
        $stmt->execute([$userId, $key, (int)(bool)$value]);
    }
    echo json_encode(['success' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Geçersiz istek']);
