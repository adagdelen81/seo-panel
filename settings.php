<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/header.php';
requireLogin();

$user = currentUser();
if ($user['role'] !== 'admin') {
    header('Location: dashboard.php');
    exit;
}

$pageTitle = 'Ayarlar';
$statuses   = $pdo->query("SELECT * FROM task_statuses ORDER BY sort_order ASC")->fetchAll();
$priorities = $pdo->query("SELECT * FROM task_priorities ORDER BY sort_order ASC")->fetchAll();

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>


    <div class="mb-6">
        <h1 class="text-2xl font-bold text-slate-900">Ayarlar</h1>
        <p class="text-sm text-slate-500 mt-1">Görev durumları, öncelikler ve optimizasyon kategorilerini yönet</p>
    </div>

    <!-- GÖREV DURUMLARI -->
    <div class="bg-white rounded-2xl border border-slate-200 mb-6 overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
            <div>
                <h2 class="text-base font-semibold text-slate-800">Görev Durumları</h2>
                <p class="text-xs text-slate-400 mt-0.5">Sıralamak için satırları sürükleyin</p>
            </div>
            <button onclick="openModal('addStatusModal')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Ekle
            </button>
        </div>
        <div id="statusList" class="divide-y divide-slate-50">
            <?php foreach ($statuses as $s): ?>
            <div class="flex items-center gap-4 px-6 py-3 hover:bg-slate-50 transition-colors status-row" data-id="<?= $s['id'] ?>">
                <div class="cursor-grab text-slate-300 hover:text-slate-400">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="7" r="1.5"/><circle cx="15" cy="7" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="17" r="1.5"/><circle cx="15" cy="17" r="1.5"/></svg>
                </div>
                <!-- Önizleme pill -->
                <span class="inline-flex items-center gap-1.5 text-xs font-medium rounded-full px-2.5 py-1 flex-shrink-0" style="background:<?= htmlspecialchars($s['bg_color']) ?>;color:<?= htmlspecialchars($s['color']) ?>">
                    <span class="w-1.5 h-1.5 rounded-full flex-shrink-0" style="background:<?= htmlspecialchars($s['dot_color']) ?>"></span>
                    <?= htmlspecialchars($s['label']) ?>
                </span>
                <div class="flex-1 min-w-0">
                    <p class="text-xs text-slate-400">değer: <code class="bg-slate-100 px-1 rounded"><?= htmlspecialchars($s['value']) ?></code>
                    <?= $s['is_done'] ? '<span class="ml-2 text-emerald-600 font-medium">✓ Tamamlandı sayılır</span>' : '' ?></p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-xs <?= $s['is_active'] ? 'text-emerald-600' : 'text-slate-400' ?>"><?= $s['is_active'] ? 'Aktif' : 'Pasif' ?></span>
                    <button onclick="editStatus(<?= htmlspecialchars(json_encode($s)) ?>)" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-lg hover:bg-brand-50 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </button>
                    <button onclick="deleteItem('statuses', <?= $s['id'] ?>)" class="p-1.5 text-slate-400 hover:text-red-500 rounded-lg hover:bg-red-50 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ÖNCELİKLER -->
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
            <div>
                <h2 class="text-base font-semibold text-slate-800">Görev Öncelikleri</h2>
                <p class="text-xs text-slate-400 mt-0.5">Sıralamak için satırları sürükleyin</p>
            </div>
            <button onclick="openModal('addPriorityModal')" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Ekle
            </button>
        </div>
        <div id="priorityList" class="divide-y divide-slate-50">
            <?php foreach ($priorities as $p): ?>
            <div class="flex items-center gap-4 px-6 py-3 hover:bg-slate-50 transition-colors priority-row" data-id="<?= $p['id'] ?>">
                <div class="cursor-grab text-slate-300 hover:text-slate-400">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="7" r="1.5"/><circle cx="15" cy="7" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="17" r="1.5"/><circle cx="15" cy="17" r="1.5"/></svg>
                </div>
                <span class="inline-flex items-center text-xs font-medium rounded-full px-2.5 py-1 flex-shrink-0" style="background:<?= htmlspecialchars($p['bg_color']) ?>;color:<?= htmlspecialchars($p['color']) ?>">
                    <?= htmlspecialchars($p['label']) ?>
                </span>
                <div class="flex-1 min-w-0">
                    <p class="text-xs text-slate-400">değer: <code class="bg-slate-100 px-1 rounded"><?= htmlspecialchars($p['value']) ?></code></p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-xs <?= $p['is_active'] ? 'text-emerald-600' : 'text-slate-400' ?>"><?= $p['is_active'] ? 'Aktif' : 'Pasif' ?></span>
                    <button onclick="editPriority(<?= htmlspecialchars(json_encode($p)) ?>)" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-lg hover:bg-brand-50 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </button>
                    <button onclick="deleteItem('priorities', <?= $p['id'] ?>)" class="p-1.5 text-slate-400 hover:text-red-500 rounded-lg hover:bg-red-50 transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>



