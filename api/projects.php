<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
    }
    echo json_encode(['error' => "PHP Hatası: $errstr (satır $errline)"]);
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
require_once __DIR__ . '/../includes/api_auth.php';

if ($_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Bu işlem için yönetici yetkisi gereklidir']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

function calcEndDate($startDate, $contractType, $duration) {
    if (!$startDate || !$contractType || !$duration) return null;
    $dt = new DateTime($startDate);
    if ($contractType === 'periodik') {
        $dt->modify("+{$duration} months");
    } else {
        $dt->modify("+{$duration} days");
    }
    return $dt->format('Y-m-d');
}

switch ($method) {
    case 'POST':
        $data        = json_decode(file_get_contents('php://input'), true);
        $name        = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');
        $website     = trim($data['website'] ?? '');
        $clientId    = (int)($data['company_id'] ?? $data['client_id'] ?? 0);
        $typeId      = ($data['type_id'] ?? '') !== '' ? (int)$data['type_id'] : null; // company_id veya geriye dönük client_id
        $contractType     = $data['contract_type'] ?? null;
        $contractDuration = ($data['contract_duration'] ?? '') !== '' ? (int)$data['contract_duration'] : null;
        $contractStart    = ($data['contract_start_date'] ?? '') ?: null;
        $contractEnd      = ($data['contract_end_date'] ?? '') ?: calcEndDate($contractStart, $contractType, $contractDuration);

        if (!$name || !$clientId) {
            http_response_code(400);
            echo json_encode(['error' => 'Proje adı ve firma gereklidir']);
            exit;
        }

        try {
            $stmt = $pdo->prepare("INSERT INTO projects
                (name, description, website, company_id, type_id, contract_type, contract_duration, contract_start_date, contract_end_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $description, $website, $clientId, $typeId, $contractType ?: null, $contractDuration, $contractStart, $contractEnd]);
            $id = $pdo->lastInsertId();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'id' => $id]);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Veritabanı hatası: ' . $e->getMessage()]);
        }
        break;

    case 'PUT':
        $id   = (int)($_GET['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true);

        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }

        $fields = [];
        $values = [];

        if (isset($data['name']))        { $fields[] = 'name = ?';        $values[] = $data['name']; }
        if (isset($data['description'])) { $fields[] = 'description = ?'; $values[] = $data['description']; }
        if (isset($data['website']))     { $fields[] = 'website = ?';     $values[] = $data['website']; }
        if (isset($data['company_id']))   { $fields[] = 'company_id = ?';   $values[] = (int)$data['company_id']; }
        if (array_key_exists('type_id', $data)) { $fields[] = 'type_id = ?'; $values[] = $data['type_id'] ? (int)$data['type_id'] : null; }
        if (isset($data['client_id']))    { $fields[] = 'company_id = ?';   $values[] = (int)$data['client_id']; } // geriye dönük uyum
        if (array_key_exists('gsc_enabled', $data))  { $fields[] = 'gsc_enabled = ?';  $values[] = (int)$data['gsc_enabled']; }
        if (array_key_exists('gsc_site_url', $data)) { $fields[] = 'gsc_site_url = ?'; $values[] = $data['gsc_site_url'] ?: null; }
        if (array_key_exists('contract_type', $data))       { $fields[] = 'contract_type = ?';       $values[] = $data['contract_type'] ?: null; }
        if (array_key_exists('contract_duration', $data))   { $fields[] = 'contract_duration = ?';   $values[] = ($data['contract_duration'] !== '' && $data['contract_duration'] !== null) ? (int)$data['contract_duration'] : null; }
        if (array_key_exists('contract_start_date', $data)) { $fields[] = 'contract_start_date = ?'; $values[] = $data['contract_start_date'] ?: null; }

        // Bitiş tarihi
        if (!empty($data['contract_end_date'])) {
            $fields[] = 'contract_end_date = ?';
            $values[] = $data['contract_end_date'];
        } elseif (array_key_exists('contract_start_date', $data) || array_key_exists('contract_type', $data) || array_key_exists('contract_duration', $data)) {
            $fetch = $pdo->prepare("SELECT contract_type, contract_duration, contract_start_date FROM projects WHERE id = ?");
            $fetch->execute([$id]);
            $cur = $fetch->fetch();
            $ct = array_key_exists('contract_type', $data) ? ($data['contract_type'] ?: null) : $cur['contract_type'];
            $cd = array_key_exists('contract_duration', $data) ? ($data['contract_duration'] !== '' ? (int)$data['contract_duration'] : null) : (int)$cur['contract_duration'];
            $cs = array_key_exists('contract_start_date', $data) ? ($data['contract_start_date'] ?: null) : $cur['contract_start_date'];
            $end = calcEndDate($cs, $ct, $cd);
            if ($end) { $fields[] = 'contract_end_date = ?'; $values[] = $end; }
        }

        if (empty($fields)) { echo json_encode(['success' => true]); exit; }

        $values[] = $id;
        try {
            $pdo->prepare("UPDATE projects SET " . implode(', ', $fields) . " WHERE id = ?")->execute($values);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Güncelleme hatası: ' . $e->getMessage()]);
        }
        break;

    case 'DELETE':
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }
        $pdo->prepare("DELETE FROM projects WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
