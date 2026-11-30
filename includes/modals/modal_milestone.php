<?php
// includes/modals/modal_milestone.php
// Milestone modalleri, catPicker, clone, bulk target page
?>

<div id="createMilestoneModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createMilestoneModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <div>
                    <h3 class="text-lg font-semibold text-slate-900">Yeni Milestone</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Bu noktaya kadar olan tüm görevler bu milestone'a dahil olacak</p>
                </div>
                <button onclick="closeModal('createMilestoneModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form onsubmit="submitCreateMilestone(event)" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlık *</label>
                    <input type="text" id="msTitle" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: Teknik SEO Altyapısı Güçlendirildi">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Açıklama <span class="text-xs text-slate-400">(opsiyonel)</span></label>
                    <textarea id="msDesc" rows="4" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none" placeholder="Bu aşamada yapılan çalışmaları özetleyin..."></textarea>
                </div>
                <?php if (!empty($phases)): ?>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Faz <span class="text-xs text-slate-400">(opsiyonel)</span></label>
                    <select id="msFaseId" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        <option value="">Faz seçin (opsiyonel)</option>
                        <?php foreach ($phases as $ph): ?>
                        <option value="<?= $ph['id'] ?>"><?= htmlspecialchars($ph['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('createMilestoneModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Milestone Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Milestone Modal -->
<!-- Milestone Klonlama Modal -->
<!-- Kategori / Alt Kategori Seçici -->
<div id="catPickerPopup" class="hidden fixed z-[60] bg-white rounded-xl shadow-2xl border border-slate-200 w-64 overflow-hidden" style="max-height:360px">
    <div class="flex items-center gap-2 px-3 py-2 border-b border-slate-100">
        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-5 5a2 2 0 01-2.828 0l-7-7A2 2 0 013 10V5a2 2 0 012-2z"/></svg>
        <span class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Kategori Seç</span>
        <button onclick="closeCatPicker()" class="ml-auto text-slate-400 hover:text-slate-600">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>
    <div class="overflow-y-auto" style="max-height:316px" id="catPickerList"></div>
</div>

<div id="cloneMilestoneModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('cloneMilestoneModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Milestone'ı Klonla</h3>
                <button onclick="closeModal('cloneMilestoneModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <div class="space-y-4">
                <input type="hidden" id="cloneMsSourceId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Yeni Milestone Başlığı</label>
                    <input type="text" id="cloneMsTitle" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <p class="text-xs text-slate-500">Milestone içindeki tüm görevler yeni milestone'a kopyalanacak.</p>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('cloneMilestoneModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="button" onclick="submitCloneMilestone()" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Klonla</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Toplu Hedef Sayfa Değiştirme Modal -->
<div id="bulkTargetPageModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('bulkTargetPageModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-slate-900">Toplu Hedef Sayfa Değiştir</h3>
                <button onclick="closeModal('bulkTargetPageModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Yeni Hedef Sayfa</label>
                    <select id="bulkTargetPageSelect" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        <option value="">Site Geneli (Hedef sayfa yok)</option>
                        <?php foreach ($targetPages as $tp):
                            $tpSlug = parse_url($tp['url'], PHP_URL_PATH) ?: $tp['url'];
                        ?>
                        <option value="<?= $tp['id'] ?>"><?= htmlspecialchars($tpSlug) ?> (<?= htmlspecialchars($tp['keyword']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="text-sm font-medium text-slate-700">Görevleri Seç</label>
                        <button type="button" onclick="toggleSelectAllBulk()" class="text-xs text-brand-600 hover:underline" id="selectAllBulkBtn">Tümünü Seç</button>
                    </div>
                    <div id="bulkTaskList" class="space-y-1 max-h-56 overflow-y-auto border border-slate-200 rounded-lg p-2"></div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('bulkTargetPageModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="button" onclick="submitBulkTargetPage()" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Uygula</button>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="editMilestoneModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editMilestoneModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Milestone Düzenle</h3>
                <button onclick="closeModal('editMilestoneModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form onsubmit="submitEditMilestone(event)" class="space-y-4">
                <input type="hidden" id="editMsId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlık *</label>
                    <input type="text" id="editMsTitle" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Açıklama</label>
                    <textarea id="editMsDesc" rows="3" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none"></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Bitiş Tarihi</label>
                    <input type="date" id="editMsDueDate" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editMilestoneModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>
