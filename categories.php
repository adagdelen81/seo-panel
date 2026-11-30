<?php
$pageTitle = 'Kategoriler';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/header.php';
requireLogin();
$user = currentUser();
$isAdmin = $user['role'] === 'admin';

$categories = $pdo->query("SELECT tc.*, (SELECT COUNT(*) FROM tasks WHERE category_id = tc.id) as task_count FROM task_categories tc ORDER BY tc.name")->fetchAll();

// Alt kategorileri çek
try {
    $subsRaw = $pdo->query("SELECT * FROM task_subcategories ORDER BY category_id ASC, sort_order ASC, name ASC")->fetchAll();
} catch (Exception $e) { $subsRaw = []; }
$subMap = [];
foreach ($subsRaw as $s) $subMap[$s['category_id']][] = $s;
foreach ($categories as &$cat) $cat['subcategories'] = $subMap[$cat['id']] ?? [];
unset($cat);
?>
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="flex items-center justify-between mb-8">
    <div>
        <h2 class="text-2xl font-bold text-slate-900">Kategoriler</h2>
        <p class="text-slate-500 text-sm mt-1"><?= count($categories) ?> kategori listeleniyor</p>
    </div>
    <?php if ($isAdmin): ?>
    <button onclick="openModal('createCatModal')" class="inline-flex items-center gap-2 bg-brand-600 hover:bg-brand-700 text-white font-medium py-2.5 px-4 rounded-lg text-sm transition-colors shadow-sm">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        Yeni Kategori
    </button>
    <?php endif; ?>
</div>

<div class="space-y-3">
    <?php foreach ($categories as $cat): ?>
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden hover:shadow-sm transition-all">
        <!-- Ana Kategori Başlığı -->
        <div class="flex items-center gap-3 px-5 py-4 group">
            <div class="w-3.5 h-3.5 rounded-full flex-shrink-0" style="background: <?= htmlspecialchars($cat['color']) ?>"></div>
            <div class="flex-1">
                <h3 class="font-semibold text-slate-900"><?= htmlspecialchars($cat['name']) ?></h3>
                <p class="text-xs text-slate-400 mt-0.5"><?= $cat['task_count'] ?> görev · <?= count($cat['subcategories']) ?> alt kategori</p>
            </div>
            <?php if ($isAdmin): ?>
            <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                <button onclick="openSubModal(<?= $cat['id'] ?>, '<?= htmlspecialchars(addslashes($cat['name'])) ?>')" class="inline-flex items-center gap-1 text-xs text-brand-600 hover:text-brand-700 font-medium px-2 py-1 rounded hover:bg-brand-50 transition-colors">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Alt Kategori
                </button>
                <button onclick="editCategory(<?= htmlspecialchars(json_encode($cat)) ?>)" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-md hover:bg-brand-50 transition-colors" title="Düzenle">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                </button>
                <button onclick="if(confirm('Bu kategoriyi ve tüm alt kategorilerini silmek istiyor musunuz?')) deleteCategory(<?= $cat['id'] ?>)" class="p-1.5 text-slate-400 hover:text-red-500 rounded-md hover:bg-red-50 transition-colors" title="Sil">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>
            </div>
            <?php endif; ?>
        </div>

        <!-- Alt Kategoriler -->
        <?php if (!empty($cat['subcategories'])): ?>
        <div class="border-t border-slate-100 divide-y divide-slate-50">
            <?php foreach ($cat['subcategories'] as $i => $sub): ?>
            <div class="flex items-center gap-2 pl-8 pr-5 py-2.5 group/sub hover:bg-slate-50/50 transition-colors">
                <!-- Tree çizgisi -->
                <div class="flex items-center gap-1.5 flex-shrink-0 text-slate-300">
                    <?= ($i < count($cat['subcategories']) - 1) ? '├' : '└' ?>
                </div>
                <span class="text-sm text-slate-600 flex-1"><?= htmlspecialchars($sub['name']) ?></span>
                <?php if ($isAdmin): ?>
                <div class="flex items-center gap-1 opacity-0 group-hover/sub:opacity-100 transition-opacity">
                    <button onclick="editSub(<?= htmlspecialchars(json_encode($sub)) ?>)" class="p-1 text-slate-400 hover:text-brand-600 rounded hover:bg-brand-50 transition-colors" title="Düzenle">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </button>
                    <button onclick="if(confirm('Bu alt kategoriyi silmek istiyor musunuz?')) deleteSub(<?= $sub['id'] ?>)" class="p-1 text-slate-400 hover:text-red-500 rounded hover:bg-red-50 transition-colors" title="Sil">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<!-- Yeni Kategori Modal -->
<div id="createCatModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createCatModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-sm p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-base font-semibold text-slate-900">Yeni Kategori</h3>
                <button onclick="closeModal('createCatModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form onsubmit="submitCreateCategory(event)" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Kategori Adı</label>
                    <input type="text" name="name" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: Rakip Analizi">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Renk</label>
                    <div class="flex items-center gap-3">
                        <input type="color" name="color" value="#3b82f6" class="w-10 h-10 rounded-lg border border-slate-300 cursor-pointer p-0.5">
                        <span class="text-xs text-slate-400">Kategoriyi temsil eden bir renk seçin</span>
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-1">
                    <button type="button" onclick="closeModal('createCatModal')" class="px-4 py-2 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Kategori Düzenle Modal -->
