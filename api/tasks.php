<?php
// Hataları JSON olarak döndür, HTML çıktısını engelle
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

$userId    = $_SESSION['user_id']         ?? 0;
$userRole  = $_SESSION['user_role']       ?? '';
$companyId = $_SESSION['user_company_id'] ?? null;
$userName  = $_SESSION['user_name']        ?? 'SEO Ekibi';

// Tüm çıktılar JSON olmalı — PHP warning'leri JSON'ı bozmasın
@ini_set('display_errors', 0);

if (!function_exists('canAccessProject')) {
    function canAccessProject($pdo, $projectId, $userId, $userRole, $companyId = null) {
        if ($userRole === 'admin' || $userRole === 'staff') return true;
        $stmt = $pdo->prepare("SELECT company_id FROM projects WHERE id = ?");
        $stmt->execute([$projectId]);
        $proj = $stmt->fetch();
        if (!$proj) return false;
        if ($companyId && $proj['company_id'] == $companyId) return true;
        $pm = $pdo->prepare("SELECT 1 FROM project_members WHERE project_id = ? AND user_id = ?");
        $pm->execute([$projectId, $userId]);
        return (bool)$pm->fetch();
    }
}

function isAssignedToTask($pdo, $taskId, $userId) {
    $s = $pdo->prepare("SELECT 1 FROM tasks WHERE id = ? AND assignee_id = ?");
    $s->execute([$taskId, $userId]);
    return (bool)$s->fetch();
}

