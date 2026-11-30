// timeline.js — Yol Haritası (Timeline) yönetimi
// window.APP bootstrap objesi project.php tarafından sağlanır

var __tlProjectId = window.APP.projectId;
var __isSeoTeamTl = window.APP.isSeoTeam;
var __editingNodeId = null;
var __editingItemId = null;
var __tlNodes = []; // cached data

async function loadTimeline() {
    const container = document.getElementById('timelineContainer');
    try {
        __tlNodes = await apiRequest('api/project_timeline.php?project_id=' + __tlProjectId, 'GET');
        renderTimeline();
    } catch(e) {
        container.innerHTML = '<div class="text-xs text-red-500 py-4">Yüklenemedi</div>';
    }
}

function renderTimeline() {
    const container = document.getElementById('timelineContainer');
    if (!__tlNodes.length) {
        container.innerHTML = '<div class="text-center py-16 text-slate-300"><svg class="w-10 h-10 mx-auto mb-3 opacity-40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg><p class="text-sm">Henüz aşama eklenmemiş</p></div>';
        return;
    }
    container.innerHTML =
        '<div class="relative pl-8" id="tlNodeList">'
        + '<div class="absolute left-3 top-2 bottom-2 w-0.5 bg-slate-200 rounded-full"></div>'
        + __tlNodes.map(renderNode).join('')
        + '</div>';
    initNodeSortable();
    document.querySelectorAll('.tl-item-list').forEach(initItemSortable);
}

function renderNode(node) {
    const done = parseInt(node.is_done) === 1;
    const dotCl = done
        ? 'bg-emerald-400 border-emerald-200 shadow-emerald-100'
        : 'bg-slate-200 border-slate-100';
    const titleCl = done ? 'text-slate-800' : 'text-slate-800';
    const dateStr = formatNodeDates(node.date_start, node.date_end);

    const seoNodeBtns = __isSeoTeamTl ? `
        <button onclick="toggleNodeDone(${node.id},${done?0:1})" class="p-1 rounded transition-colors ${done ? 'text-emerald-500 hover:text-slate-400' : 'text-slate-300 hover:text-emerald-500'}" title="${done ? 'Tamamlandı işaretini kaldır' : 'Tamamlandı işaretle'}">
            <svg class="w-3.5 h-3.5" fill="${done?'currentColor':'none'}" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        </button>
        <button onclick="editNode(${node.id})" class="p-1 text-slate-400 hover:text-brand-600 rounded" title="Düzenle">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
        </button>
        <button onclick="deleteNode(${node.id})" class="p-1 text-slate-400 hover:text-red-500 rounded" title="Sil">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        </button>` : '';

    const addItemBtn = __isSeoTeamTl ? `
        <button onclick="openAddItemModal(${node.id})" class="mt-1.5 inline-flex items-center gap-1 text-xs text-slate-400 hover:text-brand-600 transition-colors pl-1">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> Alt Aşama Ekle
        </button>` : '';

    const items = (node.items || []).map(it => renderItem(it, node.id)).join('');

    return `
    <div class="relative mb-5 tl-node-wrap" data-id="${node.id}">
        <div class="absolute -left-5 top-3.5 w-3.5 h-3.5 rounded-full border-2 border-white shadow-sm transition-colors ${dotCl}"></div>
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden hover:shadow-sm transition-shadow">
            <div class="flex items-start justify-between gap-3 px-5 py-3.5 ${done ? 'bg-slate-50/60' : ''}">
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-bold ${titleCl}">${escHtml(node.title)}</p>
                    ${dateStr ? `<p class="text-xs text-slate-400 mt-0.5">${dateStr}</p>` : ''}
                    ${done ? '<span class="inline-flex items-center gap-1 text-xs text-emerald-600 font-medium mt-1"><svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>Tamamlandı</span>' : ''}
                </div>
                <div class="flex items-center gap-0.5 flex-shrink-0">${seoNodeBtns}</div>
            </div>
            <div class="px-5 pb-3 pt-2 space-y-0.5 border-t border-slate-50">
                <div class="tl-item-list min-h-[4px]" data-node-id="${node.id}">
                    ${items}
                </div>
                ${addItemBtn}
            </div>
        </div>
    </div>`;
}

