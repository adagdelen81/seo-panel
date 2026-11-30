<?php
// includes/modals/modal_task.php
// Görev oluşturma ve düzenleme modalleri
?>

<div id="createTaskModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createTaskModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Yeni Görev</h3>
                <button onclick="closeModal('createTaskModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="createTaskForm" onsubmit="submitCreateTask(event)" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Görev Başlığı</label>
                    <input type="text" name="title" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Açıklama</label>
                    <textarea name="description" rows="3" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent resize-none"></textarea>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Kategori</label>
                        <select name="category_id" id="createCategoryId" onchange="updateModalSubcats('createSubcategoryWrap','createSubcategoryId',this.value)" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Kategori seçin</option>
                            <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div id="createSubcategoryWrap" class="hidden mt-2">
                            <select name="subcategory_id" id="createSubcategoryId" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                                <option value="">Alt kategori seçin (opsiyonel)</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Öncelik</label>
                        <select name="priority" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="orta">Orta</option>
                            <option value="acil">Acil</option>
                            <option value="düşük">Düşük</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Durum</label>
                        <select name="status" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="beklemede">Beklemede</option>
                            <option value="ilerliyor">İlerliyor</option>
                            <option value="durduruldu">Durduruldu</option>
                            <option value="iptal edildi">İptal Edildi</option>
                            <option value="tamamlandı">Tamamlandı</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Bitiş Tarihi</label>
                        <input type="date" name="due_date" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Milestone</label>
                        <select name="milestone_id" id="createMilestoneId" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Milestone seçin</option>
                            <?php foreach (array_reverse($milestones) as $ms): ?>
                            <option value="<?= $ms['id'] ?>"><?= htmlspecialchars($ms['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">
                            Ay
                            <?php if ($contractStart): ?>
                            <span class="text-xs text-slate-400 font-normal" id="autoMonthHint"></span>
                            <?php endif; ?>
                        </label>
                        <input type="number" name="work_month" id="createWorkMonth" min="1" max="60"
                               class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Otomatik">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Atanan Kişi</label>
                        <select name="assignee_id" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Kişi seçin</option>
                            <?php
$seoGroup     = array_filter($users, fn($u) => in_array($u['role'], ['admin','staff']));
$companyGroup = array_filter($users, fn($u) => in_array($u['role'], ['company_owner','company_member']));
$roleLabelsA  = ['admin'=>'Yönetici','staff'=>'SEO Personeli','company_owner'=>'Firma Yetkilisi','company_member'=>'Firma Personeli'];
?>
<?php if (!empty($seoGroup)): ?>
<optgroup label="── SEO Ekibi ──">
<?php foreach ($seoGroup as $u): ?>
<option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?> — <?= $roleLabelsA[$u['role']] ?? '' ?></option>
<?php endforeach; ?>
</optgroup>
<?php endif; ?>
<?php if (!empty($companyGroup)): ?>
<optgroup label="── Firma ──">
<?php foreach ($companyGroup as $u): ?>
<option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?><?= $u['title'] ? ' ('.$u['title'].')' : '' ?></option>
<?php endforeach; ?>
</optgroup>
<?php endif; ?>                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Kapsam</label>
                        <select name="target_page_id" id="createTargetPageId" data-choices class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Site Geneli</option>
                            <?php foreach ($targetPages as $tp):
                                $tpSlug = parse_url($tp['url'], PHP_URL_PATH) ?: $tp['url'];
                            ?>
                            <option value="<?= $tp['id'] ?>"><?= htmlspecialchars($tpSlug) ?> (<?= htmlspecialchars($tp['keyword']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('createTaskModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Task Modal -->
<div id="editTaskModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editTaskModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Görevi Düzenle</h3>
                <button onclick="closeModal('editTaskModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="editTaskForm" onsubmit="submitEditTask(event)" class="space-y-4">
                <input type="hidden" name="id" id="editTaskId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Görev Başlığı</label>
                    <input type="text" name="title" id="editTitle" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Açıklama</label>
                    <textarea name="description" id="editDescription" rows="3" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent resize-none"></textarea>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Kategori</label>
                        <select name="category_id" id="editCategory" onchange="updateModalSubcats('editSubcategoryWrap','editSubcategoryId',this.value)" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Kategori seçin</option>
                            <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div id="editSubcategoryWrap" class="hidden mt-2">
                            <select name="subcategory_id" id="editSubcategoryId" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                                <option value="">Alt kategori seçin (opsiyonel)</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Öncelik</label>
                        <select name="priority" id="editPriority" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="orta">Orta</option>
                            <option value="acil">Acil</option>
                            <option value="düşük">Düşük</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Durum</label>
                        <select name="status" id="editStatus" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="beklemede">Beklemede</option>
                            <option value="ilerliyor">İlerliyor</option>
                            <option value="durduruldu">Durduruldu</option>
                            <option value="iptal edildi">İptal Edildi</option>
                            <option value="tamamlandı">Tamamlandı</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Hedeflenen Tarih</label>
                        <input type="date" name="due_date" id="editDueDate" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Tamamlanma Tarihi <span class="text-slate-400 font-normal text-xs">(otomatik veya manuel)</span></label>
                        <input type="date" name="completed_at" id="editCompletedAt" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Gerçekleşen Süre <span class="text-slate-400 font-normal text-xs">(dakika)</span></label>
                        <div class="relative">
                            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0"/></svg>
                            <input type="number" min="1" name="duration_minutes" id="editDurationMinutes" placeholder="ör: 45" class="w-full pl-9 pr-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Milestone</label>
                        <select name="milestone_id" id="editMilestoneId" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Milestone seçin</option>
                            <?php foreach (array_reverse($milestones) as $ms): ?>
                            <option value="<?= $ms['id'] ?>"><?= htmlspecialchars($ms['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ay</label>
                        <input type="number" id="editWorkMonth" name="work_month" min="1" max="60"
                               class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="—">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Atanan Kişi</label>
                        <select name="assignee_id" id="editAssignee" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Kişi seçin</option>
                            <?php
$seoGroup     = array_filter($users, fn($u) => in_array($u['role'], ['admin','staff']));
$companyGroup = array_filter($users, fn($u) => in_array($u['role'], ['company_owner','company_member']));
$roleLabelsA  = ['admin'=>'Yönetici','staff'=>'SEO Personeli','company_owner'=>'Firma Yetkilisi','company_member'=>'Firma Personeli'];
?>
<?php if (!empty($seoGroup)): ?>
<optgroup label="── SEO Ekibi ──">
<?php foreach ($seoGroup as $u): ?>
<option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?> — <?= $roleLabelsA[$u['role']] ?? '' ?></option>
<?php endforeach; ?>
</optgroup>
<?php endif; ?>
<?php if (!empty($companyGroup)): ?>
<optgroup label="── Firma ──">
<?php foreach ($companyGroup as $u): ?>
<option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?><?= $u['title'] ? ' ('.$u['title'].')' : '' ?></option>
<?php endforeach; ?>
</optgroup>
<?php endif; ?>                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Kapsam</label>
                        <select name="target_page_id" id="editTargetPage" data-choices class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Site Geneli</option>
                            <?php foreach ($targetPages as $tp):
                                $tpSlug = parse_url($tp['url'], PHP_URL_PATH) ?: $tp['url'];
                            ?>
                            <option value="<?= $tp['id'] ?>"><?= htmlspecialchars($tpSlug) ?> (<?= htmlspecialchars($tp['keyword']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editTaskModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Attach File Modal -->
<div id="attachFileModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('attachFileModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Dosya Ekle</h3>
                <button onclick="closeModal('attachFileModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="attachFileForm" onsubmit="submitAttachFile(event)" enctype="multipart/form-data" class="space-y-4">
                <input type="hidden" name="task_id" id="attachFileTaskId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Dosya Seçin</label>
                    <div class="relative">
                        <input type="file" name="file" id="attachFileInput" required accept=".pdf,.png,.jpg,.jpeg,.gif,.webp,.xlsx,.xls,.csv,.doc,.docx,.zip,.txt" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 file:mr-3 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-medium file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100">
                    </div>
                    <p class="text-xs text-slate-400 mt-1">PDF, resim, Excel, Word, ZIP (max 10MB)</p>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('attachFileModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" id="attachFileBtn" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Yükle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Attach Link Modal -->
<div id="attachLinkModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('attachLinkModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Link Ekle</h3>
                <button onclick="closeModal('attachLinkModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="attachLinkForm" onsubmit="submitAttachLink(event)" class="space-y-4">
                <input type="hidden" name="task_id" id="attachLinkTaskId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">URL</label>
                    <input type="url" name="url" id="attachLinkUrl" required placeholder="https://..." class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlık (opsiyonel)</label>
                    <input type="text" name="file_name" id="attachLinkName" placeholder="Link başlığı" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('attachLinkModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Ekle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Create Target Page Modal -->
<?php if ($user['role'] === 'admin'): ?>
<div id="createTargetPageModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createTargetPageModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Yeni Hedef Sayfa</h3>
                <button onclick="closeModal('createTargetPageModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="createTargetPageForm" onsubmit="submitCreateTargetPage(event)" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Hedef Sayfa URL</label>
                    <input type="url" name="url" required placeholder="https://www.site.com/hedef-sayfa/" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Birincil Anahtar Kelime</label>
                    <input type="text" name="keyword" required placeholder="örn: spor ayakkabı" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Grup</label>
                    <select name="group_id" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        <option value="">Grupsuz</option>
                        <?php foreach ($tpGroups as $g): ?>
                        <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('createTargetPageModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Ekle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Target Page Modal -->
<div id="editTargetPageModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editTargetPageModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Hedef Sayfayı Düzenle</h3>
                <button onclick="closeModal('editTargetPageModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="editTargetPageForm" onsubmit="submitEditTargetPage(event)" class="space-y-4">
                <input type="hidden" name="id" id="editTargetPageId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Hedef Sayfa URL</label>
                    <input type="url" name="url" id="editTargetPageUrl" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Birincil Anahtar Kelime</label>
                    <input type="text" name="keyword" id="editTargetPageKeyword" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Grup</label>
                    <select name="group_id" id="editTargetPageGroup" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        <option value="">Grupsuz</option>
                        <?php foreach ($tpGroups as $g): ?>
                        <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editTargetPageModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Create Group Modal -->
<div id="createGroupModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createGroupModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Yeni Grup</h3>
                <button onclick="closeModal('createGroupModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="createGroupForm" onsubmit="submitCreateGroup(event)" class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Grup Adı</label>
                    <input type="text" name="name" required placeholder="örn: Kategoriler, Hizmetler, Ürünler" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('createGroupModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Group Modal -->
<div id="editGroupModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editGroupModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg font-semibold text-slate-900">Grubu Düzenle</h3>
                <button onclick="closeModal('editGroupModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
            <form id="editGroupForm" onsubmit="submitEditGroup(event)" class="space-y-4">
                <input type="hidden" name="id" id="editGroupId">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Grup Adı</label>
                    <input type="text" name="name" id="editGroupName" required class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 focus:border-transparent">
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editGroupModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>


