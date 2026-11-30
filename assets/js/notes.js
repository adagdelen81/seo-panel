// notes.js — Proje Notları yönetimi
var __noteProjectId = window.APP.projectId;
var __isSeoTeam     = window.APP.isSeoTeam;
var __userId        = window.APP.userId;

async function loadNotes() {
    const list = document.getElementById('notesList');
    try {
        const notes = await apiRequest('api/project_notes.php?project_id=' + __noteProjectId, 'GET');
        if (!notes.length) {
            list.innerHTML = '<div class="text-center py-12 text-slate-300"><svg class="w-10 h-10 mx-auto mb-3 opacity-40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg><p class="text-sm">Henüz not yok</p></div>';
            return;
        }
        __noteDetailData = notes;
        list.innerHTML = notes.map(n => renderNote(n)).join('');
        notes.forEach(n => loadNoteAtts(n.id));
        initNoteSortable();
    } catch(e) {
        list.innerHTML = '<div class="text-xs text-red-500 py-4">Notlar y\u00fcklenemedi</div>';
    }
}

// renderNote — post-it sticker görünümü
function renderNote(n) {
    const isDone  = n.is_done == 1;
    const canEdit = __isSeoTeam || String(n.created_by) === String(__userId);

    // Post-it renk paleti — kategoriye veya id'ye göre
    var stickerColors = [
        { bg: '#fef9c3', border: '#fde047', header: '#fef08a' }, // sarı
        { bg: '#e0f2fe', border: '#7dd3fc', header: '#bae6fd' }, // mavi
        { bg: '#fce7f3', border: '#f9a8d4', header: '#fbcfe8' }, // pembe
        { bg: '#d1fae5', border: '#6ee7b7', header: '#a7f3d0' }, // yeşil
        { bg: '#ede9fe', border: '#c4b5fd', header: '#ddd6fe' }, // mor
        { bg: '#ffedd5', border: '#fdba74', header: '#fed7aa' }, // turuncu
    ];
    var colorIdx = n.id % stickerColors.length;
    var col = isDone
        ? { bg: '#f8fafc', border: '#e2e8f0', header: '#f1f5f9' }
        : stickerColors[colorIdx];

    // Durum ikonu
    var statusBtn = isDone
        ? `<button onclick="event.stopPropagation(); toggleNoteDone(${n.id}, false)"
                class="w-5 h-5 rounded-full bg-emerald-500 flex items-center justify-center hover:bg-emerald-600 transition-colors flex-shrink-0" title="Geri al">
                <svg class="w-3 h-3 text-white" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l4 4 11-11"/></svg>
           </button>`
        : `<button onclick="event.stopPropagation(); toggleNoteDone(${n.id}, true)"
                class="w-5 h-5 rounded-full border-2 flex items-center justify-center hover:border-emerald-400 transition-colors flex-shrink-0" style="border-color:${col.border}" title="Yapıldı işaretle">
           </button>`;

    // Drag handle
    var drag = `<div class="note-drag-handle cursor-grab text-slate-300 hover:text-slate-500 transition-colors" title="Sırala">
        <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="5" r="1.5"/><circle cx="15" cy="5" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="15" cy="19" r="1.5"/></svg>
    </div>`;

    // Aksiyon butonları
    var actions = canEdit ? `
        <button onclick="editNote(${n.id})" class="p-1 text-slate-400 hover:text-brand-600 rounded transition-colors" title="Düzenle">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
        </button>
        <button onclick="deleteNote(${n.id})" class="p-1 text-slate-400 hover:text-red-500 rounded transition-colors" title="Sil">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        </button>` : '';

    // Kategori & ekleyen
    var meta = '';
    if (n.category_name) meta += `<span class="text-xs px-1.5 py-0.5 rounded font-medium" style="background:${n.category_color||'#e2e8f0'}30;color:${n.category_color||'#64748b'}">${escHtml(n.category_name)}</span>`;
    if (n.creator_name) meta += `<span class="text-xs text-slate-400">${escHtml(n.creator_name)}</span>`;

    var headerStyle = `background:${col.header};border-bottom:1px solid ${col.border}`;
    var cardStyle   = `background:${col.bg};border:1.5px solid ${col.border}`;
    var doneOverlay = isDone ? 'opacity-60' : '';

    return `
    <div class="note-item rounded-2xl shadow-sm hover:shadow-md transition-shadow overflow-hidden flex flex-col ${doneOverlay}"
         id="note-${n.id}" data-id="${n.id}" style="${cardStyle}">
        <!-- Header -->
        <div class="flex items-center gap-2 px-3 py-2.5 cursor-pointer" style="${headerStyle}" onclick="openNoteDetail(${n.id})">
            ${drag}
            ${statusBtn}
            <p class="flex-1 text-sm font-semibold leading-tight truncate" style="color:#1e293b">${escHtml(n.title)}</p>
            ${isDone ? '<span class="text-xs font-medium text-emerald-600 flex-shrink-0">\u2713 Yapıldı</span>' : ''}
            <div class="flex items-center gap-0.5 flex-shrink-0" onclick="event.stopPropagation()">
                ${actions}
            </div>
            <svg class="w-3.5 h-3.5 text-slate-400 transition-transform flex-shrink-0 note-chevron-${n.id}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
        </div>
        <!-- Body — başta kapalı -->
        <div id="note-expand-${n.id}" class="hidden flex-1 px-4 py-3 space-y-2.5">
            ${n.body ? `<p class="text-sm text-slate-600 whitespace-pre-wrap leading-relaxed">${escHtml(n.body)}</p>` : '<p class="text-xs text-slate-400 italic">Açıklama yok</p>'}
            <div id="note-atts-${n.id}" class="space-y-1.5"></div>
            ${n.att_count > 0 ? `<p class="text-xs text-slate-400">${n.att_count} ek</p>` : ''}
            ${meta ? `<div class="flex items-center gap-2 flex-wrap pt-1">${meta}</div>` : ''}
            ${__isSeoTeam ? `
            <div class="flex gap-2 pt-1">
                <button onclick="openNoteAttFile(${n.id})" class="inline-flex items-center gap-1 text-xs font-medium px-2 py-1 rounded-lg border transition-colors" style="border-color:${col.border};color:#475569" onmouseover="this.style.background='${col.header}'" onmouseout="this.style.background=''">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>Dosya
                </button>
                <button onclick="openNoteAttLink(${n.id})" class="inline-flex items-center gap-1 text-xs font-medium px-2 py-1 rounded-lg border transition-colors" style="border-color:${col.border};color:#475569" onmouseover="this.style.background='${col.header}'" onmouseout="this.style.background=''">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>Link
                </button>
            </div>` : ''}
        </div>
    </div>`;
}

