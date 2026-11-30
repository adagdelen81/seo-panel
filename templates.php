<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();
$user = currentUser();
$isSeoTeam = in_array($user['role'], ['admin','staff']);
if (!$isSeoTeam) { header('Location: dashboard.php'); exit; }
$pageTitle = 'Görev Şablonları';

$filterTypeId  = (int)($_GET['type_id'] ?? 0);
$selectedTplId = (int)($_GET['tpl'] ?? 0);

$projectTypes  = $pdo->query("SELECT * FROM project_types ORDER BY sort_order ASC")->fetchAll();
$allCategories = $pdo->query("SELECT tc.*, pt.name as type_name FROM task_categories tc LEFT JOIN project_types pt ON tc.type_id = pt.id ORDER BY tc.type_id, tc.name")->fetchAll();

$tplBase = "SELECT pt.*, ptype.name as type_name, ptype.color as type_color,
    (SELECT COUNT(*) FROM project_template_tasks WHERE template_id = pt.id) as task_count,
    (SELECT COUNT(*) FROM project_template_milestones WHERE template_id = pt.id) as milestone_count
    FROM project_templates pt LEFT JOIN project_types ptype ON pt.type_id = ptype.id";
if ($filterTypeId) {
    $tplStmt = $pdo->prepare($tplBase . " WHERE pt.type_id = ? ORDER BY pt.sort_order ASC");
    $tplStmt->execute([$filterTypeId]);
} else {
    $tplStmt = $pdo->query($tplBase . " ORDER BY ptype.sort_order ASC, pt.sort_order ASC");
}
$templates = $tplStmt->fetchAll();

$selectedTpl = null;
$tplMilestones = [];
$tplTasks = [];
if ($selectedTplId) {
    $s = $pdo->prepare("SELECT pt.*, ptype.name as type_name, ptype.color as type_color FROM project_templates pt LEFT JOIN project_types ptype ON pt.type_id = ptype.id WHERE pt.id = ?");
    $s->execute([$selectedTplId]);
    $selectedTpl = $s->fetch();

    $ms = $pdo->prepare("SELECT ptm.*, (SELECT COUNT(*) FROM project_template_tasks WHERE template_milestone_id = ptm.id) as task_count FROM project_template_milestones ptm WHERE ptm.template_id = ? ORDER BY ptm.sort_order ASC");
    $ms->execute([$selectedTplId]);
    $tplMilestones = $ms->fetchAll();

    $ts = $pdo->prepare("SELECT ptt.*, tc.name as cat_name, tc.color as cat_color FROM project_template_tasks ptt LEFT JOIN task_categories tc ON ptt.category_id = tc.id WHERE ptt.template_id = ? ORDER BY ptt.template_milestone_id ASC, ptt.sort_order ASC");
    $ts->execute([$selectedTplId]);
    $tplTasks = $ts->fetchAll();

    // Görevleri milestone'a göre grupla
    $tasksByMilestone = ['none' => []];
    foreach ($tplMilestones as $ms_item) $tasksByMilestone[$ms_item['id']] = [];
    foreach ($tplTasks as $t) {
        $key = $t['template_milestone_id'] ?: 'none';
        $tasksByMilestone[$key][] = $t;
    }
}

$pColors = ['dusuk'=>'text-slate-400','normal'=>'text-blue-500','yuksek'=>'text-orange-500','kritik'=>'text-red-600'];
$pLabels = ['dusuk'=>'Düşük','normal'=>'Normal','yuksek'=>'Yüksek','kritik'=>'Kritik'];

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>

<div class="flex items-center justify-between mb-5">
    <div>
        <h2 class="text-lg font-bold text-slate-900">Görev Şablonları</h2>
        <p class="text-xs text-slate-400 mt-0.5">Projelere tek tıkla uygulanabilir görev şablonları</p>
    </div>
    <button onclick="openModal('createTplModal')" class="inline-flex items-center gap-1.5 px-3 py-2 bg-brand-600 text-white text-xs font-medium rounded-lg hover:bg-brand-700 transition-colors">
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        Yeni Şablon
    </button>
