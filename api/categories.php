<?php
ini_set('display_errors', 0);
error_reporting(0);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

if ($_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Bu işlem için yönetici yetkisi gereklidir']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$isSub  = isset($_GET['sub']); // alt kategori mi?
$id     = (int)($_GET['id'] ?? 0);

if ($isSub) {
    // ── ALT KATEGORİ ────────────────────────────────────────────
    switch ($method) {
        case 'POST':
            $data = json_decode(file_get_contents('php://input'), true);
            $catId = (int)($data['category_id'] ?? 0);
            $name  = trim($data['name'] ?? '');
            if (!$catId || !$name) { http_response_code(400); echo json_encode(['error' => 'Eksik alan']); exit; }
            $maxOrder = $pdo->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM task_subcategories WHERE category_id=?");
            $maxOrder->execute([$catId]);
            $pdo->prepare("INSERT INTO task_subcategories (category_id, name, sort_order) VALUES (?,?,?)")
                ->execute([$catId, $name, $maxOrder->fetchColumn()]);
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
            break;

        case 'PUT':
            $data = json_decode(file_get_contents('php://input'), true);
            $name = trim($data['name'] ?? '');
            if (!$id || !$name) { http_response_code(400); echo json_encode(['error' => 'Eksik alan']); exit; }
            $pdo->prepare("UPDATE task_subcategories SET name=? WHERE id=?")->execute([$name, $id]);
            echo json_encode(['success' => true]);
            break;

        case 'DELETE':
            if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gerekli']); exit; }
            // Görevlerdeki subcategory_id'yi null yap
            try { $pdo->prepare("UPDATE tasks SET subcategory_id=NULL WHERE subcategory_id=?")->execute([$id]); } catch (Exception $e) {}
            $pdo->prepare("DELETE FROM task_subcategories WHERE id=?")->execute([$id]);
            echo json_encode(['success' => true]);
            break;

        default:
            http_response_code(405); echo json_encode(['error' => 'Method not allowed']);
    }
    exit;
}

// ── ANA KATEGORİ ─────────────────────────────────────────────────
switch ($method) {
    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);
        $name  = trim($data['name'] ?? '');
        $color = $data['color'] ?? '#3b82f6';
        if (!$name) { http_response_code(400); echo json_encode(['error' => 'Kategori adı gereklidir']); exit; }
        $pdo->prepare("INSERT INTO task_categories (name, color) VALUES (?, ?)")->execute([$name, $color]);
        echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        break;

    case 'PUT':
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }
        $fields = []; $values = [];
        if (isset($data['name']))  { $fields[] = 'name = ?';  $values[] = $data['name']; }
        if (isset($data['color'])) { $fields[] = 'color = ?'; $values[] = $data['color']; }
        if ($fields) { $values[] = $id; $pdo->prepare("UPDATE task_categories SET ".implode(', ',$fields)." WHERE id=?")->execute($values); }
        echo json_encode(['success' => true]);
        break;

    case 'DELETE':
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }
        // Alt kategorileri de sil, görevlerdeki category_id'yi null yap
        try { $pdo->prepare("UPDATE tasks SET category_id=NULL, subcategory_id=NULL WHERE category_id=?")->execute([$id]); } catch (Exception $e) {}
        $pdo->prepare("DELETE FROM task_subcategories WHERE category_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM task_categories WHERE id=?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405); echo json_encode(['error' => 'Method not allowed']);
}
