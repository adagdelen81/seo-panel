<?php
/**
 * GitHub Deploy Script
 * Bu dosyayı tarayıcıdan aç → GitHub'daki son sürümü indirir ve günceller
 * URL: https://musteri.alidagdelen.com/deploy.php?key=DEPLOY_KEY
 */

define('DEPLOY_KEY',   'seopanel2024');          // Güvenlik anahtarı — istersen değiştir
define('GITHUB_REPO',  'adagdelen81/seo-panel');  // GitHub repo
define('GITHUB_BRANCH','main');
define('BASE_DIR',     __DIR__);

// Güvenlik kontrolü
if (($_GET['key'] ?? '') !== DEPLOY_KEY) {
    http_response_code(403);
    die('Yetkisiz erişim.');
}

// Korunacak dosyalar — bunlar hiç silinmez/üzerine yazılmaz
$protected = [
    'config/database.php',
    'deploy.php',
    '.htaccess',
    '.user.ini',
    'php.ini',
];

// Yükleme dizinleri — bunlar temizlenmez
$keepDirs = ['uploads'];

$log = [];
$log[] = date('Y-m-d H:i:s') . ' — Deploy başladı';

// 1. GitHub'dan zip indir
$zipUrl  = "https://github.com/" . GITHUB_REPO . "/archive/refs/heads/" . GITHUB_BRANCH . ".zip";
$zipFile = sys_get_temp_dir() . '/seopanel_deploy_' . time() . '.zip';

$log[] = "ZIP indiriliyor: $zipUrl";

$ctx = stream_context_create(['http' => [
    'timeout'          => 60,
    'follow_location'  => true,
    'user_agent'       => 'PHP Deploy Script',
]]);

$zipData = file_get_contents($zipUrl, false, $ctx);
if ($zipData === false) {
    die("HATA: GitHub'dan dosya indirilemedi. İnternet bağlantısını veya repo adını kontrol edin.");
}
file_put_contents($zipFile, $zipData);
$log[] = "ZIP indirildi (" . round(strlen($zipData) / 1024) . " KB)";

// 2. Zip'i aç
$zip = new ZipArchive();
if ($zip->open($zipFile) !== true) {
    unlink($zipFile);
    die("HATA: ZIP açılamadı.");
}

$tmpDir   = sys_get_temp_dir() . '/seopanel_deploy_' . time();
$zip->extractTo($tmpDir);
$zip->close();
unlink($zipFile);

// GitHub zip'i repo-branch/ alt dizinine çıkarır
$repoSlug   = str_replace('/', '-', GITHUB_REPO) . '-' . GITHUB_BRANCH;
$sourceDir  = $tmpDir . '/' . $repoSlug;

if (!is_dir($sourceDir)) {
    // Alt dizin adını bul
    $dirs = glob($tmpDir . '/*', GLOB_ONLYDIR);
    $sourceDir = $dirs[0] ?? $tmpDir;
}

$log[] = "Kaynak dizin: $sourceDir";

// 3. Dosyaları kopyala
$updated = 0;
$skipped = 0;

function copyDir($src, $dst, $protected, $baseDst, &$log, &$updated, &$skipped) {
    if (!is_dir($dst)) mkdir($dst, 0755, true);

    $items = scandir($src);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;

        $srcPath = $src . '/' . $item;
        $dstPath = $dst . '/' . $item;
        $relPath = ltrim(str_replace($baseDst, '', $dstPath), '/');

        if (is_dir($srcPath)) {
            copyDir($srcPath, $dstPath, $protected, $baseDst, $log, $updated, $skipped);
        } else {
            // Korunan dosyaları atla
            if (in_array($relPath, $protected)) {
                $skipped++;
                continue;
            }
            copy($srcPath, $dstPath);
            $updated++;
        }
    }
}

copyDir($sourceDir, BASE_DIR, $protected, BASE_DIR, $log, $updated, $skipped);

// 4. Geçici dizini temizle
function rrmdir($dir) {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..') continue;
        is_dir("$dir/$f") ? rrmdir("$dir/$f") : unlink("$dir/$f");
    }
    rmdir($dir);
}
rrmdir($tmpDir);

$log[] = "Tamamlandı: $updated dosya güncellendi, $skipped korunan dosya atlandı.";
$log[] = date('Y-m-d H:i:s') . ' — Deploy bitti ✓';

// Çıktı
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Deploy</title>
<style>
body { font-family: monospace; background: #0f172a; color: #94a3b8; padding: 2rem; }
h2 { color: #22c55e; }
.ok { color: #22c55e; }
.info { color: #60a5fa; }
pre { background: #1e293b; padding: 1rem; border-radius: 8px; line-height: 1.6; }
</style>
</head>
<body>
<h2>✓ Deploy Tamamlandı</h2>
<pre><?= implode("\n", array_map('htmlspecialchars', $log)) ?></pre>
<p class="ok">Güncellenen dosya: <strong><?= $updated ?></strong> | Atlanan (korunan): <strong><?= $skipped ?></strong></p>
</body>
</html>
