<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isLoggedIn(): bool {
    return isset($_SESSION['user_id']);
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        global $pdo;
        if (isset($pdo) && checkRememberMe($pdo)) return;
        header('Location: ' . str_repeat('../', substr_count($_SERVER['PHP_SELF'], '/') - 1) . 'index.php');
        exit;
    }
}

function requireAdmin(): void {
    requireLogin();
    if ($_SESSION['user_role'] !== 'admin') {
        header('Location: dashboard.php');
        exit;
    }
}

function currentUser(): ?array {
    if (!isLoggedIn()) return null;
    return [
        'id'           => $_SESSION['user_id'],
        'name'         => $_SESSION['user_name'],
        'display_name' => $_SESSION['user_display_name'] ?? null,
        'email'        => $_SESSION['user_email'],
        'role'         => $_SESSION['user_role'],
        'company_id'   => $_SESSION['user_company_id'] ?? null,
        'title'        => $_SESSION['user_title'] ?? null,
    ];
}

function loginUser(array $user, bool $remember = false, $pdo = null): void {
    $_SESSION['user_id']           = $user['id'];
    $_SESSION['user_name']         = $user['name'];
    $_SESSION['user_display_name'] = $user['display_name'] ?? null;
    $_SESSION['user_email']        = $user['email'];
    $_SESSION['user_role']         = $user['role'];
    $_SESSION['user_company_id']   = $user['company_id'] ?? null;
    $_SESSION['user_title']        = $user['title'] ?? null;

    // Aktivite log: giriş kaydı
    if ($pdo) {
        try {
            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
            $pdo->prepare("INSERT INTO user_activity_logs (user_id, action, ip, user_agent) VALUES (?, 'login', ?, ?)")
                ->execute([$user['id'], $ip, $ua]);
            $pdo->prepare("UPDATE users SET last_seen = NOW(), last_page = 'Giriş' WHERE id = ?")
                ->execute([$user['id']]);
        } catch (\Exception $e) {}
    }

    if ($remember && $pdo) {
        $token     = bin2hex(random_bytes(32));
        $expires   = date('Y-m-d H:i:s', strtotime('+30 days'));
        try {
            $pdo->prepare("DELETE FROM remember_tokens WHERE user_id = ?")->execute([$user['id']]);
            $pdo->prepare("INSERT INTO remember_tokens (user_id, token, expires_at) VALUES (?, ?, ?)")
                ->execute([$user['id'], $token, $expires]);
            setcookie('remember_token', $token, [
                'expires'  => strtotime('+30 days'),
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } catch (\Exception $e) {}
    }
}

function checkRememberMe($pdo): bool {
    if (isLoggedIn()) return true;
    $token = $_COOKIE['remember_token'] ?? '';
    if (!$token) return false;
    try {
        $stmt = $pdo->prepare("
            SELECT u.* FROM remember_tokens rt
            JOIN users u ON u.id = rt.user_id
            WHERE rt.token = ? AND rt.expires_at > NOW()
            LIMIT 1
        ");
        $stmt->execute([$token]);
        $user = $stmt->fetch();
        if ($user) {
            loginUser($user);
            return true;
        }
    } catch (\Exception $e) {}
    // Geçersiz/süresi dolmuş cookie'yi temizle
    setcookie('remember_token', '', ['expires' => time() - 3600, 'path' => '/']);
    return false;
}

function logoutUser($pdo = null): void {
    // Aktivite log: çıkış kaydı
    if ($pdo && isset($_SESSION['user_id'])) {
        try {
            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $pdo->prepare("INSERT INTO user_activity_logs (user_id, action, ip) VALUES (?, 'logout', ?)")
                ->execute([$_SESSION['user_id'], $ip]);
        } catch (\Exception $e) {}
    }
    // Token'ı DB'den sil
    if ($pdo && isset($_SESSION['user_id'])) {
        try {
            $pdo->prepare("DELETE FROM remember_tokens WHERE user_id = ?")->execute([$_SESSION['user_id']]);
        } catch (\Exception $e) {}
    }
    // Cookie'yi temizle
    setcookie('remember_token', '', ['expires' => time() - 3600, 'path' => '/']);
    session_destroy();
}
function isAdmin(): bool       { return ($_SESSION['user_role'] ?? '') === 'admin'; }
function isStaff(): bool       { return ($_SESSION['user_role'] ?? '') === 'staff'; }
function isCompanyOwner(): bool { return ($_SESSION['user_role'] ?? '') === 'company_owner'; }
function isCompanyMember(): bool { return ($_SESSION['user_role'] ?? '') === 'company_member'; }
function isSeoTeam(): bool     { return isAdmin() || isStaff(); }
function isCompanySide(): bool { return isCompanyOwner() || isCompanyMember(); }

// Proje erişim kontrolü (PHP sayfaları için)
function canAccessProject($pdo, $projectId, $userId, $userRole, $companyId = null): bool {
    if ($userRole === 'admin' || $userRole === 'staff') return true;
    $stmt = $pdo->prepare("SELECT company_id FROM projects WHERE id = ?");
    $stmt->execute([$projectId]);
    $proj = $stmt->fetch();
    if (!$proj) return false;
    if ($companyId && $proj['company_id'] == $companyId) return true;
    // project_members fallback
    $pm = $pdo->prepare("SELECT 1 FROM project_members WHERE project_id = ? AND user_id = ?");
    $pm->execute([$projectId, $userId]);
    return (bool)$pm->fetch();
}

function generateCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token ?? '');
}

function csrfMetaTag(): string {
    return '<meta name="csrf-token" content="' . htmlspecialchars(generateCsrfToken()) . '">';
}


// Sayfa aktivitesi kaydet — her PHP sayfasında çağrılabilir
function logActivity($pdo, string $page): void {
    if (!isLoggedIn() || !$pdo) return;
    $uid = $_SESSION['user_id'];
    $ip  = $_SERVER['REMOTE_ADDR'] ?? null;
    try {
        // last_seen her zaman güncelle
        $pdo->prepare("UPDATE users SET last_seen = NOW(), last_page = ? WHERE id = ?")
            ->execute([substr($page, 0, 100), $uid]);
        // page_view logu — aynı sayfa için günde bir kez
        $exists = $pdo->prepare("SELECT id FROM user_activity_logs 
            WHERE user_id = ? AND action = 'page_view' AND page = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
        $exists->execute([$uid, $page]);
        if (!$exists->fetch()) {
            $pdo->prepare("INSERT INTO user_activity_logs (user_id, action, page, ip) VALUES (?, 'page_view', ?, ?)")
                ->execute([$uid, substr($page, 0, 100), $ip]);
        }
    } catch (\Exception $e) {}
}