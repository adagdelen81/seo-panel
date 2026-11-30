<?php
ini_set('display_errors', 0);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

header('Content-Type: application/json');
$userId   = $_SESSION['user_id']   ?? 0;
$userRole = $_SESSION['user_role'] ?? '';
$isSeoTeam = in_array($userRole, ['admin','staff']);
$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        $noteId = (int)($_GET['note_id'] ?? 0);
        if (!$noteId) { echo json_encode([]); exit; }
        $stmt = $pdo->prepare("SELECT * FROM project_note_attachments WHERE note_id=? ORDER BY created_at ASC");
        $stmt->execute([$noteId]);
        echo json_encode($stmt->fetchAll());
        break;

    case 'POST':
        if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error'=>'Yetkisiz']); exit; }
        $noteId = (int)($_POST['note_id'] ?? 0);
        if (!$noteId) { http_response_code(400); echo json_encode(['error'=>'Note ID gerekli']); exit; }
        $type = $_POST['type'] ?? 'file';

        if ($type === 'link') {
            $url  = trim($_POST['url'] ?? '');
            $name = trim($_POST['file_name'] ?? $url);
            if (!$url) { http_response_code(400); echo json_encode(['error'=>'URL gerekli']); exit; }
            $pdo->prepare("INSERT INTO project_note_attachments (note_id,type,file_name,url) VALUES (?,?,?,?)")
                ->execute([$noteId,'link',$name,$url]);
            echo json_encode(['success'=>true,'id'=>$pdo->lastInsertId()]);
        } else {
            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                http_response_code(400); echo json_encode(['error'=>'Dosya yüklenemedi']); exit;
            }
            $file = $_FILES['file'];
            $allowedExts = ['pdf','png','jpg','jpeg','gif','webp','xlsx','xls','csv','doc','docx','zip','txt'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExts)) { http_response_code(400); echo json_encode(['error'=>'Desteklenmeyen dosya türü']); exit; }
            if ($file['size'] > 10*1024*1024) { http_response_code(400); echo json_encode(['error'=>'Max 10MB']); exit; }
            $uploadDir = __DIR__.'/../uploads/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $unique = uniqid('note_').'_'.time().'.'.$ext;
            if (!move_uploaded_file($file['tmp_name'], $uploadDir.$unique)) {
                http_response_code(500); echo json_encode(['error'=>'Dosya kaydedilemedi']); exit;
            }
            $pdo->prepare("INSERT INTO project_note_attachments (note_id,type,file_name,file_path,file_size) VALUES (?,?,?,?,?)")
                ->execute([$noteId,'file',$file['name'],'uploads/'.$unique,$file['size']]);
            echo json_encode(['success'=>true,'id'=>$pdo->lastInsertId()]);
        }
        break;

    case 'DELETE':
        if (!$isSeoTeam) { http_response_code(403); echo json_encode(['error'=>'Yetkisiz']); exit; }
        $id = (int)($_GET['id'] ?? 0);
        $att = $pdo->prepare("SELECT * FROM project_note_attachments WHERE id=?");
        $att->execute([$id]);
        $row = $att->fetch();
        if ($row && $row['file_path']) @unlink(__DIR__.'/../'.$row['file_path']);
        $pdo->prepare("DELETE FROM project_note_attachments WHERE id=?")->execute([$id]);
        echo json_encode(['success'=>true]);
        break;
}