async function loadNoteAtts(noteId) {
    const container = document.getElementById('note-atts-' + noteId);
    if (!container) return;
    try {
        const atts = await apiRequest('api/note_attachments.php?note_id=' + noteId, 'GET');
        if (!atts.length) { container.innerHTML = ''; return; }
        container.innerHTML = atts.map(a => {
            const icon = a.type === 'link'
                ? `<svg class="w-4 h-4 flex-shrink-0 text-brand-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101"/></svg>`
                : fileIcon(a.file_name);
            const href = a.type === 'link' ? a.url : a.file_path;
            const delBtn = __isSeoTeam ? `<button onclick="deleteNoteAtt(${a.id},${noteId})" class="opacity-0 group-hover:opacity-100 p-1 text-slate-400 hover:text-red-500 rounded transition-all"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>` : '';
            return `<div class="flex items-center gap-2 p-2 rounded-lg bg-white border border-slate-200 group">
                <a href="${href}" target="_blank" class="flex items-center gap-2 flex-1 min-w-0 text-xs text-slate-700 hover:text-brand-600">${icon}<span class="truncate">${escHtml(a.file_name)}</span></a>
                ${delBtn}
            </div>`;
        }).join('');
    } catch(e) {}
}

// ── Not Detay Modal ──────────────────────────────────────────────
var __noteDetailData = [];