<div id="editCatModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editCatModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-sm p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-base font-semibold text-slate-900">Kategori Düzenle</h3>
                <button onclick="closeModal('editCatModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form onsubmit="submitEditCategory(event)" class="space-y-4">
                <input type="hidden" name="id" id="editCatId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Kategori Adı</label>
                    <input type="text" name="name" id="editCatName" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Renk</label>
                    <input type="color" name="color" id="editCatColor" class="w-10 h-10 rounded-lg border border-slate-300 cursor-pointer p-0.5">
                </div>
                <div class="flex justify-end gap-3 pt-1">
                    <button type="button" onclick="closeModal('editCatModal')" class="px-4 py-2 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                    <button type="submit" class="px-4 py-2 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Alt Kategori Ekle Modal -->
<div id="subModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('subModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-sm p-6">
            <div class="flex items-center justify-between mb-5">
                <div>
                    <h3 class="text-base font-semibold text-slate-900" id="subModalTitle">Alt Kategori Ekle</h3>
                    <p class="text-xs text-slate-400 mt-0.5" id="subModalParent"></p>
                </div>
                <button onclick="closeModal('subModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form onsubmit="submitSub(event)" class="space-y-4">
                <input type="hidden" id="subCatId">
                <input type="hidden" id="subEditId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Alt Kategori Adı</label>
                    <input type="text" id="subName" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: Rakip Title Analizi">
                </div>
                <div class="flex justify-end gap-3 pt-1">
                    <button type="button" onclick="closeModal('subModal')" class="px-4 py-2 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">İptal</button>
                    <button type="submit" id="subSubmitBtn" class="px-4 py-2 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700">Ekle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Ana Kategori
async function submitCreateCategory(e) {
    e.preventDefault();
    const f = e.target;
    try {
        await apiRequest('api/categories.php', 'POST', { name: f.name.value, color: f.color.value });
        showToast('Kategori oluşturuldu');
        setTimeout(() => location.reload(), 500);
    } catch (err) { showToast(err.message, 'error'); }
}

function editCategory(cat) {
    document.getElementById('editCatId').value = cat.id;
    document.getElementById('editCatName').value = cat.name;
    document.getElementById('editCatColor').value = cat.color || '#3b82f6';
    openModal('editCatModal');
}

async function submitEditCategory(e) {
    e.preventDefault();
    const id = document.getElementById('editCatId').value;
    const f = e.target;
    try {
        await apiRequest('api/categories.php?id=' + id, 'PUT', { name: f.name.value, color: f.color.value });
        showToast('Kategori güncellendi');
        setTimeout(() => location.reload(), 500);
    } catch (err) { showToast(err.message, 'error'); }
}

async function deleteCategory(id) {
    try {
        await apiRequest('api/categories.php?id=' + id, 'DELETE');
        showToast('Kategori silindi');
        setTimeout(() => location.reload(), 500);
    } catch (err) { showToast(err.message, 'error'); }
}

// Alt Kategori
function openSubModal(catId, catName) {
    document.getElementById('subCatId').value = catId;
    document.getElementById('subEditId').value = '';
    document.getElementById('subName').value = '';
    document.getElementById('subModalTitle').textContent = 'Alt Kategori Ekle';
    document.getElementById('subModalParent').textContent = catName;
    document.getElementById('subSubmitBtn').textContent = 'Ekle';
    openModal('subModal');
    setTimeout(function(){ document.getElementById('subName').focus(); }, 100);
}

function editSub(sub) {
    document.getElementById('subCatId').value = sub.category_id;
    document.getElementById('subEditId').value = sub.id;
    document.getElementById('subName').value = sub.name;
    document.getElementById('subModalTitle').textContent = 'Alt Kategori Düzenle';
    document.getElementById('subModalParent').textContent = '';
    document.getElementById('subSubmitBtn').textContent = 'Kaydet';
    openModal('subModal');
    setTimeout(function(){ document.getElementById('subName').focus(); }, 100);
}

async function submitSub(e) {
    e.preventDefault();
    var catId  = document.getElementById('subCatId').value;
    var editId = document.getElementById('subEditId').value;
    var name   = document.getElementById('subName').value.trim();
    if (!name) return;
    try {
        if (editId) {
            await apiRequest('api/categories.php?sub=1&id=' + editId, 'PUT', { name: name });
            showToast('Alt kategori güncellendi');
        } else {
            await apiRequest('api/categories.php?sub=1', 'POST', { category_id: parseInt(catId), name: name });
            showToast('Alt kategori eklendi');
        }
        setTimeout(() => location.reload(), 400);
    } catch (err) { showToast(err.message, 'error'); }
}

async function deleteSub(id) {
    try {
        await apiRequest('api/categories.php?sub=1&id=' + id, 'DELETE');
        showToast('Alt kategori silindi');
        setTimeout(() => location.reload(), 400);
    } catch (err) { showToast(err.message, 'error'); }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
