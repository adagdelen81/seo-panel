<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/api_auth.php';

header('Content-Type: application/json; charset=utf-8');

$targetPageId = (int)($_GET['target_page_id'] ?? 0);
$days         = (int)($_GET['days'] ?? 90);
$days         = in_array($days, [30, 60, 90]) ? $days : 90;

if (!$targetPageId) {
    http_response_code(400); echo json_encode(['error' => 'target_page_id gerekli']); exit;
}

$tp = $pdo->prepare("SELECT tp.url, tp.project_id, p.gsc_site_url, p.gsc_enabled
    FROM target_pages tp JOIN projects p ON p.id = tp.project_id WHERE tp.id = ?");
$tp->execute([$targetPageId]);
$page = $tp->fetch();

if (!$page) { http_response_code(404); echo json_encode(['error' => 'Sayfa bulunamadı']); exit; }
if (!$page['gsc_enabled']) { echo json_encode(['error' => 'GSC bu proje için aktif değil', 'gsc_enabled' => false]); exit; }

$projectId = (int)$page['project_id'];
$pageUrl   = $page['url'];
$startDate = date('Y-m-d', strtotime("-{$days} days"));

// Günlük trend
$daily = $pdo->prepare("SELECT stat_date, clicks, impressions, ctr, position
    FROM gsc_page_stats WHERE project_id = ? AND page_url = ? AND stat_date >= ?
    ORDER BY stat_date ASC");
$daily->execute([$projectId, $pageUrl, $startDate]);
$dailyRows = $daily->fetchAll();

// Özet
$summary = $pdo->prepare("SELECT SUM(clicks) as total_clicks, SUM(impressions) as total_impressions,
    AVG(ctr) as avg_ctr, AVG(position) as avg_position
    FROM gsc_page_stats WHERE project_id = ? AND page_url = ? AND stat_date >= ?");
$summary->execute([$projectId, $pageUrl, $startDate]);
$sum = $summary->fetch();

// Sayfaya özgü sorgular — gsc_page_query_stats tablosundan
$qStmt = $pdo->prepare("SELECT query, SUM(clicks) as clicks, SUM(impressions) as impressions,
    AVG(ctr) as avg_ctr, AVG(position) as avg_position
    FROM gsc_page_query_stats
    WHERE project_id = ? AND page_url = ? AND stat_date >= ?
    GROUP BY query ORDER BY clicks DESC, impressions DESC LIMIT 50");
$qStmt->execute([$projectId, $pageUrl, $startDate]);
$queryRows = $qStmt->fetchAll();

// Son sync
$lastSync = $pdo->prepare("SELECT MAX(stat_date) FROM gsc_page_stats WHERE project_id = ? AND page_url = ?");
$lastSync->execute([$projectId, $pageUrl]);
$lastDate = $lastSync->fetchColumn();

// Debug
$pqCount = $pdo->prepare("SELECT COUNT(*) FROM gsc_page_query_stats WHERE project_id = ? AND page_url = ?");
$pqCount->execute([$projectId, $pageUrl]);
$pageQueryCount = (int)$pqCount->fetchColumn();

echo json_encode([
    'success'    => true,
    'summary'    => $sum,
    'daily'      => $dailyRows,
    'queries'    => $queryRows,
    'last_sync'  => $lastDate,
    'page_url'   => $pageUrl,
    'days'       => $days,
    'needs_sync' => empty($queryRows),
    '_debug'     => ['page_query_count' => $pageQueryCount, 'daily_count' => count($dailyRows)],
]);