function renderItem(item, nodeId) {
    const done = parseInt(item.is_done) === 1;
    const dotCl = done ? 'bg-emerald-400' : 'bg-slate-200';
    const labelCl = done ? 'text-slate-600' : 'text-slate-600';

    const seoItemBtns = __isSeoTeamTl ? `
        <button onclick="toggleItemDone(${item.id},${nodeId},${done?0:1})" class="opacity-0 group-hover:opacity-100 p-1 rounded transition-all ${done ? 'text-emerald-400 hover:text-slate-400' : 'text-slate-300 hover:text-emerald-500'}" title="${done ? 'Geri al' : 'Tamamlandı'}">
            <svg class="w-3 h-3" fill="${done?'currentColor':'none'}" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        </button>
        <button onclick="editItem(${item.id},${nodeId})" class="opacity-0 group-hover:opacity-100 p-1 text-slate-400 hover:text-brand-600 rounded transition-all">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
        </button>
        <button onclick="deleteItem(${item.id})" class="opacity-0 group-hover:opacity-100 p-1 text-slate-400 hover:text-red-500 rounded transition-all">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        </button>` : '';

    return `<div class="flex items-center gap-2 group py-1 px-1 rounded-lg hover:bg-slate-50 tl-item-row" data-id="${item.id}" data-node-id="${nodeId}">
        <svg class="w-3.5 h-3.5 text-slate-300 flex-shrink-0 cursor-grab" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"/></svg>
        <div class="w-1.5 h-1.5 rounded-full flex-shrink-0 transition-colors ${dotCl}"></div>
        <span class="text-sm flex-1 ${labelCl}">${escHtml(item.label)}</span>
        ${item.note ? `<span class="text-xs text-brand-500 font-medium px-2 py-0.5 bg-brand-50 rounded-full flex-shrink-0">${escHtml(item.note)}</span>` : ''}
        <div class="flex gap-0.5 flex-shrink-0">${seoItemBtns}</div>
    </div>`;
}

// ── Sortable ──────────────────────────────────────────────────
function initNodeSortable() {
    if (!__isSeoTeamTl) return;
    const list = document.getElementById('tlNodeList');
    if (!list || !window.Sortable) return;
    new Sortable(list, {
        animation: 200,
        handle: '.tl-node-wrap',
        draggable: '.tl-node-wrap',
        ghostClass: 'sortable-ghost',
        chosenClass: 'sortable-chosen',
        onEnd: async function() {
            const items = Array.from(list.querySelectorAll('.tl-node-wrap')).map((el, i) => ({
                id: parseInt(el.dataset.id), sort_order: i
            }));
            await apiRequest('api/project_timeline.php?action=reorder_nodes', 'POST', { items });
        }
    });
}

function initItemSortable(itemList) {
    if (!__isSeoTeamTl || !window.Sortable) return;
    new Sortable(itemList, {
        animation: 200,
        draggable: '.tl-item-row',
        ghostClass: 'sortable-ghost',
        group: 'tl-items', // cross-node drag
        onEnd: async function(evt) {
            // Tüm item listelerini tara, yeni sıra + node_id'yi topla
            const allItems = [];
            document.querySelectorAll('.tl-item-list').forEach(list => {
                const nodeId = parseInt(list.dataset.nodeId);
                Array.from(list.querySelectorAll('.tl-item-row')).forEach((el, i) => {
                    allItems.push({ id: parseInt(el.dataset.id), sort_order: i, node_id: nodeId });
                });
            });
            await apiRequest('api/project_timeline.php?action=reorder_items', 'POST', { items: allItems });
            // Sadece data güncelle, DOM'u yeniden render etme (Sortable zaten taşıdı)
            allItems.forEach(it => {
                __tlNodes.forEach(n => {
                    n.items = n.items.filter(i => i.id != it.id);
                });
            });
        }
    });
}

// ── Toggle Done ───────────────────────────────────────────────
async function toggleNodeDone(id, val) {
    await apiRequest('api/project_timeline.php?action=update_node&id=' + id, 'PUT', { is_done: val });
    const n = __tlNodes.find(x => x.id == id);
    if (n) n.is_done = val;
    renderTimeline();
}

async function toggleItemDone(id, nodeId, val) {
    await apiRequest('api/project_timeline.php?action=update_item&id=' + id, 'PUT', { is_done: val });
    const n = __tlNodes.find(x => x.id == nodeId);
    if (n) { const it = n.items.find(i => i.id == id); if (it) it.is_done = val; }
    renderTimeline();
}

// ── Formatters ────────────────────────────────────────────────
function formatNodeDates(s, e) {
    if (!s && !e) return '';
    const fmt = d => { if (!d) return ''; const p = d.split('-'); return p[2]+'.'+p[1]+'.'+p[0]; };
    if (s && e) return fmt(s) + ' – ' + fmt(e);
    return fmt(s) || fmt(e);
}