if (!function_exists('isSeoTeam')) {
    function isSeoTeam($role) { return $role === 'admin' || $role === 'staff'; }
}

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);

        // ── CLONE ────────────────────────────────────────────────
        if (isset($data['action']) && $data['action'] === 'clone') {
            if (!isSeoTeam($userRole)) {
                http_response_code(403); echo json_encode(['error' => 'Yetkiniz yok']); exit;
            }
            $srcId = (int)($data['task_id'] ?? 0);
            if (!$srcId) { http_response_code(400); echo json_encode(['error' => 'task_id gerekli']); exit; }

            $src = $pdo->prepare("SELECT * FROM tasks WHERE id = ?");
            $src->execute([$srcId]);
            $t = $src->fetch();
            if (!$t || !canAccessProject($pdo, $t['project_id'], $userId, $userRole, $companyId)) {
                http_response_code(403); echo json_encode(['error' => 'Erişim yok']); exit;
            }

            // Tüm görevleri aşağı kaydır, klon en üste gelsin
            $pdo->prepare("UPDATE tasks SET sort_order = sort_order + 1
                WHERE project_id = ? AND milestone_id <=> ?")
                ->execute([$t['project_id'], $t['milestone_id']]);

            $stmt = $pdo->prepare("INSERT INTO tasks
                (title, description, project_id, category_id, status, priority, due_date,
                 assignee_id, target_page_id, work_month, work_week, milestone_id, sort_order)
                VALUES (?, ?, ?, ?, 'beklemede', ?, ?, ?, ?, ?, ?, ?, 0)");
            $stmt->execute([
                $t['title'] . ' (Kopya)',
                $t['description'],
                $t['project_id'],
                $t['category_id'],
                $t['priority'],
                $t['due_date'],
                $t['assignee_id'],
                $t['target_page_id'],
                $t['work_month'],
                $t['work_week'],
                $t['milestone_id'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            echo json_encode(['success' => true, 'id' => $newId]);
            exit;
        }

        if (isset($data['action']) && $data['action'] === 'reorder') {
            $items = $data['items'] ?? [];
            $stmt = $pdo->prepare("UPDATE tasks SET sort_order = ? WHERE id = ?");
            foreach ($items as $item) {
                $taskId = (int)$item['id'];
                $check = $pdo->prepare("SELECT project_id FROM tasks WHERE id = ?");
                $check->execute([$taskId]);
                $task = $check->fetch();
                if ($task && canAccessProject($pdo, $task['project_id'], $userId, $userRole, $companyId)) {
                    $stmt->execute([(int)$item['order'], $taskId]);
                }
            }
            echo json_encode(['success' => true]);
            exit;
        }

        $title = trim($data['title'] ?? '');
        $projectId = (int)($data['project_id'] ?? 0);

        if (!$title || !$projectId) {
            http_response_code(400);
            echo json_encode(['error' => 'Görev adı ve proje gereklidir']);
            exit;
        }

        if (!canAccessProject($pdo, $projectId, $userId, $userRole, $companyId)) {
            http_response_code(403);
            echo json_encode(['error' => 'Bu projeye erişim yetkiniz yok']);
            exit;
        }

        // Görev oluşturma sadece SEO ekibine açık
        if (!isSeoTeam($userRole)) {
            http_response_code(403);
            echo json_encode(['error' => 'Görev oluşturma yetkiniz yok']);
            exit;
        }

        $targetPageId = $data['target_page_id'] ?: null;
        if ($targetPageId) {
            $tpCheck = $pdo->prepare("SELECT id FROM target_pages WHERE id = ? AND project_id = ?");
            $tpCheck->execute([(int)$targetPageId, $projectId]);
            if (!$tpCheck->fetch()) {
                $targetPageId = null;
            }
        }

        $stmt = $pdo->prepare("INSERT INTO tasks (title, description, project_id, category_id, status, priority, due_date, assignee_id, target_page_id, work_month, work_week, milestone_id, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)");
        $stmt->execute([
            $title,
            $data['description'] ?? '',
            $projectId,
            $data['category_id'] ?: null,
            $data['status'] ?? 'beklemede',
            $data['priority'] ?? 'orta',
            $data['due_date'] ?: null,
            $data['assignee_id'] ?: null,
            $targetPageId,
            isset($data['work_month']) && $data['work_month'] !== '' ? (int)$data['work_month'] : null,
            isset($data['work_week'])  && $data['work_week']  !== '' ? (int)$data['work_week']  : null,
            isset($data['milestone_id']) && $data['milestone_id'] !== '' ? (int)$data['milestone_id'] : null,
        ]);

        $newId = $pdo->lastInsertId();
        addNotification($pdo, $projectId, 'task_added',
            'Yeni görev eklendi',
            htmlspecialchars($title),
            $userName ?? ''
        );
        echo json_encode(['success' => true, 'id' => $newId]);
        break;

    case 'PUT':
        $id = (int)($_GET['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true);

        if (!$id) {
            http_response_code(400);
            echo json_encode(['error' => 'ID gereklidir']);
            exit;
        }

        $check = $pdo->prepare("SELECT project_id, assignee_id FROM tasks WHERE id = ?");
        $check->execute([$id]);
        $task = $check->fetch();
        if (!$task || !canAccessProject($pdo, $task['project_id'], $userId, $userRole, $companyId)) {
            http_response_code(403);
            echo json_encode(['error' => 'Bu göreve erişim yetkiniz yok']);
            exit;
        }

        // company_member sadece kendi görevini güncelleyebilir
        if ($userRole === 'company_member' && $task['assignee_id'] != $userId) {
            http_response_code(403);
            echo json_encode(['error' => 'Sadece size atanan görevleri güncelleyebilirsiniz']);
            exit;
        }

        // company_member sadece status güncelleyebilir
        if ($userRole === 'company_member') {
            $allowedFields = ['status', 'description', 'duration_minutes'];
            $data = array_intersect_key($data, array_flip($allowedFields));
        }

        $fields = [];
        $values = [];

        if (isset($data['title'])) { $fields[] = 'title = ?'; $values[] = $data['title']; }
        if (isset($data['description'])) { $fields[] = 'description = ?'; $values[] = $data['description']; }
        if (isset($data['category_id'])) { $fields[] = 'category_id = ?'; $values[] = $data['category_id'] ?: null; }
        // seo_approved sadece SEO ekibi güncelleyebilir
        if (isset($data['seo_approved']) && in_array($userRole, ['admin','staff'])) {
            $fields[] = 'seo_approved = ?'; $values[] = $data['seo_approved'] ? 1 : 0;
        }
        if (isset($data['priority'])) { $fields[] = 'priority = ?'; $values[] = $data['priority']; }
        if (isset($data['due_date'])) { $fields[] = 'due_date = ?'; $values[] = $data['due_date'] ?: null; }
        if (isset($data['assignee_id'])) { $fields[] = 'assignee_id = ?'; $values[] = $data['assignee_id'] ?: null; }
        if (array_key_exists('work_month', $data)) { $fields[] = 'work_month = ?'; $values[] = ($data['work_month'] !== '' && $data['work_month'] !== null) ? (int)$data['work_month'] : null; }
        if (array_key_exists('work_week',  $data)) { $fields[] = 'work_week = ?';  $values[] = ($data['work_week']  !== '' && $data['work_week']  !== null) ? (int)$data['work_week']  : null; }
        if (array_key_exists('milestone_id', $data)) { $fields[] = 'milestone_id = ?'; $values[] = ($data['milestone_id'] !== null && $data['milestone_id'] !== '') ? (int)$data['milestone_id'] : null; }

        // completed_at: is_done=1 olan statüse geçince otomatik bugün
        if (isset($data['status'])) {
            $fields[] = 'status = ?'; $values[] = $data['status'];
            // DB'den bu statünün is_done değerini çek
            $stRow = $pdo->prepare("SELECT is_done FROM task_statuses WHERE `value` = ?");
            $stRow->execute([$data['status']]);
            $stData = $stRow->fetch();
            $isDoneStatus = $stData ? (bool)$stData['is_done'] : ($data['status'] === 'tamamlandı');
            if ($isDoneStatus) {
                if (!array_key_exists('completed_at', $data)) {
                    $existing = $pdo->prepare("SELECT completed_at FROM tasks WHERE id = ?");
                    $existing->execute([$id]);
                    $existingRow = $existing->fetch();
                    if (empty($existingRow['completed_at'])) {
                        $fields[] = 'completed_at = ?'; $values[] = date('Y-m-d');
                    }
                }
            } else {
                if (!array_key_exists('completed_at', $data)) {
                    $fields[] = 'completed_at = ?'; $values[] = null;
                }
            }
        }
        // Manuel completed_at düzenlemesi (SEO ekibi)
        if (array_key_exists('completed_at', $data)) {
            $fields[] = 'completed_at = ?'; $values[] = $data['completed_at'] ?: null;
        }
        if (array_key_exists('duration_minutes', $data)) {
            $fields[] = 'duration_minutes = ?';
            $values[] = ($data['duration_minutes'] !== null && $data['duration_minutes'] !== '') ? (int)$data['duration_minutes'] : null;
        }
        if (isset($data['target_page_id'])) {
            $tpVal = $data['target_page_id'] ?: null;
            if ($tpVal) {
                $tpCheck = $pdo->prepare("SELECT id FROM target_pages WHERE id = ? AND project_id = ?");
                $tpCheck->execute([(int)$tpVal, $task['project_id']]);
                if (!$tpCheck->fetch()) $tpVal = null;
            }
            $fields[] = 'target_page_id = ?'; $values[] = $tpVal;
        }

        if (array_key_exists('opt_subcategory_id', $data)) {
            $fields[] = 'opt_subcategory_id = ?';
            $values[] = $data['opt_subcategory_id'] ? (int)$data['opt_subcategory_id'] : null;
        }
        // selectCat inline picker subcategory_id gönderir
        if (array_key_exists('subcategory_id', $data)) {
            $fields[] = 'subcategory_id = ?';
            $values[] = $data['subcategory_id'] ? (int)$data['subcategory_id'] : null;
        }

        if (empty($fields)) {
            echo json_encode(['success' => true]);
            exit;
        }

        $values[] = $id;
        $stmt = $pdo->prepare("UPDATE tasks SET " . implode(', ', $fields) . " WHERE id = ?");
        $stmt->execute($values);

        if (isset($data['status']) && ($data['status'] === 'tamamlandı' || !empty($isDoneStatus))) {
            $tInfo = $pdo->prepare("SELECT title, project_id FROM tasks WHERE id = ?");
            $tInfo->execute([$id]);
            $tRow = $tInfo->fetch();
            if ($tRow) {
                addNotification($pdo, (int)$tRow['project_id'], 'task_done',
                    'Görev tamamlandı',
                    htmlspecialchars($tRow['title']),
                    $userName ?? ''
                );
            }
        }

        echo json_encode(['success' => true]);
        break;

    case 'DELETE':
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['error' => 'ID gereklidir']);
            exit;
        }

        $check = $pdo->prepare("SELECT project_id FROM tasks WHERE id = ?");
        $check->execute([$id]);
        $task = $check->fetch();
        if (!$task || !canAccessProject($pdo, $task['project_id'], $userId, $userRole, $companyId)) {
            http_response_code(403);
            echo json_encode(['error' => 'Bu göreve erişim yetkiniz yok']);
            exit;
        }

                // Silme sadece SEO ekibine açık
        if (!isSeoTeam($userRole)) {
            http_response_code(403);
            echo json_encode(['error' => 'Görev silme yetkiniz yok']);
            exit;
        }

        $pdo->prepare("DELETE FROM tasks WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    case 'GET':
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }

        $stmt = $pdo->prepare("
            SELECT t.*,
                tc.name  AS category_name,  tc.color AS category_color,
                tsc.name AS subcategory_name,
                COALESCE(u.display_name, u.name) AS assignee_name,
                tp.url AS target_page_url, tp.keyword AS target_page_keyword,
                pm.title AS milestone_name,
                pp.title AS phase_name,
                (SELECT COUNT(*) FROM task_items ti WHERE ti.task_id = t.id) AS items_count,
                (SELECT COUNT(*) FROM task_items ti WHERE ti.task_id = t.id AND ti.is_done = 1) AS items_done
            FROM tasks t
            LEFT JOIN task_categories    tc  ON t.category_id    = tc.id
            LEFT JOIN task_subcategories tsc ON t.subcategory_id = tsc.id
            LEFT JOIN users              u   ON t.assignee_id    = u.id
            LEFT JOIN target_pages       tp  ON t.target_page_id = tp.id
            LEFT JOIN project_milestones pm  ON t.milestone_id   = pm.id
            LEFT JOIN project_phases     pp  ON pm.phase_id      = pp.id
            WHERE t.id = ?");
        $stmt->execute([$id]);
        $task = $stmt->fetch();

        if (!$task || !canAccessProject($pdo, $task['project_id'], $userId, $userRole, $companyId)) {
            http_response_code(403); echo json_encode(['error' => 'Erişim yok']); exit;
        }

        // Alt görevler
        $items = $pdo->prepare("SELECT * FROM task_items WHERE task_id = ? ORDER BY sort_order ASC, id ASC");
        $items->execute([$id]);
        $task['items'] = $items->fetchAll();

        echo json_encode($task);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
