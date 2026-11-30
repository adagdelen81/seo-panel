<?php
/**
 * GSC Günlük Veri Çekme - Cron Job
 *
 * Kullanım (her gece 02:00'de çalıştır):
 *   0 2 * * * php /var/www/html/cron/fetch_gsc.php >> /var/log/gsc_cron.log 2>&1
 *
 * Windows XAMPP için: Windows Task Scheduler ile
 *   php C:\xampp2\htdocs\php-seo-panel-updated\cron\fetch_gsc.php
 */

// CLI veya web'den çalışabilir; web'den sadece localhost
if (php_sapi_name() !== 'cli') {
    $allowed = ['127.0.0.1', '::1', 'localhost'];
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', $allowed)) {
        http_response_code(403);
        exit('Forbidden');
    }
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/GscClient.php';

$serviceAccountFile = __DIR__ . '/../config/gsc-service-account.json';

if (!file_exists($serviceAccountFile)) {
    echo "[ERROR] Service account dosyası bulunamadı: $serviceAccountFile\n";
    exit(1);
}

// GSC API verileri bugünden 3 gün gecikmeyle gelir
// Dün için çek (veya son 3 gün eksikse hepsini tamamla)
$fetchDate = date('Y-m-d', strtotime('-3 days'));

echo "[" . date('Y-m-d H:i:s') . "] GSC veri çekme başladı. Tarih: $fetchDate\n";

// GSC aktif projeleri getir
$stmt = $pdo->query("SELECT id, name, gsc_site_url FROM projects WHERE gsc_enabled = 1 AND gsc_site_url IS NOT NULL AND gsc_site_url != ''");
$projects = $stmt->fetchAll();

if (empty($projects)) {
    echo "[INFO] GSC aktif proje bulunamadı.\n";
    exit(0);
}

echo "[INFO] " . count($projects) . " proje bulundu.\n";

try {
    $gsc = new GscClient($serviceAccountFile);
} catch (Exception $e) {
    echo "[ERROR] GSC client başlatılamadı: " . $e->getMessage() . "\n";
    exit(1);
}

foreach ($projects as $project) {
    $projectId  = (int)$project['id'];
    $projectName = $project['name'];
    $siteUrl    = $project['gsc_site_url'];

    echo "\n[INFO] Proje: $projectName ($siteUrl)\n";

    // Son 90 günlük eksik verileri tespit et
    $missingDates = getMissingDates($pdo, $projectId, 90);
    if (empty($missingDates)) {
        echo "  [SKIP] Güncel veri mevcut.\n";
        continue;
    }

    $startDate = min($missingDates);
    $endDate   = max($missingDates);
    echo "  [FETCH] $startDate → $endDate (" . count($missingDates) . " gün)\n";

    try {
        // 1. Günlük genel istatistikler
        fetchDailyStats($gsc, $pdo, $projectId, $siteUrl, $startDate, $endDate);

        // 2. Sayfa bazlı istatistikler (en iyi 500 sayfa)
        fetchPageStats($gsc, $pdo, $projectId, $siteUrl, $startDate, $endDate);

        // 3. Sorgu/anahtar kelime istatistikleri (en iyi 1000 sorgu)
        fetchQueryStats($gsc, $pdo, $projectId, $siteUrl, $startDate, $endDate);

        // 4. Sayfa+Sorgu istatistikleri — hedef sayfa organik performansı için
        // Her zaman son 30 günü çeker (missingDates aralığından bağımsız)
        $pqStart = date('Y-m-d', strtotime('-30 days'));
        $pqEnd   = date('Y-m-d', strtotime('-3 days')); // GSC 3 gün gecikme
        fetchPageQueryStats($gsc, $pdo, $projectId, $siteUrl, $pqStart, $pqEnd);

        echo "  [OK] Veriler kaydedildi.\n";

    } catch (Exception $e) {
        echo "  [ERROR] " . $e->getMessage() . "\n";
    }
}

echo "\n[" . date('Y-m-d H:i:s') . "] GSC veri çekme tamamlandı.\n";


// ----------------------------------------------------------------
// Yardımcı fonksiyonlar
// ----------------------------------------------------------------