function openNoteDetail(id) {
    var n = __noteDetailData.find(function(x) { return x.id == id; });
    if (!n) return;

    var isDone = n.is_done == 1;
    var canEdit = __isSeoTeam || String(n.created_by) === String(__userId);

    var stickerColors = [
        { bg: '#fef9c3', border: '#fde047', header: '#fef08a' },
        { bg: '#e0f2fe', border: '#7dd3fc', header: '#bae6fd' },
        { bg: '#fce7f3', border: '#f9a8d4', header: '#fbcfe8' },
        { bg: '#d1fae5', border: '#6ee7b7', header: '#a7f3d0' },
        { bg: '#ede9fe', border: '#c4b5fd', header: '#ddd6fe' },
        { bg: '#ffedd5', border: '#fdba74', header: '#fed7aa' },
    ];
    var col = isDone
        ? { bg: '#f8fafc', border: '#e2e8f0', header: '#f1f5f9' }
        : stickerColors[n.id % stickerColors.length];

    var modal = document.getElementById('noteDetailModal');
    if (!modal) {
        modal = document.createElement('div');
        modal.id = 'noteDetailModal';
        modal.className = 'fixed inset-0 z-50 flex items-center justify-center p-4';
        modal.innerHTML = '<div class="absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeNoteDetail()"></div>'
            + '<div id="noteDetailContent" class="relative rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden" style="max-height:85vh;overflow-y:auto"></div>';
        document.body.appendChild(modal);
    }

    var meta = '';
    if (n.category_name) meta += '<span class="text-xs px-2 py-0.5 rounded-full font-medium" style="background:' + (n.category_color||'#e2e8f0') + '30;color:' + (n.category_color||'#64748b') + '">' + escHtml(n.category_name) + '</span>';
    if (n.creator_name) meta += '<span class="text-xs text-slate-400">' + escHtml(n.creator_name) + '</span>';

    var actions = canEdit ? '<button onclick="closeNoteDetail(); editNote(' + n.id + ')" class="p-1.5 text-slate-500 hover:text-brand-600 rounded-lg transition-colors" title="Düzenle"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg></button>'
        + '<button onclick="closeNoteDetail(); deleteNote(' + n.id + ')" class="p-1.5 text-slate-500 hover:text-red-500 rounded-lg transition-colors" title="Sil"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg></button>'
        : '';

    var attachBtns = '';
    if (__isSeoTeam) {
        attachBtns = '<div class="flex gap-2 mt-3">'
            + '<button onclick="openNoteAttFile(' + n.id + ')" class="inline-flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-lg border" style="border-color:' + col.border + ';color:#475569"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>Dosya</button>'
            + '<button onclick="openNoteAttLink(' + n.id + ')" class="inline-flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-lg border" style="border-color:' + col.border + ';color:#475569"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>Link</button>'
            + '</div>';
    }

    document.getElementById('noteDetailContent').innerHTML =
        '<div style="background:' + col.header + ';border-bottom:2px solid ' + col.border + '">'
        + '<div class="flex items-start gap-3 px-5 py-4">'
        + '<div class="flex-1 min-w-0">'
        + '<p class="font-semibold text-slate-900 text-base leading-snug">' + escHtml(n.title) + '</p>'
        + (isDone ? '<span class="inline-flex items-center gap-1 text-xs font-medium text-emerald-600 mt-1"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l4 4 11-11"/></svg>Yapıldı</span>' : '')
        + '</div>'
        + '<div class="flex items-center gap-1 flex-shrink-0">' + actions + '</div>'
        + '<button onclick="closeNoteDetail()" class="p-1 text-slate-400 hover:text-slate-600 rounded-lg transition-colors ml-1"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>'
        + '</div>'
        + (meta ? '<div class="flex items-center gap-2 px-5 pb-3 flex-wrap">' + meta + '</div>' : '')
        + '</div>'
        + '<div class="px-5 py-4 space-y-3" style="background:' + col.bg + '">'
        + (n.body ? '<p class="text-sm text-slate-700 whitespace-pre-wrap leading-relaxed">' + escHtml(n.body) + '</p>' : '<p class="text-sm text-slate-400 italic">Açıklama yok</p>')
        + '<div id="noteDetailAtts" class="space-y-1.5 mt-2"></div>'
        + attachBtns
        + '</div>';

    modal.classList.remove('hidden');
    loadNoteDetailAtts(n.id);
}

