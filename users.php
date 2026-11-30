<?php
$pageTitle = 'Kullanıcılar';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/header.php';
requireAdmin();
$user = currentUser();

// Firmalar ve üyeleri
$companies = $pdo->query("SELECT * FROM companies ORDER BY name")->fetchAll();
$companyMap = [];
foreach ($companies as $c) $companyMap[$c['id']] = $c;

// Tüm kullanıcılar
$allUsers = $pdo->query("SELECT u.*, c.name as company_name FROM users u LEFT JOIN companies c ON u.company_id = c.id ORDER BY u.created_at DESC")->fetchAll();

// SEO ekibi (admin + staff)
$seoTeam = array_filter($allUsers, fn($u) => in_array($u['role'], ['admin', 'staff']));

// Firma kullanıcıları, firmaya göre grupla
$companyUsers = [];
foreach ($allUsers as $u) {
    if (in_array($u['role'], ['company_owner', 'company_member'])) {
        $cid = $u['company_id'] ?? 0;
        $companyUsers[$cid][] = $u;
    }
}

$roleBadges = [
    'admin'          => 'bg-purple-100 text-purple-700',
    'staff'          => 'bg-green-100 text-green-700',
    'company_owner'  => 'bg-blue-100 text-blue-700',
    'company_member' => 'bg-sky-100 text-sky-700',
];
$roleLabels = [
    'admin'          => 'Yönetici',
    'staff'          => 'SEO Personeli',
    'company_owner'  => 'Firma Yetkilisi',
    'company_member' => 'Firma Personeli',
];
?>
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="flex items-center justify-between mb-8">
    <div>
        <h2 class="text-2xl font-bold text-slate-900">Kullanıcılar</h2>
        <p class="text-slate-500 text-sm mt-1"><?= count($allUsers) ?> kullanıcı · <?= count($companies) ?> firma</p>
    </div>
    <div class="flex items-center gap-2">
        <button onclick="openModal('createCompanyModal')" class="inline-flex items-center gap-2 bg-white border border-slate-200 hover:border-brand-300 text-slate-700 font-medium py-2.5 px-4 rounded-lg text-sm transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
            Yeni Firma
        </button>
        <button onclick="openCreateUserModal()" class="inline-flex items-center gap-2 bg-brand-600 hover:bg-brand-700 text-white font-medium py-2.5 px-4 rounded-lg text-sm transition-colors shadow-sm">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Yeni Kullanıcı
        </button>
    </div>
</div>

<!-- SEO EKİBİ -->
<div class="mb-8">
    <div class="flex items-center gap-2 mb-3">
        <div class="w-3 h-3 rounded-full bg-purple-500"></div>
        <h3 class="font-semibold text-slate-800 text-sm uppercase tracking-wider">SEO Ekibi</h3>
        <span class="text-xs text-slate-400 bg-slate-100 px-2 py-0.5 rounded-full"><?= count($seoTeam) ?> kişi</span>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <table class="w-full">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-100">
                    <th class="text-left text-xs font-semibold text-slate-500 uppercase tracking-wider px-5 py-3">Kullanıcı</th>
                    <th class="text-left text-xs font-semibold text-slate-500 uppercase tracking-wider px-5 py-3">Rol</th>
                    <th class="text-left text-xs font-semibold text-slate-500 uppercase tracking-wider px-5 py-3">Kayıt</th>
                    <th class="text-right text-xs font-semibold text-slate-500 uppercase tracking-wider px-5 py-3">İşlem</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($seoTeam as $u): ?>
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="px-5 py-3.5">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-full bg-purple-100 flex items-center justify-center text-purple-700 text-sm font-semibold flex-shrink-0">
                                <?= mb_strtoupper(mb_substr($u['name'], 0, 1)) ?>
                            </div>
                            <div>
                                <p class="font-medium text-slate-900 text-sm"><?= htmlspecialchars($u['name']) ?></p>
                                <p class="text-xs text-slate-400"><?= htmlspecialchars($u['email']) ?></p>
                            </div>
                        </div>
                    </td>
                    <td class="px-5 py-3.5">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $roleBadges[$u['role']] ?? '' ?>">
                            <?= $roleLabels[$u['role']] ?? $u['role'] ?>
                        </span>
                    </td>
                    <td class="px-5 py-3.5 text-sm text-slate-500"><?= date('d.m.Y', strtotime($u['created_at'])) ?></td>
                    <td class="px-5 py-3.5 text-right">
                        <?php if ($u['id'] != $user['id']): ?>
                        <div class="flex items-center justify-end gap-1">
                            <button onclick="openEditUserModal(<?= htmlspecialchars(json_encode($u)) ?>)" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-md hover:bg-brand-50 transition-colors" title="Düzenle">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </button>
                            <button onclick="if(confirm('Kullanıcıyı silmek istediğinize emin misiniz?')) deleteUser(<?= $u['id'] ?>)" class="p-1.5 text-slate-400 hover:text-red-500 rounded-md hover:bg-red-50 transition-colors" title="Sil">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </div>
                        <?php else: ?>
                        <span class="text-xs text-slate-400">Siz</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- FİRMALAR -->
