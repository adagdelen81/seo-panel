<?php
$pageTitle = 'Projeler';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();
$user = currentUser();

$isSeoTeam = in_array($user['role'], ['admin', 'staff']);

if ($isSeoTeam) {
    $stmt = $pdo->query("SELECT p.*, c.name as company_name, pt.name as pt_name, pt.color as pt_color,
        (SELECT COUNT(*) FROM tasks WHERE project_id = p.id) as task_count,
        (SELECT COUNT(*) FROM tasks WHERE project_id = p.id AND status = 'tamamlandı') as completed_count
        FROM projects p LEFT JOIN companies c ON p.company_id = c.id LEFT JOIN project_types pt ON p.type_id = pt.id ORDER BY p.created_at DESC");
} else {
    $stmt = $pdo->prepare("SELECT p.*, c.name as company_name, pt.name as pt_name, pt.color as pt_color,
        (SELECT COUNT(*) FROM tasks WHERE project_id = p.id) as task_count,
        (SELECT COUNT(*) FROM tasks WHERE project_id = p.id AND status = 'tamamlandı') as completed_count
        FROM projects p LEFT JOIN companies c ON p.company_id = c.id LEFT JOIN project_types pt ON p.type_id = pt.id
        WHERE p.company_id = ? OR p.id IN (SELECT project_id FROM project_members WHERE user_id = ?)
        ORDER BY p.created_at DESC");
    $stmt->execute([$user['company_id'], $user['id']]);
}

$projects = $stmt->fetchAll();

// Müşteri yönlendirmesi — tek proje varsa direkt proje detayına git (header'dan ÖNCE)
if (!$isSeoTeam && count($projects) === 1) {
    header('Location: project.php?id=' . $projects[0]['id'] . '&tab=overview');
    exit;
}

require_once __DIR__ . '/includes/header.php';

$projectTypes = $pdo->query("SELECT id, name, color, icon FROM project_types WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();

// Admin için firma listesi (proje oluşturmada kullanılır)
$companies = [];
if ($user['role'] === 'admin') {
    $companies = $pdo->query("SELECT id, name FROM companies ORDER BY name")->fetchAll();
}

// Admin istatistikleri
$adminStats = null;
if ($user['role'] === 'admin') {
    $currentYear  = date('Y');
    $currentMonth = date('n'); // 1-12
    $currentMonthName = [
        1=>'Ocak',2=>'Şubat',3=>'Mart',4=>'Nisan',5=>'Mayıs',6=>'Haziran',
        7=>'Temmuz',8=>'Ağustos',9=>'Eylül',10=>'Ekim',11=>'Kasım',12=>'Aralık'
    ][$currentMonth];

    // Ciro: ödendi statüsündeki ödemeler
    // Aylık (bu ay)
    $r = $pdo->prepare("SELECT COALESCE(SUM(amount_net),0) as net, COALESCE(SUM(amount_total - amount_net),0) as kdv
        FROM project_payments WHERE status='odendi'
        AND YEAR(due_date)=? AND MONTH(due_date)=?");
    $r->execute([$currentYear, $currentMonth]);
    $monthly = $r->fetch();

    // Yıllık (bu yıl)
    $r = $pdo->prepare("SELECT COALESCE(SUM(amount_net),0) as net, COALESCE(SUM(amount_total - amount_net),0) as kdv
        FROM project_payments WHERE status='odendi' AND YEAR(due_date)=?");
    $r->execute([$currentYear]);
    $yearly = $r->fetch();

    // Toplam (tüm zamanlar)
    $r = $pdo->query("SELECT COALESCE(SUM(amount_net),0) as net, COALESCE(SUM(amount_total - amount_net),0) as kdv
        FROM project_payments WHERE status='odendi'");
    $total = $r->fetch();

    // Sayılar
    $totalCompanies = (int)$pdo->query("SELECT COUNT(*) FROM companies")->fetchColumn();
    $totalProjects  = (int)$pdo->query("SELECT COUNT(*) FROM projects")->fetchColumn();
    $totalTasks     = (int)$pdo->query("SELECT COUNT(*) FROM tasks")->fetchColumn();
    $doneTasks      = (int)$pdo->query("SELECT COUNT(*) FROM tasks WHERE status='tamamlandı'")->fetchColumn();
    $pendingTasks   = (int)$pdo->query("SELECT COUNT(*) FROM tasks WHERE status='beklemede'")->fetchColumn();
    $activeTasks    = (int)$pdo->query("SELECT COUNT(*) FROM tasks WHERE status='ilerliyor'")->fetchColumn();

    $adminStats = compact(
        'monthly','yearly','total',
        'currentMonthName','currentYear',
        'totalCompanies','totalProjects','totalTasks',
        'doneTasks','pendingTasks','activeTasks'
    );
}
?>
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="flex items-center justify-between mb-6">
    <div>
        <h2 class="text-2xl font-bold text-slate-900">Projeler</h2>
        <p class="text-slate-500 text-sm mt-1"><?= count($projects) ?> proje listeleniyor</p>
    </div>
    <?php if ($isSeoTeam): ?>
    <button onclick="openModal('createProjectModal')" class="inline-flex items-center gap-2 bg-brand-600 hover:bg-brand-700 text-white font-medium py-2.5 px-4 rounded-lg text-sm transition-colors shadow-sm">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        Yeni Proje
    </button>
    <?php endif; ?>
</div>

<?php if ($adminStats): ?>
<?php
    function fmtMoney($n) {
        return number_format((float)$n, 2, ',', '.') . ' ₺';
    }
?>
<!-- Admin İstatistik Kartları -->
<div class="mb-8 space-y-4">

    <!-- Ciro Satırı -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">

        <!-- Aylık Ciro -->
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider"><?= $adminStats['currentMonthName'] ?> Cirosu</span>
                <span class="w-8 h-8 rounded-lg bg-emerald-50 flex items-center justify-center">
                    <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
            </div>
            <p class="text-2xl font-bold text-slate-900"><?= fmtMoney($adminStats['monthly']['net']) ?></p>
            <p class="text-xs text-slate-400 mt-1">KDV: +<?= fmtMoney($adminStats['monthly']['kdv']) ?></p>
        </div>

        <!-- Yıllık Ciro -->
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider"><?= $adminStats['currentYear'] ?> Yılı Cirosu</span>
                <span class="w-8 h-8 rounded-lg bg-blue-50 flex items-center justify-center">
                    <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                </span>
            </div>
            <p class="text-2xl font-bold text-slate-900"><?= fmtMoney($adminStats['yearly']['net']) ?></p>
            <p class="text-xs text-slate-400 mt-1">KDV: +<?= fmtMoney($adminStats['yearly']['kdv']) ?></p>
        </div>

        <!-- Toplam Ciro -->
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="flex items-center justify-between mb-3">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Toplam Ciro</span>
                <span class="w-8 h-8 rounded-lg bg-violet-50 flex items-center justify-center">
                    <svg class="w-4 h-4 text-violet-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                </span>
            </div>
            <p class="text-2xl font-bold text-slate-900"><?= fmtMoney($adminStats['total']['net']) ?></p>
            <p class="text-xs text-slate-400 mt-1">KDV: +<?= fmtMoney($adminStats['total']['kdv']) ?></p>
        </div>

    </div>

    <!-- Sayısal İstatistikler -->
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">

        <div class="bg-white rounded-xl border border-slate-200 px-4 py-4 text-center">
            <p class="text-2xl font-bold text-slate-900"><?= $adminStats['totalCompanies'] ?></p>
            <p class="text-xs text-slate-400 mt-1 font-medium">Müşteri</p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 px-4 py-4 text-center">
            <p class="text-2xl font-bold text-slate-900"><?= $adminStats['totalProjects'] ?></p>
            <p class="text-xs text-slate-400 mt-1 font-medium">Proje</p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 px-4 py-4 text-center">
            <p class="text-2xl font-bold text-slate-900"><?= $adminStats['totalTasks'] ?></p>
            <p class="text-xs text-slate-400 mt-1 font-medium">Toplam Görev</p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 px-4 py-4 text-center">
            <p class="text-2xl font-bold text-emerald-600"><?= $adminStats['doneTasks'] ?></p>
            <p class="text-xs text-slate-400 mt-1 font-medium">Tamamlanan</p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 px-4 py-4 text-center">
            <p class="text-2xl font-bold text-blue-600"><?= $adminStats['activeTasks'] ?></p>
            <p class="text-xs text-slate-400 mt-1 font-medium">Devam Eden</p>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 px-4 py-4 text-center">
            <p class="text-2xl font-bold text-slate-500"><?= $adminStats['pendingTasks'] ?></p>
            <p class="text-xs text-slate-400 mt-1 font-medium">Bekleyen</p>
        </div>

    </div>

</div>


<?php endif; ?>

<?php if (empty($projects)): ?>
<div class="text-center py-20">
    <svg class="w-16 h-16 text-slate-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
    <p class="text-slate-500 text-lg">Henüz proje bulunmuyor</p>
    <p class="text-slate-400 text-sm mt-1">Yeni bir proje ekleyerek başlayın</p>
</div>
<?php else: ?>
<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
    <?php foreach ($projects as $p): ?>
    <?php
        $progress = $p['task_count'] > 0 ? round(($p['completed_count'] / $p['task_count']) * 100) : 0;
    ?>
    <a href="project.php?id=<?= $p['id'] ?>" class="group block bg-white rounded-xl border border-slate-200 p-5 hover:shadow-md hover:border-slate-300 transition-all duration-200">
        <div class="flex items-start justify-between mb-3">
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2">
                    <h3 class="font-semibold text-slate-900 group-hover:text-brand-600 transition-colors truncate"><?= htmlspecialchars($p['name']) ?></h3>
                    <?php if (!empty($p['pt_name'])): ?>
                    <span class="flex-shrink-0 text-xs px-1.5 py-0.5 rounded-full font-medium"
                          style="background:<?= htmlspecialchars($p['pt_color'] ?? '#3b82f6') ?>22;color:<?= htmlspecialchars($p['pt_color'] ?? '#3b82f6') ?>">
                        <?= htmlspecialchars($p['pt_name']) ?>
                    </span>
                    <?php endif; ?>
                </div>
                <p class="text-xs text-slate-400 mt-0.5"><?= htmlspecialchars($p['company_name'] ?? 'Firma atanmamış') ?></p>
            </div>
            <?php if ($isSeoTeam): ?>
            <button onclick="event.preventDefault(); event.stopPropagation(); openDeleteProjectModal(<?= $p['id'] ?>, '<?= addslashes(htmlspecialchars($p['name'])) ?>')" class="opacity-0 group-hover:opacity-100 p-1.5 text-slate-400 hover:text-red-500 rounded-md hover:bg-red-50 transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            </button>
            <?php endif; ?>
        </div>
        <?php if ($p['website']): ?>
        <div class="flex items-center gap-1 mb-2" onclick="event.preventDefault(); window.open('<?= htmlspecialchars($p['website']) ?>', '_blank')">
            <svg class="w-3 h-3 text-slate-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9"/></svg>
            <span class="text-xs text-brand-600 hover:underline truncate"><?= htmlspecialchars(preg_replace('#^https?://#', '', rtrim($p['website'], '/'))) ?></span>
        </div>
        <?php endif; ?>
        <?php if ($p['contract_type']): ?>
        <div class="flex items-center gap-2 mb-3">
            <?php if ($p['contract_type'] === 'periodik'): ?>
            <span class="text-xs text-blue-700 bg-blue-50 px-2 py-0.5 rounded-full">Periyodik <?= $p['contract_duration'] ? '· '.$p['contract_duration'].' ay' : '' ?></span>
            <?php else: ?>
            <span class="text-xs text-purple-700 bg-purple-50 px-2 py-0.5 rounded-full">Sabit <?= $p['contract_duration'] ? '· '.$p['contract_duration'].' gün' : '' ?></span>
            <?php endif; ?>
            <?php if ($p['contract_end_date']): ?>
            <?php
                $today2  = new DateTime();
                $endDt2  = new DateTime($p['contract_end_date']);
                $diff2   = $today2->diff($endDt2);
                $dl      = (int)$diff2->days * ($endDt2 >= $today2 ? 1 : -1);
            ?>
            <span class="text-xs <?= $dl < 0 ? 'text-red-600' : ($dl <= 30 ? 'text-amber-600' : 'text-slate-500') ?>">
                <?= $dl < 0 ? '⚠ '.abs($dl).' gün geçti' : $dl.' gün kaldı' ?>
            </span>
            <?php endif; ?>
        </div>
        <?php elseif ($p['description']): ?>
        <p class="text-sm text-slate-500 line-clamp-2 mb-4"><?= htmlspecialchars($p['description']) ?></p>
        <?php endif; ?>
        <div class="flex items-center justify-between text-xs text-slate-400">
            <span><?= $p['task_count'] ?> görev</span>
            <div class="flex items-center gap-2">
                <div class="w-20 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                    <div class="h-full bg-brand-500 rounded-full transition-all" style="width: <?= $progress ?>%"></div>
                </div>
                <span class="font-medium text-slate-500"><?= $progress ?>%</span>
            </div>
        </div>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Create Project Modal -->
<div id="createProjectModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createProjectModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Yeni Proje Oluştur</h3>
                <button onclick="closeModal('createProjectModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="createProjectForm" onsubmit="submitCreateProject(event)" class="space-y-4">
                <!-- Proje Tipi -->
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Proje Tipi</label>
                    <div class="grid grid-cols-2 gap-2" id="typeSelector">
                        <?php foreach ($projectTypes as $pt): ?>
                        <label class="type-option flex items-center gap-2 p-2.5 border-2 rounded-lg cursor-pointer transition-colors hover:border-brand-300"
                               style="--type-color: <?= htmlspecialchars($pt['color']) ?>"
                               data-type-id="<?= $pt['id'] ?>">
                            <input type="radio" name="type_id" value="<?= $pt['id'] ?>" class="sr-only"
                                <?= $pt === reset($projectTypes) ? 'checked' : '' ?>>
                            <span class="w-3 h-3 rounded-full flex-shrink-0" style="background:<?= htmlspecialchars($pt['color']) ?>"></span>
                            <span class="text-xs font-medium text-slate-700"><?= htmlspecialchars($pt['name']) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Proje Adı</label>
                    <input type="text" name="name" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent" placeholder="Proje adını girin">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Açıklama</label>
                    <textarea name="description" rows="3" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent resize-none" placeholder="Proje hakkında kısa bir açıklama"></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Web Sitesi</label>
                    <input type="url" name="website" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent" placeholder="https://example.com">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Sözleşme Tipi</label>
                        <select name="contract_type" id="newContractType" onchange="newUpdateDurationLabel()"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Seçin (isteğe bağlı)</option>
                            <option value="periodik">Aylık Periyodik</option>
                            <option value="sabit">Sabit</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Süre <span id="newDurationLabel">(ay/gün)</span></label>
                        <input type="number" name="contract_duration" min="1"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: 12">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Sözleşme Başlangıç Tarihi</label>
                    <input type="date" name="contract_start_date"
                        class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Firma</label>
                    <select name="company_id" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent bg-white">
                        <option value="">Firma seçin</option>
                        <?php foreach ($companies as $c): ?>
                        <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('createProjectModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
async function submitCreateProject(e) {
    e.preventDefault();
    const form = e.target;
    const checkedType = form.querySelector('input[name="type_id"]:checked');
    const data = {
        name: form.name.value,
        description: form.description.value,
        website: form.website.value,
        company_id: form.company_id.value,
        type_id: checkedType ? checkedType.value : null,
        contract_type: form.contract_type.value,
        contract_duration: form.contract_duration.value,
        contract_start_date: form.contract_start_date.value,
    };
    try {
        await apiRequest('api/projects.php', 'POST', data);
        showToast('Proje başarıyla oluşturuldu');
        setTimeout(() => location.reload(), 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function newUpdateDurationLabel() {
    const type = document.getElementById('newContractType').value;
    document.getElementById('newDurationLabel').textContent = type === 'sabit' ? '(gün)' : '(ay)';
}

let _deleteProjectId = null;

function openDeleteProjectModal(id, name) {
    _deleteProjectId = id;
    document.getElementById('deleteProjectName').textContent = name;
    document.getElementById('deleteProjectConfirmInput').value = '';
    document.getElementById('deleteProjectBtn').disabled = true;
    openModal('deleteProjectModal');
}

document.addEventListener('DOMContentLoaded', function() {
    const input = document.getElementById('deleteProjectConfirmInput');
    const btn   = document.getElementById('deleteProjectBtn');
    if (input && btn) {
        input.addEventListener('input', function() {
            btn.disabled = this.value.trim() !== 'Evet projeyi silmek istiyorum.';
        });
    }
});

async function deleteProject() {
    if (!_deleteProjectId) return;
    try {
        await apiRequest('api/projects.php?id=' + _deleteProjectId, 'DELETE');
        showToast('Proje silindi');
        setTimeout(() => location.reload(), 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}
</script>

<!-- Proje Silme Güvenlik Modalı -->
<div id="deleteProjectModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/40 backdrop-blur-sm" onclick="closeModal('deleteProjectModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 rounded-full bg-red-100 flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
                <div>
                    <h3 class="text-base font-semibold text-slate-900">Projeyi Sil</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Bu işlem geri alınamaz</p>
                </div>
            </div>
            <p class="text-sm text-slate-600 mb-1">
                <strong id="deleteProjectName" class="text-slate-900"></strong> projesini ve tüm görevlerini, hedef sayfalarını, ödemelerini kalıcı olarak silmek üzeresiniz.
            </p>
            <p class="text-sm text-slate-500 mb-4">Onaylamak için aşağıya tam olarak şunu yazın:</p>
            <p class="text-xs font-mono bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 mb-3 text-slate-700 select-all">Evet projeyi silmek istiyorum.</p>
            <input type="text" id="deleteProjectConfirmInput"
                   class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-500 mb-5"
                   placeholder="Yukarıdaki metni buraya yazın...">
            <div class="flex justify-end gap-3">
                <button onclick="closeModal('deleteProjectModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                <button id="deleteProjectBtn" onclick="deleteProject()" disabled
                        class="px-4 py-2.5 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700 transition-colors disabled:opacity-40 disabled:cursor-not-allowed">
                    Kalıcı Olarak Sil
                </button>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
