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

if ($_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Bu işlem için yönetici yetkisi gereklidir']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {

    case 'GET':
        $projectId = (int)($_GET['project_id'] ?? 0);
        if (!$projectId) { http_response_code(400); echo json_encode(['error' => 'project_id gereklidir']); exit; }
        $stmt = $pdo->prepare("SELECT * FROM project_payments WHERE project_id = ? ORDER BY due_date ASC, period_label ASC, id ASC");
        $stmt->execute([$projectId]);
        echo json_encode($stmt->fetchAll());
        break;

    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);

        // Toplu oluşturma (periodik)
        if (isset($data['action']) && $data['action'] === 'bulk_create') {
            $projectId = (int)($data['project_id'] ?? 0);
            $payments   = $data['payments'] ?? [];
            if (!$projectId || empty($payments)) { http_response_code(400); echo json_encode(['error' => 'Geçersiz veri']); exit; }

            // Önce mevcut ödemeleri sil
            $pdo->prepare("DELETE FROM project_payments WHERE project_id = ?")->execute([$projectId]);

            $stmt = $pdo->prepare("INSERT INTO project_payments
                (project_id, payment_day, grace_days, amount_net, vat_enabled, amount_total, due_date, status, period_label, note)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'beklemede', ?, ?)");

            foreach ($payments as $p) {
                $stmt->execute([
                    $projectId,
                    $p['payment_day'] ?? null,
                    (int)($p['grace_days'] ?? 0),
                    (float)($p['amount_net'] ?? 0),
                    (int)($p['vat_enabled'] ?? 1),
                    (float)($p['amount_total'] ?? 0),
                    $p['due_date'] ?? null,
                    $p['period_label'] ?? null,
                    $p['note'] ?? null,
                ]);
            }
            echo json_encode(['success' => true]);
            break;
        }

        // Tekil ekleme
        $projectId = (int)($data['project_id'] ?? 0);
        if (!$projectId) { http_response_code(400); echo json_encode(['error' => 'project_id gereklidir']); exit; }

        $vatEnabled  = (int)($data['vat_enabled'] ?? 1);
        $amountNet   = (float)($data['amount_net'] ?? 0);
        $amountTotal = $vatEnabled ? round($amountNet * 1.20, 2) : $amountNet;
        if (isset($data['amount_total']) && !$vatEnabled) {
            $amountTotal = (float)$data['amount_total'];
        }

        $stmt = $pdo->prepare("INSERT INTO project_payments
            (project_id, payment_day, grace_days, amount_net, vat_enabled, amount_total, due_date, status, period_label, note)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $projectId,
            $data['payment_day'] ?? null,
            (int)($data['grace_days'] ?? 0),
            $amountNet,
            $vatEnabled,
            $amountTotal,
            $data['due_date'] ?? null,
            $data['status'] ?? 'beklemede',
            $data['period_label'] ?? null,
            $data['note'] ?? null,
        ]);
        echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        break;

    case 'PUT':
        $id   = (int)($_GET['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }

        // Sadece status güncellemesi (hızlı)
        if (isset($data['status']) && count($data) === 1) {
            $pdo->prepare("UPDATE project_payments SET status = ? WHERE id = ?")->execute([$data['status'], $id]);
            echo json_encode(['success' => true]);
            break;
        }

        $vatEnabled  = (int)($data['vat_enabled'] ?? 1);
        $amountNet   = (float)($data['amount_net'] ?? 0);
        $amountTotal = $vatEnabled ? round($amountNet * 1.20, 2) : $amountNet;
        if (isset($data['amount_total']) && !$vatEnabled) {
            $amountTotal = (float)$data['amount_total'];
        }

        $pdo->prepare("UPDATE project_payments SET
            payment_day = ?, grace_days = ?, amount_net = ?, vat_enabled = ?, amount_total = ?,
            due_date = ?, status = ?, period_label = ?, note = ?
            WHERE id = ?")->execute([
            $data['payment_day'] ?? null,
            (int)($data['grace_days'] ?? 0),
            $amountNet,
            $vatEnabled,
            $amountTotal,
            $data['due_date'] ?? null,
            $data['status'] ?? 'beklemede',
            $data['period_label'] ?? null,
            $data['note'] ?? null,
            $id,
        ]);
        echo json_encode(['success' => true]);
        break;

    case 'DELETE':
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }
        $pdo->prepare("DELETE FROM project_payments WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