<!-- Durum Ekle Modal -->
<div id="addStatusModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4 p-6">
        <h3 class="text-base font-semibold text-slate-800 mb-4">Durum Ekle</h3>
        <?= statusForm('add') ?>
        <div class="flex justify-end gap-3 mt-5">
            <button onclick="closeModal('addStatusModal')" class="px-4 py-2 text-sm text-slate-600 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
            <button onclick="saveStatus('add')" class="px-4 py-2 text-sm text-white bg-brand-600 rounded-lg hover:bg-brand-700">Kaydet</button>
        </div>
    </div>
</div>

<!-- Durum Düzenle Modal -->
<div id="editStatusModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4 p-6">
        <h3 class="text-base font-semibold text-slate-800 mb-4">Durumu Düzenle</h3>
        <input type="hidden" id="editStatusId">
        <?= statusForm('edit') ?>
        <div class="flex justify-end gap-3 mt-5">
            <button onclick="closeModal('editStatusModal')" class="px-4 py-2 text-sm text-slate-600 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
            <button onclick="saveStatus('edit')" class="px-4 py-2 text-sm text-white bg-brand-600 rounded-lg hover:bg-brand-700">Güncelle</button>
        </div>
    </div>
</div>

<!-- Öncelik Ekle Modal -->
<div id="addPriorityModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4 p-6">
        <h3 class="text-base font-semibold text-slate-800 mb-4">Öncelik Ekle</h3>
        <?= priorityForm('add') ?>
        <div class="flex justify-end gap-3 mt-5">
            <button onclick="closeModal('addPriorityModal')" class="px-4 py-2 text-sm text-slate-600 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
            <button onclick="savePriority('add')" class="px-4 py-2 text-sm text-white bg-brand-600 rounded-lg hover:bg-brand-700">Kaydet</button>
        </div>
    </div>
</div>

<!-- Öncelik Düzenle Modal -->
<div id="editPriorityModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/40">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md mx-4 p-6">
        <h3 class="text-base font-semibold text-slate-800 mb-4">Önceliği Düzenle</h3>
        <input type="hidden" id="editPriorityId">
        <?= priorityForm('edit') ?>
        <div class="flex justify-end gap-3 mt-5">
            <button onclick="closeModal('editPriorityModal')" class="px-4 py-2 text-sm text-slate-600 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
            <button onclick="savePriority('edit')" class="px-4 py-2 text-sm text-white bg-brand-600 rounded-lg hover:bg-brand-700">Güncelle</button>
        </div>
    </div>
</div>

