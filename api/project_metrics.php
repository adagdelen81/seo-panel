<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
header('Content-Type: application/json');

$user      = currentUser();
$isSeoTeam = in_array($user['role'], ['admin', 'staff']);
$method    = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        $projectId = (int)($_GET['project_id'] ?? 0);
        if (!$projectId) { echo json_encode([]); exit; }

        // Metrikleri + her metriğin aylık toplamlarını getir
        $stmt = $pdo->prepare("SELECT * FROM project_metrics WHERE project_id = ? ORDER BY sort_order ASC, id ASC");
        $stmt->execute([$projectId]);
        $metrics = $stmt->fetchAll();

        // Ay bazlı toplamlar (tüm metrikler için tek sorguda)
        if (!empty($metrics)) {
            $ids = implode(',', array_column($metrics, 'id'));
            $monthTotals = $pdo->query("
                SELECT metric_id, work_month, SUM(amount) as total
                FROM project_metric_history
                WHERE metric_id IN ($ids)
                GROUP BY metric_id, work_month
            ")->fetchAll();

            $byMonth = [];
            foreach ($monthTotals as $mt) {
                $byMonth[$mt['metric_id']][$mt['work_month']] = (int)$mt['total'];
            }
            foreach ($metrics as &$m) {
                $m['monthly_totals'] = $byMonth[$m['id']] ?? [];
            }
        }

        echo json_encode($metrics);
        break;

    case 'POST':
        if (!$isSeoTeam) { http_response_code(403); exit; }
        $data        = json_decode(file_get_contents('php://input'), true);
        $projectId   = (int)($data['project_id'] ?? 0);
        $label       = trim($data['label'] ?? '');
        $value       = 0; // history'den otomatik hesaplanır
        $targetValue = trim($data['target_value'] ?? '') ?: null; // birim (ör: sayfa, adet)
        $showOnOv    = isset($data['show_on_overview']) ? (int)(bool)$data['show_on_overview'] : 0;

        if (!$projectId || !$label) { http_response_code(400); echo json_encode(['error' => 'Zorunlu alanlar eksik']); exit; }

        // sort_order: en alta ekle
        $maxOrder = (int)$pdo->prepare("SELECT COALESCE(MAX(sort_order),0) FROM project_metrics WHERE project_id = ?")->execute([$projectId]) ? 0 : 0;
        $stmt2 = $pdo->prepare("SELECT COALESCE(MAX(sort_order),0) FROM project_metrics WHERE project_id = ?");
        $stmt2->execute([$projectId]);
        $maxOrder = (int)$stmt2->fetchColumn();

        $pdo->prepare("INSERT INTO project_metrics (project_id, label, value, target_value, show_on_overview, sort_order)
            VALUES (?,?,?,?,?,?)")->execute([$projectId, $label, $value, $targetValue, $showOnOv, $maxOrder + 1]);
        echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        break;

    case 'PUT':
        if (!$isSeoTeam) { http_response_code(403); exit; }
        $id   = (int)($_GET['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$id) { http_response_code(400); exit; }

        $fields = []; $values = [];
        if (isset($data['label']))          { $fields[] = 'label = ?';          $values[] = trim($data['label']); }
        if (isset($data['value']))          { $fields[] = 'value = ?';          $values[] = (int)$data['value']; } // sadece history trigger'ı günceller
        if (array_key_exists('target_value', $data)) { $fields[] = 'target_value = ?'; $values[] = trim($data['target_value'] ?? '') ?: null; }
        if (isset($data['show_on_overview'])) { $fields[] = 'show_on_overview = ?'; $values[] = (int)(bool)$data['show_on_overview']; }
        if (isset($data['sort_order']))     { $fields[] = 'sort_order = ?';     $values[] = (int)$data['sort_order']; }

        if (empty($fields)) { echo json_encode(['success' => true]); exit; }
        $values[] = $id;
        $pdo->prepare("UPDATE project_metrics SET " . implode(', ', $fields) . " WHERE id = ?")->execute($values);
        echo json_encode(['success' => true]);
        break;

    case 'DELETE':
        if (!$isSeoTeam) { http_response_code(403); exit; }
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { http_response_code(400); exit; }
        $pdo->prepare("DELETE FROM project_metrics WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;
}
