<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
header('Content-Type: application/json');

$user      = currentUser();
$isSeoTeam = in_array($user['role'], ['admin', 'staff']);
$method    = $_SERVER['REQUEST_METHOD'];

switch ($method) {

    // Bir metriğin geçmişini getir
    case 'GET':
        $metricId = (int)($_GET['metric_id'] ?? 0);
        if (!$metricId) { echo json_encode([]); exit; }

        $stmt = $pdo->prepare("
            SELECT h.*, u.name as user_name
            FROM project_metric_history h
            LEFT JOIN users u ON h.created_by = u.id
            WHERE h.metric_id = ?
            ORDER BY h.recorded_at DESC, h.id DESC
        ");
        $stmt->execute([$metricId]);
        $rows = $stmt->fetchAll();

        // Ay bazlı toplamları da hesapla
        $byMonth = [];
        foreach ($rows as $r) {
            $m = (int)$r['work_month'];
            $byMonth[$m] = ($byMonth[$m] ?? 0) + (int)$r['amount'];
        }

        echo json_encode(['history' => $rows, 'by_month' => $byMonth]);
        break;

    // Yeni giriş ekle
    case 'POST':
        if (!$isSeoTeam) { http_response_code(403); exit; }
        $data       = json_decode(file_get_contents('php://input'), true);
        $metricId   = (int)($data['metric_id'] ?? 0);
        $amount     = (int)($data['amount'] ?? 0);
        $workMonth  = ($data['work_month'] ?? '') !== '' ? (int)$data['work_month'] : null;
        $note       = trim($data['note'] ?? '');
        $recordedAt = $data['recorded_at'] ?? date('Y-m-d');
        $createdBy  = $user['id'];

        if (!$metricId || $amount <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Geçersiz veri']);
            exit;
        }

        // Geçmiş kaydı ekle
        $pdo->prepare("
            INSERT INTO project_metric_history (metric_id, amount, work_month, note, recorded_at, created_by)
            VALUES (?, ?, ?, ?, ?, ?)
        ")->execute([$metricId, $amount, $workMonth, $note ?: null, $recordedAt, $createdBy]);

        // Ana metriğin value'sunu güncelle (genel toplam)
        $pdo->prepare("
            UPDATE project_metrics
            SET value = (SELECT COALESCE(SUM(amount), 0) FROM project_metric_history WHERE metric_id = ?)
            WHERE id = ?
        ")->execute([$metricId, $metricId]);

        // Güncel metriği döndür
        $metric = $pdo->prepare("SELECT * FROM project_metrics WHERE id = ?");
        $metric->execute([$metricId]);

        $mRow = $metric->fetch();

        // Metriğin proje_id'sini al
        $mPrj = $pdo->prepare("SELECT project_id, label FROM project_metrics WHERE id = ?");
        $mPrj->execute([$metricId]);
        $mPrjRow = $mPrj->fetch();
        if ($mPrjRow) {
            addNotification($pdo, (int)$mPrjRow['project_id'], 'metric_updated',
                'Önemli veri güncellendi',
                htmlspecialchars($mPrjRow['label']) . ': +' . number_format($amount),
                $userName ?? ''
            );
        }

        echo json_encode(['success' => true, 'metric' => $mRow]);
        break;

    // Geçmiş kaydı sil
    case 'DELETE':
        if (!$isSeoTeam) { http_response_code(403); exit; }
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { http_response_code(400); exit; }

        // Metrik id'sini al (toplam güncellemek için)
        $row = $pdo->prepare("SELECT metric_id FROM project_metric_history WHERE id = ?");
        $row->execute([$id]);
        $metricId = (int)($row->fetchColumn());

        $pdo->prepare("DELETE FROM project_metric_history WHERE id = ?")->execute([$id]);

        // Toplamı güncelle
        if ($metricId) {
            $pdo->prepare("
                UPDATE project_metrics
                SET value = (SELECT COALESCE(SUM(amount), 0) FROM project_metric_history WHERE metric_id = ?)
                WHERE id = ?
            ")->execute([$metricId, $metricId]);
        }

        echo json_encode(['success' => true]);
        break;
}