// ── Node CRUD ─────────────────────────────────────────────────
function openAddNodeModal() {
    __editingNodeId = null;
    document.getElementById('nodeModalTitle').textContent = 'Yeni Aşama';
    document.getElementById('nodeId').value = '';
    document.getElementById('nodeTitle').value = '';
    document.getElementById('nodeDateStart').value = '';
    document.getElementById('nodeDateEnd').value = '';
    document.getElementById('nodeIsDone').checked = false;
    openModal('nodeModal');
}

async function editNode(id) {
    const n = __tlNodes.find(x => x.id == id);
    if (!n) return;
    __editingNodeId = id;
    document.getElementById('nodeModalTitle').textContent = 'Aşamayı Düzenle';
    document.getElementById('nodeId').value = id;
    document.getElementById('nodeTitle').value = n.title;
    document.getElementById('nodeDateStart').value = n.date_start || '';
    document.getElementById('nodeDateEnd').value = n.date_end || '';
    document.getElementById('nodeIsDone').checked = parseInt(n.is_done) === 1;
    openModal('nodeModal');
}

async function saveNode() {
    const title = document.getElementById('nodeTitle').value.trim();
    if (!title) { showToast('Başlık gerekli', 'error'); return; }
    const data = {
        project_id: __tlProjectId,
        title,
        date_start: document.getElementById('nodeDateStart').value || null,
        date_end:   document.getElementById('nodeDateEnd').value   || null,
        is_done:    document.getElementById('nodeIsDone').checked ? 1 : 0
    };
    try {
        if (__editingNodeId) {
            await apiRequest('api/project_timeline.php?action=update_node&id=' + __editingNodeId, 'PUT', data);
        } else {
            await apiRequest('api/project_timeline.php?action=add_node', 'POST', data);
        }
        closeModal('nodeModal');
        await loadTimeline();
    } catch(e) { showToast(e.message, 'error'); }
}

async function deleteNode(id) {
    if (!confirm('Bu aşama ve tüm alt aşamaları silinecek. Emin misiniz?')) return;
    await apiRequest('api/project_timeline.php?action=delete_node&id=' + id, 'DELETE');
    await loadTimeline();
}

// ── Item CRUD ─────────────────────────────────────────────────
function openAddItemModal(nodeId) {
    __editingItemId = null;
    document.getElementById('itemModalTitle').textContent = 'Yeni Alt Aşama';
    document.getElementById('itemId').value = '';
    document.getElementById('itemNodeId').value = nodeId;
    document.getElementById('itemLabel').value = '';
    document.getElementById('itemNote').value = '';
    document.getElementById('itemIsDone').checked = false;
    openModal('itemModal');
}

async function editItem(id, nodeId) {
    const node = __tlNodes.find(n => n.id == nodeId);
    const item = node?.items.find(i => i.id == id);
    if (!item) return;
    __editingItemId = id;
    document.getElementById('itemModalTitle').textContent = 'Alt Aşamayı Düzenle';
    document.getElementById('itemId').value = id;
    document.getElementById('itemNodeId').value = nodeId;
    document.getElementById('itemLabel').value = item.label;
    document.getElementById('itemNote').value = item.note || '';
    document.getElementById('itemIsDone').checked = parseInt(item.is_done) === 1;
    openModal('itemModal');
}

async function saveItem() {
    const label = document.getElementById('itemLabel').value.trim();
    if (!label) { showToast('Başlık gerekli', 'error'); return; }
    const data = {
        node_id:  document.getElementById('itemNodeId').value,
        label,
        note:     document.getElementById('itemNote').value || null,
        is_done:  document.getElementById('itemIsDone').checked ? 1 : 0
    };
    try {
        if (__editingItemId) {
            await apiRequest('api/project_timeline.php?action=update_item&id=' + __editingItemId, 'PUT', data);
        } else {
            await apiRequest('api/project_timeline.php?action=add_item', 'POST', data);
        }
        closeModal('itemModal');
        await loadTimeline();
    } catch(e) { showToast(e.message, 'error'); }
}

async function deleteItem(id) {
    if (!confirm('Bu alt aşamayı silmek istediğinizden emin misiniz?')) return;
    await apiRequest('api/project_timeline.php?action=delete_item&id=' + id, 'DELETE');
    await loadTimeline();
}

document.addEventListener('DOMContentLoaded', loadTimeline);