<?php
function statusForm($prefix) {
    $p = $prefix === 'edit' ? 'edit' : 'add';
    return <<<HTML
    <div class="space-y-3">
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Değer (slug) <span class="text-red-500">*</span></label>
                <input type="text" id="{$p}StatusValue" placeholder="ör: beklemede" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-500" <?= $p==='edit' ? 'readonly class="bg-slate-50"' : '' ?>>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Etiket <span class="text-red-500">*</span></label>
                <input type="text" id="{$p}StatusLabel" placeholder="ör: Beklemede" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-500">
            </div>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Metin Rengi</label>
                <div class="flex items-center gap-2">
                    <input type="color" id="{$p}StatusColor" value="#475569" class="w-10 h-9 rounded border border-slate-300 cursor-pointer p-0.5">
                    <input type="text" id="{$p}StatusColorHex" value="#475569" class="flex-1 px-2 py-2 text-xs border border-slate-300 rounded-lg" oninput="syncColor(this, '{$p}StatusColor')">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Arka Plan</label>
                <div class="flex items-center gap-2">
                    <input type="color" id="{$p}StatusBg" value="#f1f5f9" class="w-10 h-9 rounded border border-slate-300 cursor-pointer p-0.5">
                    <input type="text" id="{$p}StatusBgHex" value="#f1f5f9" class="flex-1 px-2 py-2 text-xs border border-slate-300 rounded-lg" oninput="syncColor(this, '{$p}StatusBg')">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Nokta Rengi</label>
                <div class="flex items-center gap-2">
                    <input type="color" id="{$p}StatusDot" value="#94a3b8" class="w-10 h-9 rounded border border-slate-300 cursor-pointer p-0.5">
                    <input type="text" id="{$p}StatusDotHex" value="#94a3b8" class="flex-1 px-2 py-2 text-xs border border-slate-300 rounded-lg" oninput="syncColor(this, '{$p}StatusDot')">
                </div>
            </div>
        </div>
        <div class="flex items-center gap-4">
            <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
                <input type="checkbox" id="{$p}StatusIsDone" class="rounded">
                Tamamlandı sayılır
            </label>
            <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
                <input type="checkbox" id="{$p}StatusActive" checked class="rounded">
                Aktif
            </label>
        </div>
        <!-- Canlı önizleme -->
        <div class="pt-2 border-t border-slate-100">
            <p class="text-xs text-slate-400 mb-2">Önizleme</p>
            <span id="{$p}StatusPreview" class="inline-flex items-center gap-1.5 text-xs font-medium rounded-full px-2.5 py-1">
                <span id="{$p}StatusDotPreview" class="w-1.5 h-1.5 rounded-full"></span>
                <span id="{$p}StatusLabelPreview">Durum</span>
            </span>
        </div>
    </div>
HTML;
}

function priorityForm($prefix) {
    $p = $prefix === 'edit' ? 'edit' : 'add';
    return <<<HTML
    <div class="space-y-3">
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Değer (slug) <span class="text-red-500">*</span></label>
                <input type="text" id="{$p}PriorityValue" placeholder="ör: acil" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-500" <?= $p==='edit' ? 'readonly' : '' ?>>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Etiket <span class="text-red-500">*</span></label>
                <input type="text" id="{$p}PriorityLabel" placeholder="ör: Acil" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-500">
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Metin Rengi</label>
                <div class="flex items-center gap-2">
                    <input type="color" id="{$p}PriorityColor" value="#475569" class="w-10 h-9 rounded border border-slate-300 cursor-pointer p-0.5">
                    <input type="text" id="{$p}PriorityColorHex" value="#475569" class="flex-1 px-2 py-2 text-xs border border-slate-300 rounded-lg" oninput="syncColor(this, '{$p}PriorityColor')">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Arka Plan</label>
                <div class="flex items-center gap-2">
                    <input type="color" id="{$p}PriorityBg" value="#f8fafc" class="w-10 h-9 rounded border border-slate-300 cursor-pointer p-0.5">
                    <input type="text" id="{$p}PriorityBgHex" value="#f8fafc" class="flex-1 px-2 py-2 text-xs border border-slate-300 rounded-lg" oninput="syncColor(this, '{$p}PriorityBg')">
                </div>
            </div>
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
            <input type="checkbox" id="{$p}PriorityActive" checked class="rounded">
            Aktif
        </label>
        <div class="pt-2 border-t border-slate-100">
            <p class="text-xs text-slate-400 mb-2">Önizleme</p>
            <span id="{$p}PriorityPreview" class="inline-flex items-center text-xs font-medium rounded-full px-2.5 py-1">
                <span id="{$p}PriorityLabelPreview">Öncelik</span>
            </span>
        </div>
    </div>
HTML;
}
?>