<div class="mb-4 flex items-center gap-2">
    <div class="w-3 h-3 rounded-full bg-blue-500"></div>
    <h3 class="font-semibold text-slate-800 text-sm uppercase tracking-wider">Firmalar</h3>
    <span class="text-xs text-slate-400 bg-slate-100 px-2 py-0.5 rounded-full"><?= count($companies) ?> firma</span>
</div>

<?php if (empty($companies)): ?>
<div class="bg-white rounded-xl border border-slate-200 p-12 text-center">
    <svg class="w-12 h-12 text-slate-200 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
    <p class="text-slate-400 text-sm">Henüz firma eklenmemiş</p>
</div>
<?php endif; ?>

<?php foreach ($companies as $company):
    $members = $companyUsers[$company['id']] ?? [];
    $owners  = array_filter($members, fn($m) => $m['role'] === 'company_owner');
    $staff   = array_filter($members, fn($m) => $m['role'] === 'company_member');
?>
<div class="bg-white rounded-xl border border-slate-200 overflow-hidden mb-4">
    <!-- Firma başlığı -->
    <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100 bg-slate-50/60">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg bg-blue-100 flex items-center justify-center flex-shrink-0">
                <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
            </div>
            <div>
                <h4 class="font-semibold text-slate-900"><?= htmlspecialchars($company['name']) ?></h4>
                <div class="flex items-center gap-3 mt-0.5">
                    <?php if ($company['website']): ?>
                    <a href="<?= htmlspecialchars($company['website']) ?>" target="_blank" class="text-xs text-brand-600 hover:underline"><?= htmlspecialchars(preg_replace('#^https?://#', '', rtrim($company['website'], '/'))) ?></a>
                    <?php endif; ?>
                    <?php if ($company['phone']): ?>
                    <span class="text-xs text-slate-400"><?= htmlspecialchars($company['phone']) ?></span>
                    <?php endif; ?>
                    <span class="text-xs text-slate-400"><?= count($members) ?> kullanıcı</span>
                </div>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <button onclick="openCreateUserModal(<?= $company['id'] ?>)" class="inline-flex items-center gap-1.5 text-xs font-medium text-brand-600 hover:text-brand-700 px-3 py-1.5 rounded-lg hover:bg-brand-50 border border-brand-200 transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Kullanıcı Ekle
            </button>
            <button onclick="openEditCompanyModal(<?= htmlspecialchars(json_encode($company)) ?>)" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-md hover:bg-brand-50 transition-colors" title="Düzenle">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </button>
            <button onclick="if(confirm('Bu firmayı ve tüm kullanıcılarını silmek istediğinize emin misiniz?')) deleteCompany(<?= $company['id'] ?>)" class="p-1.5 text-slate-400 hover:text-red-500 rounded-md hover:bg-red-50 transition-colors" title="Sil">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            </button>
        </div>
    </div>

    <!-- Firma kullanıcıları -->
    <?php if (empty($members)): ?>
    <div class="px-5 py-6 text-center">
        <p class="text-sm text-slate-400">Bu firmada henüz kullanıcı yok</p>
    </div>
    <?php else: ?>
    <table class="w-full">
        <tbody class="divide-y divide-slate-100">
            <?php foreach ($members as $m): ?>
            <tr class="hover:bg-slate-50 transition-colors">
                <td class="px-5 py-3.5 w-8">
                    <div class="w-7 h-7 rounded-full <?= $m['role'] === 'company_owner' ? 'bg-blue-100' : 'bg-sky-100' ?> flex items-center justify-center text-xs font-semibold <?= $m['role'] === 'company_owner' ? 'text-blue-700' : 'text-sky-700' ?> flex-shrink-0">
                        <?= mb_strtoupper(mb_substr($m['name'], 0, 1)) ?>
                    </div>
                </td>
                <td class="px-3 py-3.5">
                    <p class="font-medium text-slate-900 text-sm"><?= htmlspecialchars($m['name']) ?></p>
                    <p class="text-xs text-slate-400"><?= htmlspecialchars($m['email']) ?></p>
                </td>
                <td class="px-3 py-3.5">
                    <?php if ($m['title']): ?>
                    <span class="text-xs text-slate-600 bg-slate-100 px-2 py-0.5 rounded-full"><?= htmlspecialchars($m['title']) ?></span>
                    <?php endif; ?>
                </td>
                <td class="px-3 py-3.5">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $roleBadges[$m['role']] ?? '' ?>">
                        <?= $roleLabels[$m['role']] ?? $m['role'] ?>
                    </span>
                </td>
                <td class="px-5 py-3.5 text-right">
                    <div class="flex items-center justify-end gap-1">
                        <button onclick="openEditUserModal(<?= htmlspecialchars(json_encode($m)) ?>)" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-md hover:bg-brand-50 transition-colors" title="Düzenle">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        </button>
                        <button onclick="if(confirm('Bu kullanıcıyı silmek istediğinize emin misiniz?')) deleteUser(<?= $m['id'] ?>)" class="p-1.5 text-slate-400 hover:text-red-500 rounded-md hover:bg-red-50 transition-colors" title="Sil">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<!-- CREATE COMPANY MODAL -->