</div>

<!-- Tip filtresi -->
<div class="flex gap-2 mb-5 flex-wrap">
    <a href="templates.php" class="px-3 py-1 text-xs font-medium rounded-full border transition-colors <?= !$filterTypeId ? 'bg-brand-600 text-white border-brand-600' : 'text-slate-600 border-slate-200 hover:border-brand-300' ?>">Tümü</a>
    <?php foreach ($projectTypes as $pt): ?>
    <a href="templates.php?type_id=<?= $pt['id'] ?>" class="px-3 py-1 text-xs font-medium rounded-full border transition-colors <?= $filterTypeId == $pt['id'] ? 'bg-brand-600 text-white border-brand-600' : 'text-slate-600 border-slate-200 hover:border-brand-300' ?>">
        <?= htmlspecialchars($pt['name']) ?>
    </a>
    <?php endforeach; ?>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

    <!-- Sol: Şablon listesi -->
    <div class="lg:col-span-1 space-y-2">
        <?php if (empty($templates)): ?>
        <div class="text-center py-12 bg-white rounded-xl border border-slate-200">
            <p class="text-slate-400 text-sm">Henüz şablon yok</p>
        </div>
        <?php else: ?>
        <?php foreach ($templates as $tpl): ?>
        <a href="templates.php?tpl=<?= $tpl['id'] ?><?= $filterTypeId ? '&type_id='.$filterTypeId : '' ?>"
           class="block bg-white rounded-xl border transition-colors hover:border-brand-300 <?= $selectedTplId == $tpl['id'] ? 'border-brand-500 shadow-sm' : 'border-slate-200' ?>">
            <div class="px-4 py-3 flex items-center gap-3">
                <div class="w-1 self-stretch rounded-full flex-shrink-0" style="background:<?= htmlspecialchars($tpl['type_color'] ?? '#94a3b8') ?>"></div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-slate-800 truncate"><?= htmlspecialchars($tpl['name']) ?></p>
                    <div class="flex items-center gap-2 mt-0.5">
                        <span class="text-xs text-slate-400"><?= htmlspecialchars($tpl['type_name'] ?? 'Genel') ?></span>
                        <?php if ($tpl['milestone_count'] > 0): ?>
                        <span class="text-xs px-1.5 py-0.5 bg-brand-50 text-brand-600 rounded-full"><?= $tpl['milestone_count'] ?> milestone</span>
                        <?php endif; ?>
                        <span class="text-xs font-medium px-1.5 py-0.5 bg-slate-100 text-slate-600 rounded-full"><?= $tpl['task_count'] ?> görev</span>
                    </div>
                </div>
                <div class="flex gap-1 flex-shrink-0">
                    <button onclick="event.preventDefault();openEditTpl(<?= $tpl['id'] ?>,'<?= addslashes(htmlspecialchars($tpl['name'])) ?>',<?= (int)$tpl['type_id'] ?>,'<?= addslashes(htmlspecialchars($tpl['description'] ?? '')) ?>')"
                        class="p-1.5 text-slate-300 hover:text-brand-500 rounded transition-colors">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </button>
                    <button onclick="event.preventDefault();deleteTpl(<?= $tpl['id'] ?>,'<?= addslashes(htmlspecialchars($tpl['name'])) ?>')"
                        class="p-1.5 text-slate-300 hover:text-red-500 rounded transition-colors">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Sağ: Şablon içeriği -->
    <div class="lg:col-span-2">
        <?php if (!$selectedTpl): ?>
        <div class="text-center py-20 bg-white rounded-xl border border-dashed border-slate-200">
            <svg class="w-12 h-12 text-slate-200 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            <p class="text-slate-400 text-sm">Soldaki listeden bir şablon seçin</p>
        </div>
        <?php else: ?>

        <!-- Şablon başlık -->
        <div class="bg-white rounded-xl border border-slate-200 mb-4">
            <div class="flex items-center justify-between px-5 py-4">
                <div class="flex items-center gap-3">
                    <div class="w-2 h-2 rounded-full" style="background:<?= htmlspecialchars($selectedTpl['type_color'] ?? '#94a3b8') ?>"></div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900"><?= htmlspecialchars($selectedTpl['name']) ?></h3>
                        <?php if ($selectedTpl['description']): ?>
                        <p class="text-xs text-slate-400 mt-0.5"><?= htmlspecialchars($selectedTpl['description']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-xs px-2 py-1 bg-brand-50 text-brand-600 rounded-full font-medium"><?= count($tplMilestones) ?> milestone</span>
                    <span class="text-xs px-2 py-1 bg-slate-100 text-slate-600 rounded-full font-medium"><?= count($tplTasks) ?> görev</span>
                    <button onclick="openAddMilestoneModal()"
                        class="inline-flex items-center gap-1 px-3 py-1.5 bg-slate-100 text-slate-600 text-xs rounded-lg hover:bg-slate-200 transition-colors">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        Milestone
                    </button>
                    <button onclick="openAddTaskModal(null)"
                        class="inline-flex items-center gap-1 px-3 py-1.5 bg-brand-600 text-white text-xs rounded-lg hover:bg-brand-700 transition-colors">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        Görev Ekle
                    </button>
                </div>
            </div>
        </div>

        <!-- Milestone'lar ve görevler -->
        <div class="space-y-3">

            <?php foreach ($tplMilestones as $tplMs):
                $msTasks = $tasksByMilestone[$tplMs['id']] ?? [];
            ?>
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden" id="tpl-ms-<?= $tplMs['id'] ?>">
                <!-- Milestone başlık -->
                <div class="flex items-center gap-3 px-4 py-3 bg-gradient-to-r from-brand-600 to-brand-700">
                    <svg class="w-3.5 h-3.5 text-white/70" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21l1.65-3.8a9 9 0 1 1 3.4 2.9L3 21"/></svg>
                    <span class="font-semibold text-white text-xs flex-1"><?= htmlspecialchars($tplMs['title']) ?></span>
                    <span class="text-xs text-white/60"><?= count($msTasks) ?> görev</span>
                    <button onclick="openAddTaskModal(<?= $tplMs['id'] ?>)" class="p-1 text-white/70 hover:text-white rounded" title="Bu milestone'a görev ekle">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    </button>
                    <button onclick="deleteTplMilestone(<?= $tplMs['id'] ?>, '<?= addslashes(htmlspecialchars($tplMs['title'])) ?>')" class="p-1 text-white/50 hover:text-red-200 rounded" title="Milestone'ı sil">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                </div>
                <!-- Görevler -->
                <div class="divide-y divide-slate-50">
                    <?php if (empty($msTasks)): ?>
                    <p class="text-xs text-slate-300 text-center py-4">Henüz görev yok</p>
                    <?php else: ?>
                    <?php foreach ($msTasks as $i => $tt): ?>
                    <?php include __DIR__ . '/includes/tpl_task_row.php'; ?>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Milestone'a atanmamış görevler -->
            <?php $freeTasks = $tasksByMilestone['none'] ?? []; ?>
            <?php if (!empty($freeTasks)): ?>
            <div class="bg-white rounded-xl border border-dashed border-slate-200 overflow-hidden">
                <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-100">
                    <span class="text-xs font-medium text-slate-400">Milestone'a atanmamış görevler</span>
                </div>
                <div class="divide-y divide-slate-50">
                    <?php foreach ($freeTasks as $i => $tt): ?>
                    <?php include __DIR__ . '/includes/tpl_task_row.php'; ?>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (empty($tplMilestones) && empty($tplTasks)): ?>
            <div class="text-center py-10 bg-white rounded-xl border border-dashed border-slate-200">
                <p class="text-slate-300 text-xs">Milestone veya görev ekleyin</p>
            </div>
            <?php endif; ?>
        </div>

        <?php endif; ?>
    </div>
</div>

<!-- Şablon Modal -->
<div id="createTplModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createTplModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 id="tplModalTitle" class="text-base font-semibold text-slate-900">Yeni Şablon</h3>
                <button onclick="closeModal('createTplModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="tplForm" onsubmit="submitTpl(event)" class="space-y-3">
                <input type="hidden" id="tplId" value="">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Şablon Adı *</label>
                    <input type="text" id="tplName" required class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="ör: SEO Denetim Şablonu">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Açıklama</label>
                    <input type="text" id="tplDesc" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Proje Tipi</label>
                    <select id="tplTypeId" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-brand-500">
                        <option value="">— Genel (tüm tipler) —</option>
                        <?php foreach ($projectTypes as $pt): ?>
                        <option value="<?= $pt['id'] ?>" <?= $filterTypeId == $pt['id'] ? 'selected' : '' ?>><?= htmlspecialchars($pt['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeModal('createTplModal')" class="px-3 py-2 text-xs font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                    <button type="submit" class="px-4 py-2 text-xs font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Milestone Modal -->
<div id="addMilestoneModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('addMilestoneModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-sm p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-semibold text-slate-900">Milestone Ekle</h3>
                <button onclick="closeModal('addMilestoneModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="msForm" onsubmit="submitTplMilestone(event)" class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Milestone Adı *</label>
                    <input type="text" id="msTitle" required class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="ör: 1. Ay, Teknik SEO">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeModal('addMilestoneModal')" class="px-3 py-2 text-xs font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                    <button type="submit" class="px-4 py-2 text-xs font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Ekle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Görev Modal -->
<div id="addTplTaskModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('addTplTaskModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-5">
            <div class="flex items-center justify-between mb-4">
                <h3 id="tplTaskModalTitle" class="text-base font-semibold text-slate-900">Görev Ekle</h3>
                <button onclick="closeModal('addTplTaskModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="tplTaskForm" onsubmit="submitTplTask(event)" class="space-y-3">
                <input type="hidden" id="tplTaskId" value="">
                <input type="hidden" id="tplTaskMsId" value="">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Başlık *</label>
                    <input type="text" id="tplTaskTitle" required class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Açıklama</label>
                    <textarea id="tplTaskDesc" rows="2" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none"></textarea>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Öncelik</label>
                        <select id="tplTaskPriority" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-brand-500">
                            <option value="dusuk">Düşük</option>
                            <option value="normal" selected>Normal</option>
                            <option value="yuksek">Yüksek</option>
                            <option value="kritik">Kritik</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 mb-1">Kategori</label>
                        <select id="tplTaskCategory" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-brand-500">
                            <option value="">— Kategorisiz —</option>
                            <?php foreach ($allCategories as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?><?= $cat['type_name'] ? ' ('.$cat['type_name'].')' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Milestone</label>
                    <select id="tplTaskMilestone" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white focus:outline-none focus:ring-2 focus:ring-brand-500">
                        <option value="">— Milestone'suz —</option>
                        <?php foreach ($tplMilestones as $ms_opt): ?>
                        <option value="<?= $ms_opt['id'] ?>"><?= htmlspecialchars($ms_opt['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeModal('addTplTaskModal')" class="px-3 py-2 text-xs font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                    <button type="submit" class="px-4 py-2 text-xs font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const currentTplId = <?= $selectedTplId ?: 'null' ?>;

// ── Şablon CRUD ──────────────────────────────────────────────────
function openEditTpl(id, name, typeId, desc) {
    document.getElementById('tplModalTitle').textContent = 'Şablonu Düzenle';
    document.getElementById('tplId').value     = id;
    document.getElementById('tplName').value   = name;
    document.getElementById('tplDesc').value   = desc;
    document.getElementById('tplTypeId').value = typeId || '';
    openModal('createTplModal');
}

async function submitTpl(e) {
    e.preventDefault();
    const id   = document.getElementById('tplId').value;
    const data = { name: document.getElementById('tplName').value, description: document.getElementById('tplDesc').value, type_id: document.getElementById('tplTypeId').value || null };
    try {
        if (id) {
            await apiRequest('api/templates.php?id=' + id, 'PUT', data);
            showToast('Şablon güncellendi');
            closeModal('createTplModal');
            setTimeout(() => location.reload(), 300);
        } else {
            const res = await apiRequest('api/templates.php', 'POST', data);
            showToast('Şablon oluşturuldu');
            closeModal('createTplModal');
            setTimeout(() => location.href = 'templates.php?tpl=' + res.id, 300);
        }
    } catch(err) { showToast(err.message, 'error'); }
}

async function deleteTpl(id, name) {
    if (!confirm('"' + name + '" şablonunu silmek istiyor musunuz?')) return;
    try {
        await apiRequest('api/templates.php?id=' + id, 'DELETE');
        showToast('Şablon silindi');
        setTimeout(() => location.href = 'templates.php', 300);
    } catch(err) { showToast(err.message, 'error'); }
}

// ── Milestone CRUD ──────────────────────────────────────────────
function openAddMilestoneModal() {
    document.getElementById('msTitle').value = '';
    openModal('addMilestoneModal');
}

async function submitTplMilestone(e) {
    e.preventDefault();
    try {
        await apiRequest('api/templates.php?milestone=1', 'POST', { template_id: currentTplId, title: document.getElementById('msTitle').value });
        showToast('Milestone eklendi');
        closeModal('addMilestoneModal');
        setTimeout(() => location.reload(), 300);
    } catch(err) { showToast(err.message, 'error'); }
}

async function deleteTplMilestone(id, name) {
    if (!confirm('"' + name + '" milestone\'ını silmek istiyor musunuz?\nGörevler milestone\'suz kalacak.')) return;
    try {
        await apiRequest('api/templates.php?milestone_id=' + id, 'DELETE');
        showToast('Milestone silindi');
        setTimeout(() => location.reload(), 300);
    } catch(err) { showToast(err.message, 'error'); }
}

// ── Görev CRUD ──────────────────────────────────────────────────
function openAddTaskModal(milestoneId) {
    document.getElementById('tplTaskModalTitle').textContent = 'Görev Ekle';
    document.getElementById('tplTaskId').value       = '';
    document.getElementById('tplTaskTitle').value    = '';
    document.getElementById('tplTaskDesc').value     = '';
    document.getElementById('tplTaskPriority').value = 'normal';
    document.getElementById('tplTaskCategory').value = '';
    document.getElementById('tplTaskMilestone').value = milestoneId || '';
    openModal('addTplTaskModal');
}

function editTplTask(id, task) {
    document.getElementById('tplTaskModalTitle').textContent = 'Görevi Düzenle';
    document.getElementById('tplTaskId').value        = id;
    document.getElementById('tplTaskTitle').value     = task.title;
    document.getElementById('tplTaskDesc').value      = task.description || '';
    document.getElementById('tplTaskPriority').value  = task.priority;
    document.getElementById('tplTaskCategory').value  = task.category_id || '';
    document.getElementById('tplTaskMilestone').value = task.template_milestone_id || '';
    openModal('addTplTaskModal');
}

async function submitTplTask(e) {
    e.preventDefault();
    const id = document.getElementById('tplTaskId').value;
    const data = {
        template_id:           currentTplId,
        title:                 document.getElementById('tplTaskTitle').value,
        description:           document.getElementById('tplTaskDesc').value,
        priority:              document.getElementById('tplTaskPriority').value,
        category_id:           document.getElementById('tplTaskCategory').value || null,
        template_milestone_id: document.getElementById('tplTaskMilestone').value || null,
    };
    try {
        if (id) {
            await apiRequest('api/templates.php?task_id=' + id, 'PUT', data);
            showToast('Görev güncellendi');
        } else {
            await apiRequest('api/templates.php?task=1', 'POST', data);
            showToast('Görev eklendi');
        }
        closeModal('addTplTaskModal');
        setTimeout(() => location.reload(), 300);
    } catch(err) { showToast(err.message, 'error'); }
}

async function deleteTplTask(id) {
    if (!confirm('Bu görevi silmek istiyor musunuz?')) return;
    try {
        await apiRequest('api/templates.php?task_id=' + id, 'DELETE');
        document.getElementById('ttask-' + id)?.remove();
        showToast('Görev silindi');
    } catch(err) { showToast(err.message, 'error'); }
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
