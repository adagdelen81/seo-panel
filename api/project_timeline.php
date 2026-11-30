<?php
ini_set('display_errors', 0);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

header('Content-Type: application/json');
$userId   = $_SESSION['user_id']   ?? 0;
$userRole = $_SESSION['user_role'] ?? '';
$isSeoTeam = in_array($userRole, ['admin','staff']);
$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

switch ($method) {
    case 'GET':
        $pid = (int)($_GET['project_id'] ?? 0);
        if (!$pid) { echo json_encode([]); exit; }
        $nodes = $pdo->prepare("SELECT * FROM project_timeline_nodes WHERE project_id=? ORDER BY sort_order ASC, id ASC");
        $nodes->execute([$pid]);
        $result = $nodes->fetchAll();
        foreach ($result as &$node) {
            $items = $pdo->prepare("SELECT * FROM project_timeline_items WHERE node_id=? ORDER BY sort_order ASC, id ASC");
            $items->execute([$node['id']]);
            $node['items'] = $items->fetchAll();
        }
        echo json_encode($result);
        break;

    case 'POST':
        if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error'=>'Yetkisiz']); exit; }

        if ($action === 'add_node') {
            $pid   = (int)($body['project_id'] ?? 0);
            $title = trim($body['title'] ?? '');
            if (!$pid || !$title) { http_response_code(400); echo json_encode(['error'=>'Başlık gerekli']); exit; }
            $maxOrder = $pdo->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM project_timeline_nodes WHERE project_id=?");
            $maxOrder->execute([$pid]);
            $pdo->prepare("INSERT INTO project_timeline_nodes (project_id,title,date_start,date_end,sort_order,is_done) VALUES (?,?,?,?,?,0)")
                ->execute([$pid, $title, $body['date_start'] ?: null, $body['date_end'] ?: null, $maxOrder->fetchColumn()]);
            echo json_encode(['success'=>true,'id'=>$pdo->lastInsertId()]);

        } elseif ($action === 'add_item') {
            $nodeId = (int)($body['node_id'] ?? 0);
            $label  = trim($body['label'] ?? '');
            if (!$nodeId || !$label) { http_response_code(400); echo json_encode(['error'=>'Label gerekli']); exit; }
            $maxOrder = $pdo->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM project_timeline_items WHERE node_id=?");
            $maxOrder->execute([$nodeId]);
            $pdo->prepare("INSERT INTO project_timeline_items (node_id,label,note,sort_order,is_done) VALUES (?,?,?,?,0)")
                ->execute([$nodeId, $label, $body['note'] ?: null, $maxOrder->fetchColumn()]);
            echo json_encode(['success'=>true,'id'=>$pdo->lastInsertId()]);

        } elseif ($action === 'reorder_nodes') {
            // [{id, sort_order}, ...]
            $items = $body['items'] ?? [];
            $stmt = $pdo->prepare("UPDATE project_timeline_nodes SET sort_order=? WHERE id=?");
            foreach ($items as $it) $stmt->execute([(int)$it['sort_order'], (int)$it['id']]);
            echo json_encode(['success'=>true]);

        } elseif ($action === 'reorder_items') {
            // [{id, sort_order, node_id}, ...] — node_id değişebilir (başka aşamaya taşıma)
            $items = $body['items'] ?? [];
            $stmt = $pdo->prepare("UPDATE project_timeline_items SET sort_order=?, node_id=? WHERE id=?");
            foreach ($items as $it) $stmt->execute([(int)$it['sort_order'], (int)$it['node_id'], (int)$it['id']]);
            echo json_encode(['success'=>true]);
        }
        break;

    case 'PUT':
        if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error'=>'Yetkisiz']); exit; }
        $id = (int)($_GET['id'] ?? 0);

        if ($action === 'update_node') {
            $fields=[]; $values=[];
            if (isset($body['title']))      { $fields[]='title=?';      $values[]=$body['title']; }
            if (isset($body['date_start'])) { $fields[]='date_start=?'; $values[]=$body['date_start'] ?: null; }
            if (isset($body['date_end']))   { $fields[]='date_end=?';   $values[]=$body['date_end'] ?: null; }
            if (isset($body['sort_order'])) { $fields[]='sort_order=?'; $values[]=(int)$body['sort_order']; }
            if (isset($body['is_done']))    { $fields[]='is_done=?';    $values[]=(int)$body['is_done']; }
            if ($fields) { $values[]=$id; $pdo->prepare("UPDATE project_timeline_nodes SET ".implode(',',$fields)." WHERE id=?")->execute($values); }
            echo json_encode(['success'=>true]);

        } elseif ($action === 'update_item') {
            $fields=[]; $values=[];
            if (isset($body['label']))      { $fields[]='label=?';      $values[]=$body['label']; }
            if (isset($body['note']))       { $fields[]='note=?';       $values[]=$body['note'] ?: null; }
            if (isset($body['node_id']))    { $fields[]='node_id=?';    $values[]=(int)$body['node_id']; }
            if (isset($body['sort_order'])) { $fields[]='sort_order=?'; $values[]=(int)$body['sort_order']; }
            if (isset($body['is_done']))    { $fields[]='is_done=?';    $values[]=(int)$body['is_done']; }
            if ($fields) { $values[]=$id; $pdo->prepare("UPDATE project_timeline_items SET ".implode(',',$fields)." WHERE id=?")->execute($values); }
            echo json_encode(['success'=>true]);
        }
        break;

    case 'DELETE':
        if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error'=>'Yetkisiz']); exit; }
        $id = (int)($_GET['id'] ?? 0);
        if ($action === 'delete_node') {
            $pdo->prepare("DELETE FROM project_timeline_nodes WHERE id=?")->execute([$id]);
        } elseif ($action === 'delete_item') {
            $pdo->prepare("DELETE FROM project_timeline_items WHERE id=?")->execute([$id]);
        }
        echo json_encode(['success'=>true]);
        break;
}
