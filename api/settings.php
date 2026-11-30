<?php
ini_set('display_errors', 0);
error_reporting(0);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

header('Content-Type: application/json; charset=utf-8');

// Sadece admin
if ($_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Yetkiniz yok']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$type   = $_GET['type'] ?? ''; // 'statuses' | 'priorities'
$id     = (int)($_GET['id'] ?? 0);
$body   = json_decode(file_get_contents('php://input'), true) ?? [];

// Tablo ve alan eşleşmesi
if ($type === 'statuses') {
    $table = 'task_statuses';
} elseif ($type === 'priorities') {
    $table = 'task_priorities';
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Geçersiz tip']);
    exit;
}

switch ($method) {
    case 'GET':
        $rows = $pdo->query("SELECT * FROM $table ORDER BY sort_order ASC")->fetchAll();
        echo json_encode($rows);
        break;

    case 'POST':
        if ($type === 'statuses') {
            $value     = trim($body['value'] ?? '');
            $label     = trim($body['label'] ?? '');
            $color     = $body['color']     ?? '#64748b';
            $bg_color  = $body['bg_color']  ?? '#f1f5f9';
            $dot_color = $body['dot_color'] ?? '#94a3b8';
            $is_done   = !empty($body['is_done'])   ? 1 : 0;
            $is_active = !empty($body['is_active'])  ? 1 : 0;

            if (!$value || !$label) {
                http_response_code(400);
                echo json_encode(['error' => 'Değer ve etiket zorunludur']);
                exit;
            }

            // sort_order — en sona ekle
            $maxOrd = $pdo->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM task_statuses")->fetchColumn();
            $pdo->prepare("INSERT INTO task_statuses (value, label, color, bg_color, dot_color, is_done, is_active, sort_order)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$value, $label, $color, $bg_color, $dot_color, $is_done, $is_active, $maxOrd]);
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        } elseif ($type === 'priorities') {
            $value     = trim($body['value'] ?? '');
            $label     = trim($body['label'] ?? '');
            $color     = $body['color']    ?? '#64748b';
            $bg_color  = $body['bg_color'] ?? '#f1f5f9';
            $is_active = !empty($body['is_active']) ? 1 : 0;

            if (!$value || !$label) {
                http_response_code(400);
                echo json_encode(['error' => 'Değer ve etiket zorunludur']);
                exit;
            }

            $maxOrd = $pdo->query("SELECT COALESCE(MAX(sort_order),0)+1 FROM task_priorities")->fetchColumn();
            $pdo->prepare("INSERT INTO task_priorities (value, label, color, bg_color, is_active, sort_order)
                VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$value, $label, $color, $bg_color, $is_active, $maxOrd]);
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        }
        break;

    case 'PUT':
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gerekli']); exit; }

        if ($type === 'statuses') {
            // Sıralama güncellemesi
            if (isset($body['sort_order'])) {
                $pdo->prepare("UPDATE task_statuses SET sort_order=? WHERE id=?")->execute([(int)$body['sort_order'], $id]);
                echo json_encode(['success' => true]); exit;
            }
            $fields = []; $vals = [];
            $cols = ['value','label','color','bg_color','dot_color','is_done','is_active'];
            foreach ($cols as $col) {
                if (array_key_exists($col, $body)) {
                    $fields[] = "$col=?";
                    $vals[] = in_array($col, ['is_done','is_active']) ? ($body[$col] ? 1 : 0) : $body[$col];
                }
            }
            if ($fields) { $vals[] = $id; $pdo->prepare("UPDATE task_statuses SET ".implode(',',$fields)." WHERE id=?")->execute($vals); }
        } elseif ($type === 'priorities') {
            if (isset($body['sort_order'])) {
                $pdo->prepare("UPDATE task_priorities SET sort_order=? WHERE id=?")->execute([(int)$body['sort_order'], $id]);
                echo json_encode(['success' => true]); exit;
            }
            $fields = []; $vals = [];
            $cols = ['value','label','color','bg_color','is_active'];
            foreach ($cols as $col) {
                if (array_key_exists($col, $body)) {
                    $fields[] = "$col=?";
                    $vals[] = $col === 'is_active' ? ($body[$col] ? 1 : 0) : $body[$col];
                }
            }
            if ($fields) { $vals[] = $id; $pdo->prepare("UPDATE task_priorities SET ".implode(',',$fields)." WHERE id=?")->execute($vals); }
        }
        echo json_encode(['success' => true]);
        break;

    case 'DELETE':
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gerekli']); exit; }
        $pdo->prepare("DELETE FROM $table WHERE id=?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
