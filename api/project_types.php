<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); http_response_code(500); }
    echo json_encode(['error' => "PHP: $errstr (satır $errline)"]); exit;
});
register_shutdown_function(function() {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR])) {
        if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); http_response_code(500); }
        echo json_encode(['error' => "Fatal: " . $err['message']]);
    }
});

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SESSION['user_role'] !== 'admin') {
    http_response_code(403); echo json_encode(['error' => 'Yönetici yetkisi gereklidir']); exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$id     = (int)($_GET['id'] ?? 0);

switch ($method) {

    case 'GET':
        if ($id) {
            $stmt = $pdo->prepare("SELECT * FROM project_types WHERE id = ?");
            $stmt->execute([$id]);
            $type = $stmt->fetch();
            if (!$type) { http_response_code(404); echo json_encode(['error' => 'Bulunamadı']); exit; }
            echo json_encode($type);
        } else {
            $rows = $pdo->query("SELECT * FROM project_types ORDER BY sort_order ASC, id ASC")->fetchAll();
            echo json_encode($rows);
        }
        break;

    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);
        $name = trim($data['name'] ?? '');
        if (!$name) { http_response_code(400); echo json_encode(['error' => 'Ad gereklidir']); exit; }

        // slug üret
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $name));
        $slug = trim($slug, '-');
        // benzersiz yap
        $existing = $pdo->prepare("SELECT COUNT(*) FROM project_types WHERE slug = ?");
        $existing->execute([$slug]);
        if ((int)$existing->fetchColumn() > 0) $slug .= '-' . time();

        $stmt = $pdo->prepare("INSERT INTO project_types
            (name, slug, description, color, icon,
             show_target_pages, show_issues, show_metrics, show_gsc, show_contract, show_work_period,
             task_fields, settings, sort_order)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([
            $name, $slug,
            $data['description'] ?? null,
            $data['color'] ?? '#3b82f6',
            $data['icon']  ?? 'briefcase',
            (int)($data['show_target_pages'] ?? 1),
            (int)($data['show_issues']       ?? 1),
            (int)($data['show_metrics']      ?? 1),
            (int)($data['show_gsc']          ?? 0),
            (int)($data['show_contract']     ?? 1),
            (int)($data['show_work_period']  ?? 1),
            $data['task_fields'] ?? json_encode(['title','status','priority','assignee','category']),
            $data['settings']    ?? null,
            (int)($data['sort_order'] ?? 0),
        ]);
        echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        break;

    case 'PUT':
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }
        $data = json_decode(file_get_contents('php://input'), true);

        $fields = []; $values = [];
        $map = ['name','description','color','icon','settings','task_fields',
                'show_target_pages','show_issues','show_metrics','show_gsc','show_contract','show_work_period','sort_order','is_active'];
        foreach ($map as $k) {
            if (array_key_exists($k, $data)) {
                $fields[] = "$k = ?";
                $values[] = in_array($k, ['show_target_pages','show_issues','show_metrics','show_gsc','show_contract','show_work_period','sort_order','is_active'])
                    ? (int)$data[$k] : $data[$k];
            }
        }
        if (empty($fields)) { echo json_encode(['success' => true]); exit; }
        $values[] = $id;
        $pdo->prepare("UPDATE project_types SET " . implode(', ', $fields) . " WHERE id = ?")->execute($values);
        echo json_encode(['success' => true]);
        break;

    case 'DELETE':
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }
        // Projeleri olan tip silinemez
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM projects WHERE type_id = ?");
        $cnt->execute([$id]); 
        if ((int)$cnt->fetchColumn() > 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Bu tipe bağlı projeler var, önce projeleri taşıyın']);
            exit;
        }
        $pdo->prepare("DELETE FROM project_types WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405); echo json_encode(['error' => 'Method not allowed']);
}
