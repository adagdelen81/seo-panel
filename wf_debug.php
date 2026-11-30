<?php
// Geçici debug — workflow veri kontrolü
session_start();
if (empty($_SESSION['user_id'])) { die('Login gerekli'); }
require_once __DIR__ . '/config/database.php';

$projectId = (int)($_GET['id'] ?? 1);

$milestonesStmt = $pdo->prepare("SELECT * FROM project_milestones WHERE project_id = ? ORDER BY sort_order ASC");
$milestonesStmt->execute([$projectId]);
$milestones = $milestonesStmt->fetchAll();

$phasesStmt = $pdo->prepare("SELECT * FROM project_phases WHERE project_id = ? ORDER BY sort_order ASC");
$phasesStmt->execute([$projectId]);
$phases = $phasesStmt->fetchAll();

$tasksStmt = $pdo->prepare("SELECT id, title, status, milestone_id FROM tasks WHERE project_id = ? LIMIT 10");
$tasksStmt->execute([$projectId]);
$tasks = $tasksStmt->fetchAll();

// phase_id kolonunu kontrol et
$msColumns = $pdo->query("SHOW COLUMNS FROM project_milestones")->fetchAll(PDO::FETCH_COLUMN);

echo "<pre>";
echo "=== PHASES (" . count($phases) . ") ===\n";
foreach ($phases as $p) echo "  [{$p['id']}] {$p['name']}\n";

echo "\n=== MILESTONES (" . count($milestones) . ") ===\n";
foreach ($milestones as $m) {
    $phaseId = $m['phase_id'] ?? 'KOL_YOK';
    echo "  [{$m['id']}] {$m['name']} → phase_id: $phaseId\n";
}

echo "\n=== TASKS (ilk 10) ===\n";
foreach ($tasks as $t) echo "  [{$t['id']}] {$t['title']} | ms:{$t['milestone_id']} | {$t['status']}\n";

echo "\n=== project_milestones KOLONLARI ===\n";
echo implode(', ', $msColumns) . "\n";
echo "</pre>";