function closeNoteDetail() {
    var modal = document.getElementById('noteDetailModal');
    if (modal) modal.classList.add('hidden');
}

async function loadNoteDetailAtts(noteId) {
    var container = document.getElementById('noteDetailAtts');
    if (!container) return;
    try {
        var atts = await apiRequest('api/note_attachments.php?note_id=' + noteId, 'GET');
        if (!atts.length) { container.innerHTML = ''; return; }
        var n = __noteDetailData.find(function(x) { return x.id == noteId; });
        var stickerColors = [{bg:'#fef9c3',border:'#fde047',header:'#fef08a'},{bg:'#e0f2fe',border:'#7dd3fc',header:'#bae6fd'},{bg:'#fce7f3',border:'#f9a8d4',header:'#fbcfe8'},{bg:'#d1fae5',border:'#6ee7b7',header:'#a7f3d0'},{bg:'#ede9fe',border:'#c4b5fd',header:'#ddd6fe'},{bg:'#ffedd5',border:'#fdba74',header:'#fed7aa'}];
        var isDone = n && n.is_done == 1;
        container.innerHTML = atts.map(function(a) {
            var icon = a.type === 'link'
                ? '<svg class="w-4 h-4 flex-shrink-0 text-brand-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101"/></svg>'
                : fileIcon(a.file_name);
            var href = a.type === 'link' ? a.url : a.file_path;
            var delBtn = __isSeoTeam ? '<button onclick="deleteNoteAtt(' + a.id + ',' + noteId + '); closeNoteDetail(); setTimeout(loadNotes, 600)" class="p-1 text-slate-400 hover:text-red-500 rounded transition-all"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>' : '';
            return '<div class="flex items-center gap-2 p-2 rounded-lg bg-white/70 border border-white group">'
                + '<a href="' + href + '" target="_blank" class="flex items-center gap-2 flex-1 min-w-0 text-xs text-slate-700 hover:text-brand-600">' + icon + '<span class="truncate">' + escHtml(a.file_name) + '</span></a>'
                + delBtn + '</div>';
        }).join('');
    } catch(e) {}
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeNoteDetail();
});

function toggleNoteExpand(id) {
    const el = document.getElementById('note-expand-' + id);
    const ch = document.querySelector('.note-chevron-' + id);
    el.classList.toggle('hidden');
    if (ch) ch.style.transform = el.classList.contains('hidden') ? '' : 'rotate(180deg)';
    if (!el.classList.contains('hidden')) loadNoteAtts(id);
}

async function toggleNoteDone(id, isDone) {
    // Spinner goster
    const spin = document.querySelector('.note-spin-' + id);
    if (spin) spin.classList.remove('hidden');
    try {
        await apiRequest('api/project_notes.php?id=' + id, 'PUT', {is_done: isDone ? 1 : 0});
        loadNotes();
    } catch(e) {
        if (spin) spin.classList.add('hidden');
        showToast(e.message, 'error');
    }
}

// Sortable
function initNoteSortable() {
    const list = document.getElementById('notesList');
    if (!list || typeof Sortable === 'undefined') return;
    if (list._noteSortable) return;
    list._noteSortable = true;
    Sortable.create(list, {
        handle: '.note-drag-handle',
        animation: 200,
        ghostClass: 'opacity-40',
        draggable: '.note-item',
        onEnd: async function() {
            const items = Array.from(list.querySelectorAll('.note-item')).map((el, i) => ({
                id: parseInt(el.dataset.id),
                sort_order: i
            }));
            try {
                await apiRequest('api/project_notes.php', 'PUT', {reorder: items});
            } catch(e) {
                showToast('S\u0131ralama kaydedilemedi', 'error');
            }
        }
    });
}

