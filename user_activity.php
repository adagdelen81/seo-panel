<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/header.php';

requireAdmin();

$user = currentUser();

// logActivity çağır
logActivity($pdo, 'Kullanıcı Aktiviteleri');

// Filtreler
$filterUserId = (int)($_GET['user_id'] ?? 0);
$filterAction = $_GET['action'] ?? '';
$filterDays   = (int)($_GET['days'] ?? 30);
$filterDays   = in_array($filterDays, [7, 30, 90]) ? $filterDays : 30;

// Tüm kullanıcılar
$allUsers = $pdo->query("SELECT id, name, display_name, role, last_seen, last_page FROM users ORDER BY name")->fetchAll();

// Kullanıcı özet — son aktivite + toplam oturum
$summaryStmt = $pdo->prepare("
    SELECT 
        u.id, u.name, u.display_name, u.email, u.role, u.last_seen, u.last_page,
        COUNT(CASE WHEN l.action = 'login' THEN 1 END) as login_count,
        MAX(CASE WHEN l.action = 'login' THEN l.created_at END) as last_login,
        MAX(CASE WHEN l.action = 'logout' THEN l.created_at END) as last_logout,
        COUNT(CASE WHEN l.action = 'page_view' AND l.created_at > DATE_SUB(NOW(), INTERVAL ? DAY) THEN 1 END) as page_views
    FROM users u
    LEFT JOIN user_activity_logs l ON l.user_id = u.id
    GROUP BY u.id
    ORDER BY u.last_seen DESC
");
$summaryStmt->execute([$filterDays]);
$summaries = $summaryStmt->fetchAll();

// Detaylı log
$logWhere = ["l.created_at > DATE_SUB(NOW(), INTERVAL ? DAY)"];
$logParams = [$filterDays];
if ($filterUserId) { $logWhere[] = "l.user_id = ?"; $logParams[] = $filterUserId; }
if ($filterAction) { $logWhere[] = "l.action = ?"; $logParams[] = $filterAction; }

$logStmt = $pdo->prepare("
    SELECT l.*, u.name as user_name, u.display_name, u.role
    FROM user_activity_logs l
    JOIN users u ON u.id = l.user_id
    WHERE " . implode(' AND ', $logWhere) . "
    ORDER BY l.created_at DESC
    LIMIT 500
");
$logStmt->execute($logParams);
$logs = $logStmt->fetchAll();

$sidebarProject = null;

// Zaman formatla
function timeAgo($dt) {
    if (!$dt) return '—';
    $diff = time() - strtotime($dt);
    if ($diff < 60)     return 'Az önce';
    if ($diff < 3600)   return floor($diff/60) . ' dk önce';
    if ($diff < 86400)  return floor($diff/3600) . ' sa önce';
    if ($diff < 604800) return floor($diff/86400) . ' gün önce';
    return date('d.m.Y H:i', strtotime($dt));
}

function onlineStatus($lastSeen) {
    if (!$lastSeen) return ['text' => 'Hiç giriş yapmadı', 'color' => 'slate'];
    $diff = time() - strtotime($lastSeen);
    if ($diff < 300)    return ['text' => 'Çevrimiçi', 'color' => 'emerald'];
    if ($diff < 1800)   return ['text' => 'Az önce', 'color' => 'amber'];
    if ($diff < 86400)  return ['text' => 'Bugün', 'color' => 'blue'];
    return ['text' => timeAgo($lastSeen), 'color' => 'slate'];
}

function roleBadge($role) {
    $map = ['admin' => ['Admin','red'], 'staff' => ['SEO','blue'], 'company_owner' => ['Müşteri','purple'], 'company_member' => ['Üye','slate']];
    [$label, $color] = $map[$role] ?? [$role, 'slate'];
    return "<span class='inline-flex px-2 py-0.5 text-xs font-medium rounded-full bg-{$color}-100 text-{$color}-700'>$label</span>";
}
?>
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<!-- Başlık -->
<div class="mb-6 flex items-center justify-between">
    <div>
        <h1 class="text-xl font-bold text-slate-900">Kullanıcı Aktiviteleri</h1>
        <p class="text-sm text-slate-500 mt-0.5">Giriş/çıkış ve sayfa ziyaret kayıtları</p>
    </div>
    <!-- Periyot filtresi -->
    <div class="flex items-center gap-2">
        <?php foreach ([7 => '7 Gün', 30 => '30 Gün', 90 => '90 Gün'] as $d => $label): ?>
        <a href="?days=<?= $d ?><?= $filterUserId ? '&user_id='.$filterUserId : '' ?><?= $filterAction ? '&action='.$filterAction : '' ?>"
            class="px-3 py-1.5 text-xs font-medium rounded-lg border transition-colors <?= $filterDays === $d ? 'bg-brand-600 text-white border-brand-600' : 'text-slate-600 border-slate-200 hover:border-brand-300' ?>">
            <?= $label ?>
        </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Kullanıcı Özet Kartları -->
<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 mb-8">
<?php foreach ($summaries as $s):
    $status = onlineStatus($s['last_seen']);
    $displayName = $s['display_name'] ?: $s['name'];
    $initials = mb_strtoupper(mb_substr($displayName, 0, 1)) . (strpos($displayName,' ') !== false ? mb_strtoupper(mb_substr(explode(' ',$displayName)[1],0,1)) : '');
?>
<div class="bg-white rounded-xl border border-slate-200 p-4 hover:border-brand-300 transition-colors">
    <div class="flex items-start gap-3">
        <div class="w-10 h-10 rounded-full bg-brand-100 text-brand-700 flex items-center justify-center text-sm font-bold flex-shrink-0 relative">
            <?= htmlspecialchars($initials) ?>
            <span class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full border-2 border-white bg-<?= $status['color'] ?>-500"></span>
        </div>
        <div class="flex-1 min-w-0">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="font-medium text-sm text-slate-900 truncate"><?= htmlspecialchars($displayName) ?></span>
                <?= roleBadge($s['role']) ?>
            </div>
            <p class="text-xs text-slate-500 mt-0.5"><?= htmlspecialchars($s['email']) ?></p>
        </div>
    </div>
    <div class="mt-3 grid grid-cols-3 gap-2 text-center">
        <div class="bg-slate-50 rounded-lg py-2">
            <div class="text-base font-bold text-slate-800"><?= $s['login_count'] ?></div>
            <div class="text-xs text-slate-400">Giriş</div>
        </div>
        <div class="bg-slate-50 rounded-lg py-2">
            <div class="text-base font-bold text-slate-800"><?= $s['page_views'] ?></div>
            <div class="text-xs text-slate-400">Sayfa</div>
        </div>
        <div class="bg-slate-50 rounded-lg py-2">
            <div class="text-xs font-medium text-<?= $status['color'] ?>-600 mt-1"><?= $status['text'] ?></div>
            <div class="text-xs text-slate-400">Durum</div>
        </div>
    </div>
    <div class="mt-3 space-y-1 text-xs text-slate-500">
        <div class="flex justify-between">
            <span>Son Giriş</span>
            <span class="font-medium text-slate-700"><?= $s['last_login'] ? timeAgo($s['last_login']) : '—' ?></span>
        </div>
        <div class="flex justify-between">
            <span>Son Sayfa</span>
            <span class="font-medium text-slate-700 truncate max-w-[120px]"><?= htmlspecialchars($s['last_page'] ?: '—') ?></span>
        </div>
        <div class="flex justify-between">
            <span>Son Aktivite</span>
            <span class="font-medium text-slate-700"><?= timeAgo($s['last_seen']) ?></span>
        </div>
    </div>
    <a href="?days=<?= $filterDays ?>&user_id=<?= $s['id'] ?>" 
        class="mt-3 w-full block text-center text-xs text-brand-600 hover:text-brand-700 py-1.5 border border-brand-200 rounded-lg hover:bg-brand-50 transition-colors">
        Detaylı Log
    </a>
</div>
<?php endforeach; ?>
</div>

<!-- Detaylı Log Tablosu -->
<div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
        <h2 class="font-semibold text-slate-800 text-sm">
            Aktivite Logu
            <?php if ($filterUserId): $fu = array_values(array_filter($allUsers, fn($u) => $u['id'] == $filterUserId))[0] ?? null; ?>
            — <?= htmlspecialchars($fu ? ($fu['display_name'] ?: $fu['name']) : '') ?>
            <?php endif; ?>
            <span class="text-slate-400 font-normal">(<?= count($logs) ?> kayıt)</span>
        </h2>
        <div class="flex items-center gap-2">
            <!-- Kullanıcı filtresi -->
            <select onchange="location.href='?days=<?= $filterDays ?>&user_id='+this.value+'<?= $filterAction ? '&action='.$filterAction : '' ?>'"
                class="text-xs border border-slate-200 rounded-lg px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-400">
                <option value="">Tüm kullanıcılar</option>
                <?php foreach ($allUsers as $u): ?>
                <option value="<?= $u['id'] ?>" <?= $filterUserId == $u['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($u['display_name'] ?: $u['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <!-- Aksiyon filtresi -->
            <select onchange="location.href='?days=<?= $filterDays ?><?= $filterUserId ? '&user_id='.$filterUserId : '' ?>&action='+this.value"
                class="text-xs border border-slate-200 rounded-lg px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-brand-400">
                <option value="">Tüm aksiyonlar</option>
                <option value="login"     <?= $filterAction==='login'     ? 'selected' : '' ?>>Giriş</option>
                <option value="logout"    <?= $filterAction==='logout'    ? 'selected' : '' ?>>Çıkış</option>
                <option value="page_view" <?= $filterAction==='page_view' ? 'selected' : '' ?>>Sayfa Görüntüleme</option>
            </select>
            <?php if ($filterUserId || $filterAction): ?>
            <a href="?days=<?= $filterDays ?>" class="text-xs text-slate-400 hover:text-red-500 transition-colors">✕ Filtre Temizle</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-100">
                <tr>
                    <th class="text-left px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Kullanıcı</th>
                    <th class="text-left px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider w-28">Aksiyon</th>
                    <th class="text-left px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Sayfa</th>
                    <th class="text-left px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider w-28">IP</th>
                    <th class="text-left px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider w-36">Tarih</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
            <?php if (empty($logs)): ?>
                <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400 text-xs italic">Henüz aktivite kaydı yok</td></tr>
            <?php endif; ?>
            <?php foreach ($logs as $log):
                $actionMap = ['login' => ['Giriş','emerald'], 'logout' => ['Çıkış','slate'], 'page_view' => ['Sayfa','blue']];
                [$actionLabel, $actionColor] = $actionMap[$log['action']] ?? [$log['action'],'slate'];
                $dname = $log['display_name'] ?: $log['user_name'];
            ?>
            <tr class="hover:bg-slate-50 transition-colors">
                <td class="px-4 py-2.5">
                    <div class="flex items-center gap-2">
                        <span class="font-medium text-slate-800 text-xs"><?= htmlspecialchars($dname) ?></span>
                        <?= roleBadge($log['role']) ?>
                    </div>
                </td>
                <td class="px-4 py-2.5">
                    <span class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full bg-<?= $actionColor ?>-100 text-<?= $actionColor ?>-700">
                        <?= $actionLabel ?>
                    </span>
                </td>
                <td class="px-4 py-2.5 text-xs text-slate-600"><?= htmlspecialchars($log['page'] ?: '—') ?></td>
                <td class="px-4 py-2.5 text-xs text-slate-400 font-mono"><?= htmlspecialchars($log['ip'] ?: '—') ?></td>
                <td class="px-4 py-2.5 text-xs text-slate-500" title="<?= $log['created_at'] ?>">
                    <?= timeAgo($log['created_at']) ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