<script>
function openModal(id) { document.getElementById(id).classList.remove('hidden'); }
function closeModal(id) { document.getElementById(id).classList.add('hidden'); }

// Renk senkronizasyonu
function syncColor(hexInput, colorId) {
    const val = hexInput.value;
    if (/^#[0-9a-fA-F]{6}$/.test(val)) {
        document.getElementById(colorId).value = val;
        updatePreview(colorId);
    }
}

document.querySelectorAll('input[type="color"]').forEach(function(inp) {
    inp.addEventListener('input', function() {
        const hexId = inp.id + 'Hex';
        const hexEl = document.getElementById(hexId);
        if (hexEl) hexEl.value = inp.value;
        updatePreview(inp.id);
    });
});

function updatePreview(colorId) {
    const prefix = colorId.startsWith('edit') ? 'edit' : 'add';
    if (colorId.includes('Status')) {
        const color = document.getElementById(prefix + 'StatusColor').value;
        const bg    = document.getElementById(prefix + 'StatusBg').value;
        const dot   = document.getElementById(prefix + 'StatusDot').value;
        const label = document.getElementById(prefix + 'StatusLabel').value || 'Durum';
        const prev  = document.getElementById(prefix + 'StatusPreview');
        if (prev) { prev.style.background = bg; prev.style.color = color; }
        const dotEl = document.getElementById(prefix + 'StatusDotPreview');
        if (dotEl) dotEl.style.background = dot;
        const lblEl = document.getElementById(prefix + 'StatusLabelPreview');
        if (lblEl) lblEl.textContent = label;
    } else {
        const color = document.getElementById(prefix + 'PriorityColor').value;
        const bg    = document.getElementById(prefix + 'PriorityBg').value;
        const label = document.getElementById(prefix + 'PriorityLabel').value || 'Öncelik';
        const prev  = document.getElementById(prefix + 'PriorityPreview');
        if (prev) { prev.style.background = bg; prev.style.color = color; }
        const lblEl = document.getElementById(prefix + 'PriorityLabelPreview');
        if (lblEl) lblEl.textContent = label;
    }
}

// Label değişince önizleme güncelle
['add','edit'].forEach(function(p) {
    ['StatusLabel','PriorityLabel'].forEach(function(f) {
        const el = document.getElementById(p + f);
        if (el) el.addEventListener('input', function() {
            updatePreview(p + (f.includes('Status') ? 'StatusColor' : 'PriorityColor'));
        });
    });
});

// DURUM
function editStatus(s) {
    document.getElementById('editStatusId').value = s.id;
    document.getElementById('editStatusValue').value = s.value;
    document.getElementById('editStatusLabel').value = s.label;
    document.getElementById('editStatusColor').value = s.color;
    document.getElementById('editStatusColorHex').value = s.color;
    document.getElementById('editStatusBg').value = s.bg_color;
    document.getElementById('editStatusBgHex').value = s.bg_color;
    document.getElementById('editStatusDot').value = s.dot_color;
    document.getElementById('editStatusDotHex').value = s.dot_color;
    document.getElementById('editStatusIsDone').checked = !!s.is_done;
    document.getElementById('editStatusActive').checked = !!s.is_active;
    // Önizleme
    const prev = document.getElementById('editStatusPreview');
    prev.style.background = s.bg_color; prev.style.color = s.color;
    document.getElementById('editStatusDotPreview').style.background = s.dot_color;
    document.getElementById('editStatusLabelPreview').textContent = s.label;
    openModal('editStatusModal');
}

