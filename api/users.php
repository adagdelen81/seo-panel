<?php
// Hataları JSON olarak döndür, HTML çıktısını engelle
ini_set('display_errors', 0);
error_reporting(0);
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    if ($errno & (E_ERROR | E_WARNING | E_PARSE)) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(500);
        }
        echo json_encode(['error' => "Sunucu hatası: $errstr"]);
        exit;
    }
    return true;
});

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        // Firma listesi (companies endpoint gibi de kullanılıyor)
        if (!isset($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['error' => 'Giriş yapın']); exit; }
        $type = $_GET['type'] ?? '';
        if ($type === 'companies') {
            if ($_SESSION['user_role'] !== 'admin') { http_response_code(403); exit; }
            $companies = $pdo->query("SELECT c.*, COUNT(u.id) as member_count FROM companies c LEFT JOIN users u ON u.company_id = c.id GROUP BY c.id ORDER BY c.name")->fetchAll();
            echo json_encode($companies);
        } elseif ($type === 'company_users') {
            $companyId = (int)($_GET['company_id'] ?? 0);
            $users = $pdo->prepare("SELECT id, name, email, role, title FROM users WHERE company_id = ? ORDER BY name");
            $users->execute([$companyId]);
            echo json_encode($users->fetchAll());
        }
        break;

    case 'POST':
        $data   = json_decode(file_get_contents('php://input'), true);
        $action = $data['action'] ?? '';

        // Herkes kendi profilini güncelleyebilir
        if ($action === 'update_profile') {
            $userId = (int)$_SESSION['user_id'];
            $name        = trim($data['name'] ?? '');
            $displayName = trim($data['display_name'] ?? '');
            $email       = trim($data['email'] ?? '');
            $title       = trim($data['title'] ?? '');
            $password    = $data['password'] ?? '';

            if (!$name || !$email) { http_response_code(400); echo json_encode(['error' => 'Ad ve e-posta zorunludur']); exit; }

            $check = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $check->execute([$email, $userId]);
            if ($check->fetch()) { http_response_code(400); echo json_encode(['error' => 'Bu e-posta başka bir hesapta kullanılıyor']); exit; }

            $fields = ['name = ?', 'display_name = ?', 'email = ?', 'title = ?'];
            $values = [$name, $displayName ?: null, $email, $title ?: null];

            if ($password) {
                if (strlen($password) < 6) { http_response_code(400); echo json_encode(['error' => 'Şifre en az 6 karakter olmalıdır']); exit; }
                $fields[] = 'password = ?';
                $values[] = password_hash($password, PASSWORD_DEFAULT);
            }
            $values[] = $userId;
            $pdo->prepare("UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?")->execute($values);

            $_SESSION['user_name']         = $name;
            $_SESSION['user_display_name'] = $displayName ?: null;
            $_SESSION['user_email']        = $email;
            $_SESSION['user_title']        = $title ?: null;

            echo json_encode(['success' => true]);
            break;
        }

        // Diğer tüm POST işlemleri admin yetkisi gerektirir
        if ($_SESSION['user_role'] !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Yetkisiz işlem']);
            exit;
        }


        // --- Firma işlemleri ---
        if ($action === 'create_company') {
            $name = trim($data['name'] ?? '');
            if (!$name) { http_response_code(400); echo json_encode(['error' => 'Firma adı gereklidir']); exit; }
            $pdo->prepare("INSERT INTO companies (name, website, email, phone, tax_number, billing_address, billing_district, billing_city) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$name, $data['website'] ?? null, $data['email'] ?? null, $data['phone'] ?? null, $data['tax_number'] ?? null, $data['billing_address'] ?? null, $data['billing_district'] ?? null, $data['billing_city'] ?? null]);
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
            break;
        }

        if ($action === 'update_company') {
            $id = (int)($data['id'] ?? 0);
            if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }
            $pdo->prepare("UPDATE companies SET name = ?, website = ?, email = ?, phone = ?, tax_number = ?, billing_address = ?, billing_district = ?, billing_city = ? WHERE id = ?")
                ->execute([trim($data['name'] ?? ''), $data['website'] ?? null, $data['email'] ?? null, $data['phone'] ?? null, $data['tax_number'] ?? null, $data['billing_address'] ?? null, $data['billing_district'] ?? null, $data['billing_city'] ?? null, $id]);
            echo json_encode(['success' => true]);
            break;
        }

        if ($action === 'delete_company') {
            $id = (int)($data['id'] ?? 0);
            if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID gereklidir']); exit; }
            $pdo->prepare("DELETE FROM companies WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true]);
            break;
        }

        // --- Kullanıcı işlemleri ---
        if ($action === 'create') {
            $name      = trim($data['name'] ?? '');
            $email     = trim($data['email'] ?? '');
            $password  = $data['password'] ?? '';
            $role      = $data['role'] ?? 'company_member';
            $companyId = $data['company_id'] ? (int)$data['company_id'] : null;
            $title     = trim($data['title'] ?? '');

            $validRoles = ['admin', 'staff', 'company_owner', 'company_member'];
            if (!$name || !$email || !$password) { http_response_code(400); echo json_encode(['error' => 'Ad, e-posta ve şifre gereklidir']); exit; }
            if (!in_array($role, $validRoles)) { http_response_code(400); echo json_encode(['error' => 'Geçersiz rol']); exit; }

            $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $check->execute([$email]);
            if ($check->fetch()) { http_response_code(400); echo json_encode(['error' => 'Bu e-posta zaten kayıtlı']); exit; }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare("INSERT INTO users (name, email, password, role, company_id, title) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$name, $email, $hash, $role, $companyId, $title ?: null]);
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
            break;
        }

        if ($action === 'update_user') {
            $userId    = (int)($data['user_id'] ?? 0);
            $role      = $data['role'] ?? '';
            $companyId = isset($data['company_id']) ? ($data['company_id'] ? (int)$data['company_id'] : null) : false;
            $title     = isset($data['title']) ? trim($data['title']) : false;

            $validRoles = ['admin', 'staff', 'company_owner', 'company_member'];
            if (!$userId || !in_array($role, $validRoles)) { http_response_code(400); echo json_encode(['error' => 'Geçersiz parametre']); exit; }

            $fields = ['role = ?'];
            $values = [$role];
            if ($companyId !== false) { $fields[] = 'company_id = ?'; $values[] = $companyId; }
            if ($title !== false)     { $fields[] = 'title = ?';      $values[] = $title ?: null; }
            $values[] = $userId;
            $pdo->prepare("UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?")->execute($values);
            echo json_encode(['success' => true]);
            break;
        }

        if ($action === 'reset_password') {
            $userId  = (int)($data['user_id'] ?? 0);
            $newPass = $data['password'] ?? '';
            if (!$userId || strlen($newPass) < 6) { http_response_code(400); echo json_encode(['error' => 'Geçersiz parametre']); exit; }
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($newPass, PASSWORD_DEFAULT), $userId]);
            echo json_encode(['success' => true]);
            break;
        }

        // Eski update_role uyumu
        if ($action === 'update_role') {
            $userId = (int)($data['user_id'] ?? 0);
            $role   = $data['role'] ?? '';
            $valid  = ['admin', 'staff', 'company_owner', 'company_member'];
            if (!$userId || !in_array($role, $valid)) { http_response_code(400); echo json_encode(['error' => 'Geçersiz parametre']); exit; }
            $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$role, $userId]);
            echo json_encode(['success' => true]);
            break;
        }

        http_response_code(400);
        echo json_encode(['error' => 'Geçersiz action']);
        break;

    case 'DELETE':
        if ($_SESSION['user_role'] !== 'admin') { http_response_code(403); echo json_encode(['error' => 'Yetkisiz işlem']); exit; }
        $id = (int)($_GET['id'] ?? 0);
        if ($id == $_SESSION['user_id']) { http_response_code(400); echo json_encode(['error' => 'Kendinizi silemezsiniz']); exit; }
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}
