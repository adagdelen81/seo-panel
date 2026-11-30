<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();
header('Content-Type: application/json');

$user = currentUser();
if (!in_array($user['role'], ['admin', 'staff'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Yetkisiz erişim']);
    exit;
}

$body = json_decode(file_get_contents("php://input"), true);
$projectId = (int)($body["project_id"] ?? $_POST["project_id"] ?? 0);
if (!$projectId) {
    http_response_code(400);
    echo json_encode(['error' => 'Proje ID gerekli']);
    exit;
}

// Projeyi kontrol et
$stmt = $pdo->prepare("SELECT id, name, gsc_site_url, gsc_enabled FROM projects WHERE id = ?");
$stmt->execute([$projectId]);
$project = $stmt->fetch();

if (!$project || !$project['gsc_enabled'] || !$project['gsc_site_url']) {
    http_response_code(400);
    echo json_encode(['error' => 'Bu proje için GSC aktif değil']);
    exit;
}

$serviceAccountFile = __DIR__ . '/../config/gsc-service-account.json';
if (!file_exists($serviceAccountFile)) {
    echo json_encode(['error' => 'Service account dosyası bulunamadı']);
    exit;
}

require_once __DIR__ . '/../includes/GscClient.php';

try {
    $gsc = new GscClient($serviceAccountFile);
} catch (Exception $e) {
    echo json_encode(['error' => 'GSC bağlantısı kurulamadı: ' . $e->getMessage()]);
    exit;
}

$siteUrl   = $project['gsc_site_url'];
$fetchDays = 90;
$cutoff    = date('Y-m-d', strtotime('-3 days'));

// Eksik günleri bul
$allDates = [];
for ($i = $fetchDays; $i >= 3; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    if ($d <= $cutoff) $allDates[] = $d;
}
$stmt = $pdo->prepare("SELECT stat_date FROM gsc_daily_stats WHERE project_id = ? AND stat_date >= ?");
$stmt->execute([$projectId, date('Y-m-d', strtotime("-{$fetchDays} days"))]);
$existing = array_column($stmt->fetchAll(), 'stat_date');
$missing  = array_diff($allDates, $existing);

// gsc_page_stats boşsa zorla tüm periyodu yeniden çek
$pageStatsCount = $pdo->prepare("SELECT COUNT(*) FROM gsc_page_stats WHERE project_id = ?");
$pageStatsCount->execute([$projectId]);
$pageStatsEmpty = (int)$pageStatsCount->fetchColumn() === 0;

if (empty($missing) && !$pageStatsEmpty) {
    // Günlük veriler güncel — sadece page_query sync yap
    $startDate = date('Y-m-d', strtotime("-{$fetchDays} days"));
    $endDate   = $cutoff;
} else {
    // Eksik günlük veri var VEYA page_stats boş — tam aralığı çek
    $startDate = $pageStatsEmpty ? date('Y-m-d', strtotime("-{$fetchDays} days")) : min($missing);
    $endDate   = $pageStatsEmpty ? $cutoff : max($missing);
}
$fetched = 0;

try {
    // Günlük istatistikler
    $rows = $gsc->query($siteUrl, $startDate, $endDate, ['date'], 500);
    $stmt = $pdo->prepare("INSERT INTO gsc_daily_stats
        (project_id, stat_date, clicks, impressions, ctr, position)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        clicks=VALUES(clicks), impressions=VALUES(impressions),
        ctr=VALUES(ctr), position=VALUES(position)");
    foreach ($rows as $row) {
        $stmt->execute([
            $projectId,
            $row['keys'][0],
            (int)($row['clicks'] ?? 0),
            (int)($row['impressions'] ?? 0),
            round((float)($row['ctr'] ?? 0), 4),
            round((float)($row['position'] ?? 0), 2),
        ]);
        $fetched++;
    }

    // Sayfa istatistikleri
    $pdo->prepare("DELETE FROM gsc_page_stats WHERE project_id = ? AND stat_date BETWEEN ? AND ?")
        ->execute([$projectId, $startDate, $endDate]);
    $rows = $gsc->query($siteUrl, $startDate, $endDate, ['date', 'page'], 500);
    $stmt = $pdo->prepare("INSERT IGNORE INTO gsc_page_stats
        (project_id, stat_date, page_url, clicks, impressions, ctr, position)
        VALUES (?, ?, ?, ?, ?, ?, ?)");
    foreach ($rows as $row) {
        $stmt->execute([$projectId, $row['keys'][0], $row['keys'][1],
            (int)($row['clicks'] ?? 0), (int)($row['impressions'] ?? 0),
            round((float)($row['ctr'] ?? 0), 4), round((float)($row['position'] ?? 0), 2)]);
    }

    // Sorgu istatistikleri
    $pdo->prepare("DELETE FROM gsc_query_stats WHERE project_id = ? AND stat_date BETWEEN ? AND ?")
        ->execute([$projectId, $startDate, $endDate]);
    $rows = $gsc->query($siteUrl, $startDate, $endDate, ['date', 'query'], 1000);
    $stmt = $pdo->prepare("INSERT IGNORE INTO gsc_query_stats
        (project_id, stat_date, query, clicks, impressions, ctr, position)
        VALUES (?, ?, ?, ?, ?, ?, ?)");
    foreach ($rows as $row) {
        $stmt->execute([$projectId, $row['keys'][0], $row['keys'][1],
            (int)($row['clicks'] ?? 0), (int)($row['impressions'] ?? 0),
            round((float)($row['ctr'] ?? 0), 4), round((float)($row['position'] ?? 0), 2)]);
    }

    // Sayfa+Sorgu istatistikleri — son 7 günü çek (90 gün değil, DB boyutunu kontrol altında tut)
    // Her sync sadece son 7 günü günceller; eski veriler korunur
    $pqDays  = 7;
    $pqStart = date('Y-m-d', strtotime("-{$pqDays} days"));
    $pqEnd   = $cutoff;
    $pdo->prepare("DELETE FROM gsc_page_query_stats WHERE project_id = ? AND stat_date BETWEEN ? AND ?")
        ->execute([$projectId, $pqStart, $pqEnd]);
    // 90 günden eski verileri temizle
    $pdo->prepare("DELETE FROM gsc_page_query_stats WHERE project_id = ? AND stat_date < ?")
        ->execute([$projectId, date('Y-m-d', strtotime('-90 days'))]);
    $rows = $gsc->query($siteUrl, $pqStart, $pqEnd, ['date', 'page', 'query'], 25000);
    $pqFetched = 0;
    $stmt = $pdo->prepare("INSERT IGNORE INTO gsc_page_query_stats
        (project_id, stat_date, page_url, query, clicks, impressions, ctr, position)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($rows as $row) {
        $stmt->execute([
            $projectId,
            $row['keys'][0],
            $row['keys'][1],
            $row['keys'][2],
            (int)($row['clicks'] ?? 0),
            (int)($row['impressions'] ?? 0),
            round((float)($row['ctr'] ?? 0), 4),
            round((float)($row['position'] ?? 0), 2)
        ]);
        $pqFetched++;
    }

    echo json_encode([
        'success' => true,
        'message' => "$fetched günlük, $pqFetched sayfa+sorgu verisi çekildi ($startDate → $endDate)",
        'fetched' => $fetched,
        'pq_fetched' => $pqFetched,
    ]);

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
