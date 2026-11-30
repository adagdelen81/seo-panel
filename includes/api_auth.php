<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    // Beni hatırla cookie kontrolü
    if (!checkRememberMe($pdo)) {
        http_response_code(401);
        echo json_encode(['error' => 'Yetkisiz erişim']);
        exit;
    }
}

// GET isteklerinde CSRF kontrolü gerekmez (sadece veri okuma)
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCsrfToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['error' => 'Geçersiz güvenlik anahtarı. Sayfayı yenileyip tekrar deneyin.']);
        exit;
    }
}