function getMissingDates(PDO $pdo, int $projectId, int $days): array {
    // Son X günün tarihlerini üret
    $allDates = [];
    $cutoff   = date('Y-m-d', strtotime('-3 days')); // GSC 3 gün gecikme
    for ($i = $days; $i >= 3; $i--) {
        $d = date('Y-m-d', strtotime("-$i days"));
        if ($d <= $cutoff) $allDates[] = $d;
    }

    // DB'de var olanları çek
    $stmt = $pdo->prepare("SELECT stat_date FROM gsc_daily_stats WHERE project_id = ? AND stat_date >= ?");
    $stmt->execute([$projectId, date('Y-m-d', strtotime("-{$days} days"))]);
    $existing = array_column($stmt->fetchAll(), 'stat_date');

    return array_diff($allDates, $existing);
}

function fetchDailyStats(GscClient $gsc, PDO $pdo, int $projectId, string $siteUrl, string $start, string $end): void {
    $rows = $gsc->query($siteUrl, $start, $end, ['date'], 500);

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
    }
    echo "  [daily] " . count($rows) . " satır kaydedildi.\n";
}

function fetchPageStats(GscClient $gsc, PDO $pdo, int $projectId, string $siteUrl, string $start, string $end): void {
    $rows = $gsc->query($siteUrl, $start, $end, ['date', 'page'], 500);

    $stmt = $pdo->prepare("INSERT INTO gsc_page_stats
        (project_id, stat_date, page_url, clicks, impressions, ctr, position)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        clicks=VALUES(clicks), impressions=VALUES(impressions),
        ctr=VALUES(ctr), position=VALUES(position)");

    foreach ($rows as $row) {
        $stmt->execute([
            $projectId,
            $row['keys'][0],
            $row['keys'][1],
            (int)($row['clicks'] ?? 0),
            (int)($row['impressions'] ?? 0),
            round((float)($row['ctr'] ?? 0), 4),
            round((float)($row['position'] ?? 0), 2),
        ]);
    }
    echo "  [pages] " . count($rows) . " satır kaydedildi.\n";
}

function fetchQueryStats(GscClient $gsc, PDO $pdo, int $projectId, string $siteUrl, string $start, string $end): void {
    $rows = $gsc->query($siteUrl, $start, $end, ['date', 'query'], 1000);

    $stmt = $pdo->prepare("INSERT INTO gsc_query_stats
        (project_id, stat_date, query, clicks, impressions, ctr, position)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        clicks=VALUES(clicks), impressions=VALUES(impressions),
        ctr=VALUES(ctr), position=VALUES(position)");

    foreach ($rows as $row) {
        $stmt->execute([
            $projectId,
            $row['keys'][0],
            $row['keys'][1],
            (int)($row['clicks'] ?? 0),
            (int)($row['impressions'] ?? 0),
            round((float)($row['ctr'] ?? 0), 4),
            round((float)($row['position'] ?? 0), 2),
        ]);
    }
    echo "  [queries] " . count($rows) . " satır kaydedildi.\n";
}

function fetchPageQueryStats(GscClient $gsc, PDO $pdo, int $projectId, string $siteUrl, string $start, string $end): void {
    // Sayfa+Sorgu — hedef sayfaların organik sorgu verisi için
    // Her cron çalışmasında sadece o günkü aralığı günceller
    $rows = $gsc->query($siteUrl, $start, $end, ['date', 'page', 'query'], 25000);

    if (empty($rows)) {
        echo "  [page_queries] 0 satır (veri yok).\n";
        return;
    }

    $pdo->prepare("DELETE FROM gsc_page_query_stats WHERE project_id = ? AND stat_date BETWEEN ? AND ?")
        ->execute([$projectId, $start, $end]);

    // 90 günden eski verileri temizle
    $pdo->prepare("DELETE FROM gsc_page_query_stats WHERE project_id = ? AND stat_date < ?")
        ->execute([$projectId, date('Y-m-d', strtotime('-90 days'))]);

    $stmt = $pdo->prepare("INSERT IGNORE INTO gsc_page_query_stats
        (project_id, stat_date, page_url, query, clicks, impressions, ctr, position)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

    foreach ($rows as $row) {
        $stmt->execute([
            $projectId,
            $row['keys'][0], // date
            $row['keys'][1], // page
            $row['keys'][2], // query
            (int)($row['clicks'] ?? 0),
            (int)($row['impressions'] ?? 0),
            round((float)($row['ctr'] ?? 0), 4),
            round((float)($row['position'] ?? 0), 2),
        ]);
    }
    echo "  [page_queries] " . count($rows) . " satır kaydedildi.\n";
}