async function saveStatus(mode) {
    const p = mode === 'edit' ? 'edit' : 'add';
    const data = {
        value:     document.getElementById(p + 'StatusValue').value.trim(),
        label:     document.getElementById(p + 'StatusLabel').value.trim(),
        color:     document.getElementById(p + 'StatusColor').value,
        bg_color:  document.getElementById(p + 'StatusBg').value,
        dot_color: document.getElementById(p + 'StatusDot').value,
        is_done:   document.getElementById(p + 'StatusIsDone').checked,
        is_active: document.getElementById(p + 'StatusActive').checked,
    };
    if (!data.value || !data.label) { alert('Değer ve etiket zorunludur'); return; }

    const id  = mode === 'edit' ? document.getElementById('editStatusId').value : null;
    const url = 'api/settings.php?type=statuses' + (id ? '&id=' + id : '');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const res = await fetch(url, { method: id ? 'PUT' : 'POST', headers: {'Content-Type':'application/json', 'X-CSRF-Token': csrf}, body: JSON.stringify(data) });
    const d   = await res.json();
    if (d.success || d.id) { location.reload(); } else { alert(d.error || 'Hata'); }
}

// ÖNCELİK
function editPriority(p) {
    document.getElementById('editPriorityId').value = p.id;
    document.getElementById('editPriorityValue').value = p.value;
    document.getElementById('editPriorityLabel').value = p.label;
    document.getElementById('editPriorityColor').value = p.color;
    document.getElementById('editPriorityColorHex').value = p.color;
    document.getElementById('editPriorityBg').value = p.bg_color;
    document.getElementById('editPriorityBgHex').value = p.bg_color;
    document.getElementById('editPriorityActive').checked = !!p.is_active;
    const prev = document.getElementById('editPriorityPreview');
    prev.style.background = p.bg_color; prev.style.color = p.color;
    document.getElementById('editPriorityLabelPreview').textContent = p.label;
    openModal('editPriorityModal');
}

async function savePriority(mode) {
    const p = mode === 'edit' ? 'edit' : 'add';
    const data = {
        value:     document.getElementById(p + 'PriorityValue').value.trim(),
        label:     document.getElementById(p + 'PriorityLabel').value.trim(),
        color:     document.getElementById(p + 'PriorityColor').value,
        bg_color:  document.getElementById(p + 'PriorityBg').value,
        is_active: document.getElementById(p + 'PriorityActive').checked,
    };
    if (!data.value || !data.label) { alert('Değer ve etiket zorunludur'); return; }

    const id  = mode === 'edit' ? document.getElementById('editPriorityId').value : null;
    const url = 'api/settings.php?type=priorities' + (id ? '&id=' + id : '');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const res = await fetch(url, { method: id ? 'PUT' : 'POST', headers: {'Content-Type':'application/json', 'X-CSRF-Token': csrf}, body: JSON.stringify(data) });
    const d   = await res.json();
    if (d.success || d.id) { location.reload(); } else { alert(d.error || 'Hata'); }
}

async function deleteItem(type, id) {
    if (!confirm('Silmek istediğinize emin misiniz?')) return;
    const csrfD = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const res = await fetch('api/settings.php?type=' + type + '&id=' + id, { method: 'DELETE', headers: {'X-CSRF-Token': csrfD} });
    const d   = await res.json();
    if (d.success) { location.reload(); } else { alert(d.error || 'Hata'); }
}

// Sürükle-bırak sıralama
function initDrag(listId, rowClass, type) {
    const list = document.getElementById(listId);
    if (!list || typeof Sortable === 'undefined') return;
    Sortable.create(list, {
        animation: 150,
        handle: '.cursor-grab',
        draggable: '.' + rowClass,
        onEnd: async function() {
            const rows = list.querySelectorAll('.' + rowClass + '[data-id]');
            for (let i = 0; i < rows.length; i++) {
                await fetch('api/settings.php?type=' + type + '&id=' + rows[i].dataset.id, {
                    method: 'PUT',
                    headers: {'Content-Type':'application/json'},
                    headers: {'Content-Type':'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''},
                    body: JSON.stringify({ sort_order: i + 1 })
                });
            }
        }
    });
}
initDrag('statusList', 'status-row', 'statuses');
initDrag('priorityList', 'priority-row', 'priorities');

</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
