<?php
ini_set('display_errors', 0); error_reporting(E_ALL);
set_error_handler(function($no,$str,$file,$line){
    if(!headers_sent()){header('Content-Type: application/json; charset=utf-8');http_response_code(500);}
    echo json_encode(['error'=>"$str (satır $line)"]);exit;
});
register_shutdown_function(function(){
    $e=error_get_last();
    if($e&&in_array($e['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR])){
        if(!headers_sent()){header('Content-Type: application/json; charset=utf-8');http_response_code(500);}
        echo json_encode(['error'=>"Fatal: ".$e['message']]);
    }
});

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';
header('Content-Type: application/json; charset=utf-8');

$role      = $_SESSION['user_role'] ?? '';
$isSeoTeam = in_array($role, ['admin','staff']);
if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error'=>'Yetkisiz']); exit; }

$method       = $_SERVER['REQUEST_METHOD'];
$id           = (int)($_GET['id']           ?? 0);
$taskId       = (int)($_GET['task_id']      ?? 0);
$milestoneId  = (int)($_GET['milestone_id'] ?? 0);
$isTask       = isset($_GET['task'])       || $taskId > 0;
$isMilestone  = isset($_GET['milestone'])  || $milestoneId > 0;

// ── GET ─────────────────────────────────────────────────────────
if ($method === 'GET') {
    // Şablonun tüm içeriği (milestone + görevler birlikte)
    if ($id && isset($_GET['full'])) {
        $ms = $pdo->prepare("SELECT * FROM project_template_milestones WHERE template_id = ? ORDER BY sort_order ASC");
        $ms->execute([$id]);
        $milestones = $ms->fetchAll();

        $ts = $pdo->prepare("SELECT ptt.*, tc.name as cat_name, tc.color as cat_color
            FROM project_template_tasks ptt
            LEFT JOIN task_categories tc ON ptt.category_id = tc.id
            WHERE ptt.template_id = ? ORDER BY ptt.template_milestone_id ASC, ptt.sort_order ASC");
        $ts->execute([$id]);
        $tasks = $ts->fetchAll();

        echo json_encode(['milestones' => $milestones, 'tasks' => $tasks]); exit;
    }

    // Sadece görevler
    if ($taskId || (isset($_GET['task']) && $id)) {
        $tplId = $taskId ? $id : $id;
        $s = $pdo->prepare("SELECT ptt.*, tc.name as cat_name, tc.color as cat_color,
            ptm.title as milestone_title
            FROM project_template_tasks ptt
            LEFT JOIN task_categories tc ON ptt.category_id = tc.id
            LEFT JOIN project_template_milestones ptm ON ptt.template_milestone_id = ptm.id
            WHERE ptt.template_id = ? ORDER BY ptt.template_milestone_id ASC, ptt.sort_order ASC");
        $s->execute([$tplId]);
        echo json_encode($s->fetchAll()); exit;
    }

    // Sadece milestone'lar
    if ($milestoneId || (isset($_GET['milestone']) && $id)) {
        $s = $pdo->prepare("SELECT ptm.*,
            (SELECT COUNT(*) FROM project_template_tasks WHERE template_milestone_id = ptm.id) as task_count
            FROM project_template_milestones ptm WHERE ptm.template_id = ? ORDER BY ptm.sort_order ASC");
        $s->execute([$id]);
        echo json_encode($s->fetchAll()); exit;
    }

    // Tek şablon
    if ($id) {
        $s = $pdo->prepare("SELECT * FROM project_templates WHERE id = ?");
        $s->execute([$id]); echo json_encode($s->fetch()); exit;
    }

    // Tüm şablonlar
    $typeId = (int)($_GET['type_id'] ?? 0);
    if ($typeId) {
        $s = $pdo->prepare("SELECT pt.*,
            (SELECT COUNT(*) FROM project_template_tasks WHERE template_id=pt.id) as task_count,
            (SELECT COUNT(*) FROM project_template_milestones WHERE template_id=pt.id) as milestone_count
            FROM project_templates pt WHERE pt.type_id = ? ORDER BY pt.sort_order ASC");
        $s->execute([$typeId]);
    } else {
        $s = $pdo->query("SELECT pt.*, ptype.name as type_name,
            (SELECT COUNT(*) FROM project_template_tasks WHERE template_id=pt.id) as task_count,
            (SELECT COUNT(*) FROM project_template_milestones WHERE template_id=pt.id) as milestone_count
            FROM project_templates pt LEFT JOIN project_types ptype ON pt.type_id=ptype.id
            ORDER BY pt.sort_order ASC");
    }
    echo json_encode($s->fetchAll()); exit;
}

// ── POST ────────────────────────────────────────────────────────
if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);

    // Milestone ekle
    if ($isMilestone) {
        $tplId = (int)($data['template_id'] ?? 0);
        $title = trim($data['title'] ?? '');
        if (!$tplId || !$title) { http_response_code(400); echo json_encode(['error'=>'template_id ve title gerekli']); exit; }
        $maxOrd = $pdo->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM project_template_milestones WHERE template_id=?");
        $maxOrd->execute([$tplId]);
        $order = (int)$maxOrd->fetchColumn();
        $s = $pdo->prepare("INSERT INTO project_template_milestones (template_id, title, sort_order) VALUES (?,?,?)");
        $s->execute([$tplId, $title, $order]);
        echo json_encode(['success'=>true, 'id'=>$pdo->lastInsertId()]); exit;
    }

    // Görev ekle
    if ($isTask) {
        $tplId = (int)($data['template_id'] ?? 0);
        $title = trim($data['title'] ?? '');
        if (!$tplId || !$title) { http_response_code(400); echo json_encode(['error'=>'template_id ve title gerekli']); exit; }
        $tmId = ($data['template_milestone_id'] ?? '') !== '' ? (int)$data['template_milestone_id'] : null;
        $maxOrd = $pdo->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM project_template_tasks WHERE template_id=?");
        $maxOrd->execute([$tplId]);
        $order = (int)$maxOrd->fetchColumn();
        $s = $pdo->prepare("INSERT INTO project_template_tasks (template_id, template_milestone_id, title, description, priority, category_id, sort_order) VALUES (?,?,?,?,?,?,?)");
        $s->execute([$tplId, $tmId, $title, $data['description']??null, $data['priority']??'normal', $data['category_id']??null, $order]);
        echo json_encode(['success'=>true, 'id'=>$pdo->lastInsertId()]); exit;
    }

    // Şablon oluştur
    $name = trim($data['name'] ?? '');
    if (!$name) { http_response_code(400); echo json_encode(['error'=>'Ad gereklidir']); exit; }
    $typeId = ($data['type_id'] ?? '') !== '' ? (int)$data['type_id'] : null;
    $s = $pdo->prepare("INSERT INTO project_templates (name, description, type_id, sort_order) VALUES (?,?,?,0)");
    $s->execute([$name, $data['description']??null, $typeId]);
    echo json_encode(['success'=>true, 'id'=>$pdo->lastInsertId()]); exit;
}

// ── PUT ────────────────────────────────────────────────────────
if ($method === 'PUT') {
    $data = json_decode(file_get_contents('php://input'), true);

    // Milestone güncelle
    if ($milestoneId) {
        $fields=[]; $vals=[];
        if(isset($data['title']))      {$fields[]='title=?';      $vals[]=$data['title'];}
        if(isset($data['sort_order'])) {$fields[]='sort_order=?'; $vals[]=(int)$data['sort_order'];}
        if($fields){$vals[]=$milestoneId; $pdo->prepare("UPDATE project_template_milestones SET ".implode(',',$fields)." WHERE id=?")->execute($vals);}
        echo json_encode(['success'=>true]); exit;
    }

    // Görev güncelle
    if ($taskId) {
        $fields=[]; $vals=[];
        if(isset($data['title']))       {$fields[]='title=?';       $vals[]=$data['title'];}
        if(isset($data['description'])) {$fields[]='description=?'; $vals[]=$data['description'];}
        if(isset($data['priority']))    {$fields[]='priority=?';    $vals[]=$data['priority'];}
        if(array_key_exists('category_id',$data))           {$fields[]='category_id=?';           $vals[]=$data['category_id']?:(null);}
        if(array_key_exists('template_milestone_id',$data)) {$fields[]='template_milestone_id=?'; $vals[]=$data['template_milestone_id']?:(null);}
        if(isset($data['sort_order']))  {$fields[]='sort_order=?';  $vals[]=(int)$data['sort_order'];}
        if($fields){$vals[]=$taskId; $pdo->prepare("UPDATE project_template_tasks SET ".implode(',',$fields)." WHERE id=?")->execute($vals);}
        echo json_encode(['success'=>true]); exit;
    }

    // Şablon güncelle
    if (!$id) { http_response_code(400); echo json_encode(['error'=>'ID gereklidir']); exit; }
    $fields=[]; $vals=[];
    foreach(['name','description','settings','task_fields'] as $k) {
        if(isset($data[$k])) {$fields[]="$k=?"; $vals[]=$data[$k];}
    }
    if(array_key_exists('type_id',$data)) {$fields[]='type_id=?'; $vals[]=$data['type_id']?:(null);}
    if($fields){$vals[]=$id; $pdo->prepare("UPDATE project_templates SET ".implode(',',$fields)." WHERE id=?")->execute($vals);}
    echo json_encode(['success'=>true]); exit;
}

// ── DELETE ─────────────────────────────────────────────────────
if ($method === 'DELETE') {
    if ($milestoneId) {
        // Milestone'daki görevleri milestone'suz bırak
        $pdo->prepare("UPDATE project_template_tasks SET template_milestone_id=NULL WHERE template_milestone_id=?")->execute([$milestoneId]);
        $pdo->prepare("DELETE FROM project_template_milestones WHERE id=?")->execute([$milestoneId]);
        echo json_encode(['success'=>true]); exit;
    }
    if ($taskId) {
        $pdo->prepare("DELETE FROM project_template_tasks WHERE id=?")->execute([$taskId]);
        echo json_encode(['success'=>true]); exit;
    }
    if (!$id) { http_response_code(400); echo json_encode(['error'=>'ID gereklidir']); exit; }
    $pdo->prepare("DELETE FROM project_templates WHERE id=?")->execute([$id]);
    echo json_encode(['success'=>true]); exit;
}

http_response_code(405); echo json_encode(['error'=>'Method not allowed']);