var __editingNoteId = null;
function openNoteModal() {
    __editingNoteId = null;
    document.getElementById('noteModalTitle').textContent = 'Yeni Not';
    document.getElementById('noteId').value = '';
    document.getElementById('noteTitle').value = '';
    document.getElementById('noteBody').value = '';
    if (document.getElementById('noteCategoryId')) document.getElementById('noteCategoryId').value = '';
    openModal('noteModal');
}

async function editNote(id) {
    const res = await apiRequest('api/project_notes.php?project_id=' + __noteProjectId, 'GET');
    const n = res.find(x => x.id == id);
    if (!n) return;
    __editingNoteId = id;
    document.getElementById('noteModalTitle').textContent = 'Notu D\u00fczenle';
    document.getElementById('noteId').value = id;
    document.getElementById('noteTitle').value = n.title;
    document.getElementById('noteBody').value = n.body || '';
    if (document.getElementById('noteCategoryId')) document.getElementById('noteCategoryId').value = n.category_id || '';
    openModal('noteModal');
}

async function saveNote() {
    const title = document.getElementById('noteTitle').value.trim();
    if (!title) { showToast('Ba\u015fl\u0131k gerekli', 'error'); return; }
    const catEl = document.getElementById('noteCategoryId');
    const data = {
        project_id: __noteProjectId,
        title,
        body: document.getElementById('noteBody').value,
        category_id: catEl ? (catEl.value || null) : null
    };
    try {
        if (__editingNoteId) {
            await apiRequest('api/project_notes.php?id=' + __editingNoteId, 'PUT', data);
        } else {
            await apiRequest('api/project_notes.php', 'POST', data);
        }
        closeNoteModal();
        loadNotes();
    } catch(e) { showToast(e.message, 'error'); }
}

function closeNoteModal() { closeModal('noteModal'); }

async function deleteNote(id) {
    if (!confirm('Bu notu silmek istedi\u011finizden emin misiniz?')) return;
    try {
        await apiRequest('api/project_notes.php?id=' + id, 'DELETE');
        loadNotes();
    } catch(e) { showToast(e.message, 'error'); }
}

function openNoteAttFile(noteId) {
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.accept = '.pdf,.png,.jpg,.jpeg,.gif,.webp,.xlsx,.xls,.csv,.doc,.docx,.zip,.txt';
    inp.onchange = async () => {
        const file = inp.files[0];
        if (!file) return;
        const fd = new FormData();
        fd.append('note_id', noteId);
        fd.append('type', 'file');
        fd.append('file', file);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        try {
            const r = await fetch('api/note_attachments.php', {method:'POST', headers:{'X-CSRF-Token':csrf}, body:fd});
            const j = await r.json();
            if (!r.ok) throw new Error(j.error);
            loadNoteAtts(noteId);
        } catch(e) { showToast(e.message, 'error'); }
    };
    inp.click();
}

async function openNoteAttLink(noteId) {
    const url = prompt('Ba\u011flant\u0131 URL:');
    if (!url) return;
    const name = prompt('Ba\u015fl\u0131k (bo\u015f b\u0131rakabilirsiniz):') || url;
    try {
        await apiRequest('api/note_attachments.php', 'POST', {note_id: noteId, type:'link', url, file_name: name});
        loadNoteAtts(noteId);
    } catch(e) { showToast(e.message, 'error'); }
}

async function deleteNoteAtt(id, noteId) {
    try {
        await apiRequest('api/note_attachments.php?id=' + id, 'DELETE');
        loadNoteAtts(noteId);
    } catch(e) { showToast(e.message, 'error'); }
}

document.addEventListener('DOMContentLoaded', loadNotes);