<div id="createCompanyModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createCompanyModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Yeni Firma</h3>
                <button onclick="closeModal('createCompanyModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form onsubmit="submitCreateCompany(event)" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Firma Adı *</label>
                    <input type="text" name="name" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Firma adını girin">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Web Sitesi</label>
                    <input type="url" name="website" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="https://example.com">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">E-posta</label>
                    <input type="email" name="email" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="info@firma.com">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Telefon</label>
                    <input type="text" name="phone" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="0212 000 00 00">
                </div>
                <hr class="border-slate-100">
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Fatura Bilgileri</p>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Vergi No / TC Kimlik No</label>
                    <input type="text" name="tax_number" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="0000000000">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Fatura Adresi</label>
                    <textarea name="billing_address" rows="2" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none" placeholder="Mahalle, Sokak, No..."></textarea>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">İlçe / Semt</label>
                        <input type="text" name="billing_district" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Kadıköy">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">İl</label>
                        <input type="text" name="billing_city" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="İstanbul">
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('createCompanyModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- EDIT COMPANY MODAL -->
<div id="editCompanyModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editCompanyModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Firmayı Düzenle</h3>
                <button onclick="closeModal('editCompanyModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form onsubmit="submitEditCompany(event)" class="space-y-4">
                <input type="hidden" id="editCompanyId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Firma Adı *</label>
                    <input type="text" id="editCompanyName" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Web Sitesi</label>
                    <input type="url" id="editCompanyWebsite" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Telefon</label>
                    <input type="text" id="editCompanyPhone" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">E-posta</label>
                    <input type="email" id="editCompanyEmail" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <hr class="border-slate-100">
                <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Fatura Bilgileri</p>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Vergi No / TC Kimlik No</label>
                    <input type="text" id="editCompanyTaxNumber" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Fatura Adresi</label>
                    <textarea id="editCompanyBillingAddress" rows="2" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none"></textarea>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">İlçe / Semt</label>
                        <input type="text" id="editCompanyBillingDistrict" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">İl</label>
                        <input type="text" id="editCompanyBillingCity" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editCompanyModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- CREATE USER MODAL -->
<div id="createUserModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createUserModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900" id="createUserModalTitle">Yeni Kullanıcı</h3>
                <button onclick="closeModal('createUserModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form onsubmit="submitCreateUser(event)" class="space-y-4">
                <input type="hidden" id="createUserCompanyId">
                <div class="grid grid-cols-2 gap-4">
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ad Soyad *</label>
                        <input type="text" name="name" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">E-posta *</label>
                        <input type="email" name="email" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Şifre *</label>
                        <input type="password" name="password" required minlength="6" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Rol *</label>
                        <select name="role" id="createUserRole" onchange="toggleCreateUserFields()" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="company_owner">Firma Yetkilisi</option>
                            <option value="company_member">Firma Personeli</option>
                            <option value="staff">SEO Personeli</option>
                            <option value="admin">Yönetici</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ünvan / Pozisyon</label>
                        <input type="text" name="title" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: Yazılımcı">
                    </div>
                    <div class="col-span-2" id="createUserCompanyField">
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Firma</label>
                        <select name="company_id_select" id="createUserCompanySelect" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Firma seçin</option>
                            <?php foreach ($companies as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('createUserModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- EDIT USER MODAL -->
<div id="editUserModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editUserModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Kullanıcıyı Düzenle</h3>
                <button onclick="closeModal('editUserModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form onsubmit="submitEditUser(event)" class="space-y-4">
                <input type="hidden" id="editUserId">
                <div class="bg-slate-50 rounded-lg px-4 py-2.5 mb-2">
                    <p class="text-sm font-medium text-slate-900" id="editUserName"></p>
                    <p class="text-xs text-slate-500" id="editUserEmail"></p>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Rol</label>
                        <select id="editUserRole" onchange="toggleEditUserFields()" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="company_owner">Firma Yetkilisi</option>
                            <option value="company_member">Firma Personeli</option>
                            <option value="staff">SEO Personeli</option>
                            <option value="admin">Yönetici</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ünvan</label>
                        <input type="text" id="editUserTitle" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Yazılımcı">
                    </div>
                    <div class="col-span-2" id="editUserCompanyField">
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Firma</label>
                        <select id="editUserCompanySelect" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Firma seçin</option>
                            <?php foreach ($companies as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Yeni Şifre <span class="text-xs text-slate-400">(değiştirmek istemiyorsanız boş bırakın)</span></label>
                    <input type="password" id="editUserPassword" minlength="6" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editUserModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const companies = <?= json_encode(array_values($companies)) ?>;

// --- Company Modals ---
async function submitCreateCompany(e) {
    e.preventDefault();
    const f = e.target;
    try {
        await apiRequest('api/users.php', 'POST', {
            action: 'create_company',
            name:            f.name.value,
            website:         f.website.value,
            email:           f.email.value,
            phone:           f.phone.value,
            tax_number:      f.tax_number.value,
            billing_address: f.billing_address.value,
            billing_district:f.billing_district.value,
            billing_city:    f.billing_city.value,
        });
        showToast('Firma oluşturuldu');
        setTimeout(() => location.reload(), 500);
    } catch (err) { showToast(err.message, 'error'); }
}

function openEditCompanyModal(company) {
    document.getElementById('editCompanyId').value              = company.id;
    document.getElementById('editCompanyName').value            = company.name;
    document.getElementById('editCompanyWebsite').value         = company.website || '';
    document.getElementById('editCompanyEmail').value           = company.email || '';
    document.getElementById('editCompanyPhone').value           = company.phone || '';
    document.getElementById('editCompanyTaxNumber').value       = company.tax_number || '';
    document.getElementById('editCompanyBillingAddress').value  = company.billing_address || '';
    document.getElementById('editCompanyBillingDistrict').value = company.billing_district || '';
    document.getElementById('editCompanyBillingCity').value     = company.billing_city || '';
    openModal('editCompanyModal');
}

async function submitEditCompany(e) {
    e.preventDefault();
    const id = document.getElementById('editCompanyId').value;
    try {
        await apiRequest('api/users.php', 'POST', {
            action:          'update_company', id,
            name:            document.getElementById('editCompanyName').value,
            website:         document.getElementById('editCompanyWebsite').value,
            email:           document.getElementById('editCompanyEmail').value,
            phone:           document.getElementById('editCompanyPhone').value,
            tax_number:      document.getElementById('editCompanyTaxNumber').value,
            billing_address: document.getElementById('editCompanyBillingAddress').value,
            billing_district:document.getElementById('editCompanyBillingDistrict').value,
            billing_city:    document.getElementById('editCompanyBillingCity').value,
        });
        showToast('Firma güncellendi');
        setTimeout(() => location.reload(), 500);
    } catch (err) { showToast(err.message, 'error'); }
}

async function deleteCompany(id) {
    try {
        await apiRequest('api/users.php', 'POST', { action: 'delete_company', id });
        showToast('Firma silindi');
        setTimeout(() => location.reload(), 500);
    } catch (err) { showToast(err.message, 'error'); }
}

// --- User Modals ---
function openCreateUserModal(companyId = null) {
    document.getElementById('createUserCompanyId').value = companyId || '';
    document.getElementById('createUserModalTitle').textContent = companyId ? 'Firmaya Kullanıcı Ekle' : 'Yeni Kullanıcı';
    const sel = document.getElementById('createUserCompanySelect');
    if (companyId) sel.value = companyId;
    const role = document.getElementById('createUserRole');
    role.value = companyId ? 'company_member' : 'staff';
    toggleCreateUserFields();
    openModal('createUserModal');
}

function toggleCreateUserFields() {
    const role = document.getElementById('createUserRole').value;
    const companyField = document.getElementById('createUserCompanyField');
    const isCompany = role === 'company_owner' || role === 'company_member';
    companyField.style.display = isCompany ? 'block' : 'none';
}

function toggleEditUserFields() {
    const role = document.getElementById('editUserRole').value;
    const companyField = document.getElementById('editUserCompanyField');
    const isCompany = role === 'company_owner' || role === 'company_member';
    companyField.style.display = isCompany ? 'block' : 'none';
}

async function submitCreateUser(e) {
    e.preventDefault();
    const f = e.target;
    const role = f.role.value;
    const isCompany = role === 'company_owner' || role === 'company_member';
    const companyId = document.getElementById('createUserCompanyId').value
        || (isCompany ? document.getElementById('createUserCompanySelect').value : null);
    try {
        await apiRequest('api/users.php', 'POST', {
            action: 'create',
            name: f.name.value, email: f.email.value, password: f.password.value,
            role, title: f.title.value,
            company_id: companyId || null,
        });
        showToast('Kullanıcı oluşturuldu');
        setTimeout(() => location.reload(), 500);
    } catch (err) { showToast(err.message, 'error'); }
}

function openEditUserModal(u) {
    document.getElementById('editUserId').value             = u.id;
    document.getElementById('editUserName').textContent     = u.name;
    document.getElementById('editUserEmail').textContent    = u.email;
    document.getElementById('editUserRole').value           = u.role;
    document.getElementById('editUserTitle').value          = u.title || '';
    document.getElementById('editUserCompanySelect').value  = u.company_id || '';
    document.getElementById('editUserPassword').value       = '';
    toggleEditUserFields();
    openModal('editUserModal');
}

async function submitEditUser(e) {
    e.preventDefault();
    const id       = document.getElementById('editUserId').value;
    const role     = document.getElementById('editUserRole').value;
    const isCompany = role === 'company_owner' || role === 'company_member';
    const companyId = isCompany ? (document.getElementById('editUserCompanySelect').value || null) : null;
    const password  = document.getElementById('editUserPassword').value;
    try {
        await apiRequest('api/users.php', 'POST', {
            action: 'update_user', user_id: id, role,
            title: document.getElementById('editUserTitle').value,
            company_id: companyId,
        });
        if (password) {
            await apiRequest('api/users.php', 'POST', { action: 'reset_password', user_id: id, password });
        }
        showToast('Kullanıcı güncellendi');
        setTimeout(() => location.reload(), 500);
    } catch (err) { showToast(err.message, 'error'); }
}

async function deleteUser(id) {
    try {
        await apiRequest('api/users.php?id=' + id, 'DELETE');
        showToast('Kullanıcı silindi');
        setTimeout(() => location.reload(), 500);
    } catch (err) { showToast(err.message, 'error'); }
}

// Initial state
toggleCreateUserFields();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
