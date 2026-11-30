<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
    }
    echo json_encode(['error' => "PHP $errno: $errstr (satır $errline)"]);
    exit;
});
register_shutdown_function(function() {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(500);
        }
        echo json_encode(['error' => "Fatal: " . $err['message'] . " (satır " . $err['line'] . ")"]);
    }
});

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/../includes/api_auth.php';

header('Content-Type: application/json; charset=utf-8');

$userId    = $_SESSION['user_id']         ?? 0;
$userRole  = $_SESSION['user_role']       ?? '';
$companyId = $_SESSION['user_company_id'] ?? null;
$userName  = $_SESSION['user_name']        ?? 'SEO Ekibi';
$isSeoTeam = in_array($userRole, ['admin', 'staff']);

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {

    case 'GET':
        $projectId = (int)($_GET['project_id'] ?? 0);
        if (!$projectId) { echo json_encode([]); exit; }

        // İlerleme geçmişi getir
        if (isset($_GET['progress'])) {
            $issueId = (int)($_GET['issue_id'] ?? 0);
            if (!$issueId) { echo json_encode([]); exit; }
            $s = $pdo->prepare("SELECT ip.*, u.name as user_name FROM issue_progress ip
                LEFT JOIN users u ON ip.created_by = u.id
                WHERE ip.issue_id = ? ORDER BY ip.recorded_at DESC, ip.id DESC");
            $s->execute([$issueId]);
            echo json_encode($s->fetchAll()); exit;
        }

        $issues = $pdo->prepare("
            SELECT i.*,
                   tc.name as category_name, tc.color as category_color,
                   u.name  as assignee_name,
                   tp.url  as target_page_url, tp.keyword as target_page_keyword,
                   (SELECT COUNT(*) FROM issue_attachments WHERE issue_id = i.id) as attachment_count
            FROM issues i
            LEFT JOIN task_categories tc ON i.category_id = tc.id
            LEFT JOIN users u            ON i.assignee_id  = u.id
            LEFT JOIN target_pages tp    ON i.target_page_id = tp.id
            WHERE i.project_id = ?
            ORDER BY FIELD(i.status,'beklemede','cozuluyor','cozuldu'), i.sort_order ASC, i.created_at DESC
        ");
        $issues->execute([$projectId]);
        echo json_encode($issues->fetchAll());
        break;

    case 'POST':
        if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }

        $data = json_decode(file_get_contents('php://input'), true);

        // İlerleme kaydı ekle
        if (($data['action'] ?? '') === 'add_progress') {
            $issueId       = (int)($data['issue_id'] ?? 0);
            $resolvedValue = (int)($data['resolved_value'] ?? 0);
            $resolvedLabel = trim($data['resolved_label'] ?? '') ?: null;
            $note          = trim($data['note'] ?? '') ?: null;
            $recordedAt    = $data['recorded_at'] ?? date('Y-m-d');
            if (!$issueId) { http_response_code(400); echo json_encode(['error' => 'issue_id gereklidir']); exit; }

            $pdo->prepare("INSERT INTO issue_progress (issue_id, resolved_value, resolved_label, note, recorded_at, created_by)
                VALUES (?,?,?,?,?,?)")
                ->execute([$issueId, $resolvedValue, $resolvedLabel, $note, $recordedAt, $_SESSION['user_id']]);

            // Ana kaydın resolved_value'sunu güncelle (en son değer)
            $pdo->prepare("UPDATE issues SET resolved_value=?, resolved_label=? WHERE id=?")
                ->execute([$resolvedValue, $resolvedLabel, $issueId]);

            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]); exit;
        }

        $projectId    = (int)($data['project_id']    ?? 0);
        $title        = trim($data['title']          ?? '');
        $description  = trim($data['description']    ?? '');
        $status       = $data['status']              ?? 'beklemede';
        $priority     = $data['priority']            ?? 'normal';
        $categoryId   = ($data['category_id']  ?? '') !== '' ? (int)$data['category_id']  : null;
        $targetPageId = ($data['target_page_id'] ?? '') !== '' ? (int)$data['target_page_id'] : null;
        $assigneeId   = ($data['assignee_id']  ?? '') !== '' ? (int)$data['assignee_id']  : null;
        $metricLabel   = trim($data['metric_label']   ?? '') ?: null;
        $metricValue   = ($data['metric_value']   ?? '') !== '' ? (int)$data['metric_value']   : null;
        $affectedPages = ($data['affected_pages'] ?? '') !== '' ? (int)$data['affected_pages'] : null;
        $resolvedLabel   = trim($data['resolved_label'] ?? '') ?: null;
        $resolvedValue   = ($data['resolved_value'] ?? '') !== '' ? (int)$data['resolved_value'] : null;
        $showOnProject   = isset($data['show_on_project']) ? (int)(bool)$data['show_on_project'] : 0;

        if (!$projectId || !$title) {
            http_response_code(400);
            echo json_encode(['error' => 'Proje ve başlık zorunludur']);
            exit;
        }

        $validStatuses  = ['beklemede', 'cozuluyor', 'cozuldu'];
        $validPriorities = ['dusuk', 'normal', 'yuksek', 'kritik'];
        if (!in_array($status, $validStatuses))   $status   = 'beklemede';
        if (!in_array($priority, $validPriorities)) $priority = 'normal';

        $stmt = $pdo->prepare("INSERT INTO issues
            (project_id, title, description, status, priority, category_id, target_page_id, assignee_id,
             metric_label, metric_value, affected_pages, resolved_label, resolved_value, show_on_project)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$projectId, $title, $description, $status, $priority, $categoryId, $targetPageId, $assigneeId,
            $metricLabel, $metricValue, $affectedPages, $resolvedLabel, $resolvedValue, $showOnProject]);
        $id = $pdo->lastInsertId();

        addNotification($pdo, $projectId, 'issue_added',
            'Yeni sorun tespit edildi',
            htmlspecialchars($title),
            $userName ?? ''
        );

        echo json_encode(['success' => true, 'id' => $id]);
        break;

    case 'PUT':
        if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }

        $id   = (int)($_GET['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true);

        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }

        $fields = [];
        $values = [];

        if (isset($data['title']))       { $fields[] = 'title = ?';        $values[] = $data['title']; }
        if (isset($data['description'])) { $fields[] = 'description = ?';  $values[] = $data['description']; }
        if (isset($data['status'])) {
            $validStatuses = ['beklemede', 'cozuluyor', 'cozuldu'];
            if (in_array($data['status'], $validStatuses)) {
                $fields[] = 'status = ?'; $values[] = $data['status'];
            }
        }
        if (isset($data['priority'])) {
            $validPriorities = ['dusuk', 'normal', 'yuksek', 'kritik'];
            if (in_array($data['priority'], $validPriorities)) {
                $fields[] = 'priority = ?'; $values[] = $data['priority'];
            }
        }
        if (array_key_exists('category_id', $data))   { $fields[] = 'category_id = ?';   $values[] = $data['category_id']   ? (int)$data['category_id']   : null; }
        if (array_key_exists('target_page_id', $data)) { $fields[] = 'target_page_id = ?'; $values[] = $data['target_page_id'] ? (int)$data['target_page_id'] : null; }
        if (array_key_exists('assignee_id', $data))   { $fields[] = 'assignee_id = ?';   $values[] = $data['assignee_id']   ? (int)$data['assignee_id']   : null; }
        if (array_key_exists('metric_label',   $data)) { $fields[] = 'metric_label = ?';   $values[] = trim($data['metric_label']   ?? '') ?: null; }
        if (array_key_exists('metric_value',   $data)) { $fields[] = 'metric_value = ?';   $values[] = ($data['metric_value']   !== '' && $data['metric_value']   !== null) ? (int)$data['metric_value']   : null; }
        if (array_key_exists('affected_pages', $data)) { $fields[] = 'affected_pages = ?'; $values[] = ($data['affected_pages'] !== '' && $data['affected_pages'] !== null) ? (int)$data['affected_pages'] : null; }
        if (array_key_exists('resolved_label', $data)) { $fields[] = 'resolved_label = ?'; $values[] = trim($data['resolved_label'] ?? '') ?: null; }
        if (array_key_exists('resolved_value',   $data)) { $fields[] = 'resolved_value = ?';   $values[] = ($data['resolved_value'] !== '' && $data['resolved_value'] !== null) ? (int)$data['resolved_value'] : null; }
        if (array_key_exists('show_on_project', $data)) { $fields[] = 'show_on_project = ?'; $values[] = (int)(bool)$data['show_on_project']; }

        if (empty($fields)) { echo json_encode(['success' => true]); exit; }

        $values[] = $id;
        $pdo->prepare("UPDATE issues SET " . implode(', ', $fields) . " WHERE id = ?")->execute($values);

        $iInfo = $pdo->prepare("SELECT title, project_id FROM issues WHERE id = ?");
        $iInfo->execute([$id]);
        $iRow = $iInfo->fetch();
        if ($iRow) {
            addNotification($pdo, (int)$iRow['project_id'], 'issue_updated',
                'Sorun güncellendi',
                htmlspecialchars($iRow['title']),
                $userName ?? ''
            );
        }

        echo json_encode(['success' => true]);
        break;

    case 'DELETE':
        if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error' => 'Yetkisiz']); exit; }

        // İlerleme kaydı sil
        if (isset($_GET['progress_id'])) {
            $pid = (int)$_GET['progress_id'];
            $pdo->prepare("DELETE FROM issue_progress WHERE id=?")->execute([$pid]);
            echo json_encode(['success' => true]); exit;
        }

        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }

        // Dosyaları fiziksel sil
        $attachments = $pdo->prepare("SELECT file_path FROM issue_attachments WHERE issue_id = ? AND file_path IS NOT NULL");
        $attachments->execute([$id]);
        foreach ($attachments->fetchAll() as $att) {
            $fullPath = __DIR__ . '/../' . $att['file_path'];
            if (file_exists($fullPath)) @unlink($fullPath);
        }

        $pdo->prepare("DELETE FROM issues WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
