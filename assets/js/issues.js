// issues.js — Kritik Tespitler (Issues) yönetimi
// window.APP bootstrap objesi project.php tarafından sağlanır

// ─── Sorun (Issue) yönetimi ───────────────────────────────────────
let _issueMode = 'create';
let _editIssueId = null;

function openIssueModal(mode, id) {
    _issueMode = mode;
    _editIssueId = id || null;
    document.getElementById('issueModalTitle').textContent = mode === 'edit' ? 'Sorunu Düzenle' : 'Sorun Ekle';
    document.getElementById('issueForm').reset();
    document.getElementById('issueId').value = '';

    if (mode === 'edit' && id) {
        const row    = document.getElementById('issue-' + id);
        const title  = row.querySelector('.text-sm.font-medium')?.textContent.trim() || '';
        const desc   = row.querySelector('.whitespace-pre-wrap')?.textContent.trim() || '';
        const sel    = row.querySelector('select[onchange*="updateIssueStatus"]');
        const status = sel?.value || 'beklemede';

        document.getElementById('issueId').value           = id;
        document.getElementById('issueTitle').value        = title;
        document.getElementById('issueDescription').value  = desc;
        document.getElementById('issueStatus').value       = status;

        // Metrik alanları — data-* attribute'larından oku
        document.getElementById('issueMetricLabel').value    = row.dataset.metricLabel    || '';
        document.getElementById('issueMetricValue').value    = row.dataset.metricValue    || '';
        document.getElementById('issueAffectedPages').value  = row.dataset.affectedPages  || '';
        document.getElementById('issueResolvedLabel').value  = row.dataset.resolvedLabel  || '';
        document.getElementById('issueResolvedValue').value  = row.dataset.resolvedValue  || '';
        document.getElementById('issuePriority').value       = row.dataset.priority       || 'normal';
        document.getElementById('issueShowOnProject').checked  = row.dataset.showOnProject === '1';
        document.getElementById('issueCategory').value       = row.dataset.categoryId     || '';
        document.getElementById('issueTargetPage').value     = row.dataset.targetPageId   || '';
        document.getElementById('issueAssignee').value       = row.dataset.assigneeId     || '';
    }
    openModal('issueModal');
}

async function submitIssue(e) {
    e.preventDefault();
    const id   = document.getElementById('issueId').value;
    const data = {
        project_id:     window.APP.projectId,
        title:          document.getElementById('issueTitle').value,
        description:    document.getElementById('issueDescription').value,
        status:         document.getElementById('issueStatus').value,
        priority:       document.getElementById('issuePriority').value,
        category_id:    document.getElementById('issueCategory').value || null,
        target_page_id: document.getElementById('issueTargetPage').value || null,
        assignee_id:    document.getElementById('issueAssignee').value || null,
        metric_label:   document.getElementById('issueMetricLabel').value || null,
        metric_value:   document.getElementById('issueMetricValue').value !== '' ? parseInt(document.getElementById('issueMetricValue').value) : null,
        affected_pages: document.getElementById('issueAffectedPages').value !== '' ? parseInt(document.getElementById('issueAffectedPages').value) : null,
        resolved_label: document.getElementById('issueResolvedLabel').value || null,
        resolved_value: document.getElementById('issueResolvedValue').value !== '' ? parseInt(document.getElementById('issueResolvedValue').value) : null,
        show_on_project: document.getElementById('issueShowOnProject').checked ? 1 : 0,
    };
    try {
        if (_issueMode === 'edit' && id) {
            await apiRequest('api/issues.php?id=' + id, 'PUT', data);
            showToast('Sorun güncellendi');
        } else {
            await apiRequest('api/issues.php', 'POST', data);
            showToast('Sorun eklendi');
        }
        closeModal('issueModal');
        setTimeout(() => location.reload(), 400);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function updateIssuePriority(id, priority) {
    const priorityColors = {
        dusuk: 'text-slate-400', normal: 'text-blue-500',
        yuksek: 'text-orange-500', kritik: 'text-red-600 font-semibold'
    };
    try {
        await apiRequest('api/issues.php?id=' + id, 'PUT', { priority });
        // Dropdown rengini güncelle
        const row = document.getElementById('issue-' + id);
        const sel = row?.querySelector('select[onchange*="updateIssuePriority"]');
        if (sel) {
            Object.values(priorityColors).join(' ').split(' ').forEach(c => c && sel.classList.remove(c));
            (priorityColors[priority] || '').split(' ').forEach(c => c && sel.classList.add(c));
        }
        showToast('Öncelik güncellendi');
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function updateIssueStatus(id, status) {
    try {
        await apiRequest('api/issues.php?id=' + id, 'PUT', { status });
        // Satırı yeniden renklendir
        const row = document.getElementById('issue-' + id);
        const bgMap = { beklemede:'bg-red-50/40', cozuluyor:'bg-amber-50/40', cozuldu:'bg-emerald-50/30' };
        const borderMap = { beklemede:'border-red-200', cozuluyor:'border-amber-200', cozuldu:'border-emerald-200' };
        Object.values(bgMap).forEach(c => row.classList.remove(c));
        Object.values(borderMap).forEach(c => row.classList.remove(c));
        row.classList.add(bgMap[status], borderMap[status]);
        // Başlık üstü çizgi
        const titleEl = row.querySelector('.text-sm.font-medium');
        if (titleEl) {
            titleEl.classList.toggle('line-through', status === 'cozuldu');
            titleEl.classList.toggle('text-slate-400', status === 'cozuldu');
        }
        showToast('Durum güncellendi');
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function deleteIssue(id, title) {
    if (!confirm('"' + title + '" sorununu silmek istiyor musunuz?')) return;
    try {
        await apiRequest('api/issues.php?id=' + id, 'DELETE');
        document.getElementById('issue-' + id)?.remove();
        showToast('Sorun silindi');
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function toggleIssueDetail(id) {
    const detail = document.getElementById('issue-detail-' + id);
    if (!detail) return;
    const isHidden = detail.classList.contains('hidden');
    detail.classList.toggle('hidden', !isHidden);
    if (isHidden) { loadIssueAttachments(id); loadIssueProgress(id); }
}

async function loadIssueAttachments(id) {
    const container = document.getElementById('issue-attach-' + id);
    if (!container) return;
    try {
        const atts = await apiRequest('api/issue_attachments.php?issue_id=' + id, 'GET');
        if (!atts || atts.length === 0) {
            container.innerHTML = '<span class="text-xs text-slate-300">Ek yok</span>';
            return;
        }
        container.innerHTML = atts.map(a => {
            if (a.type === 'link') {
                return `<div class="flex items-center gap-1.5 mb-1">
                    <a href="${a.url}" target="_blank" class="text-xs text-brand-600 hover:underline">🔗 ${a.file_name || a.url}</a>
                    <button onclick="deleteIssueAttachment(${a.id},${id})" class="text-red-300 hover:text-red-500 text-xs">✕</button>
                </div>`;
            }
            return `<div class="flex items-center gap-1.5 mb-1">
                <a href="${a.file_path}" target="_blank" class="text-xs text-slate-600 hover:text-brand-600">📎 ${a.file_name}</a>
                <button onclick="deleteIssueAttachment(${a.id},${id})" class="text-red-300 hover:text-red-500 text-xs">✕</button>
            </div>`;
        }).join('');
    } catch {
        container.innerHTML = '';
    }
}

function showIssueUpload(id, type) {
    const container = document.getElementById('issue-upload-' + id);
    if (!container) return;
    container.classList.remove('hidden');
    if (type === 'link') {
        container.innerHTML = `<div class="flex gap-2">
            <input id="iu-url-${id}" type="url" placeholder="https://..." class="flex-1 px-2 py-1 border rounded text-xs focus:outline-none">
            <input id="iu-name-${id}" type="text" placeholder="Başlık (opsiyonel)" class="w-32 px-2 py-1 border rounded text-xs focus:outline-none">
            <button onclick="uploadIssueLink(${id})" class="px-2 py-1 bg-brand-600 text-white rounded text-xs">Ekle</button>
        </div>`;
    } else {
        container.innerHTML = `<div class="flex gap-2">
            <input id="iu-file-${id}" type="file" class="flex-1 text-xs">
            <button onclick="uploadIssueFile(${id})" class="px-2 py-1 bg-brand-600 text-white rounded text-xs">Yükle</button>
        </div>`;
    }
}

async function uploadIssueLink(id) {
    const url  = document.getElementById('iu-url-' + id)?.value.trim();
    const name = document.getElementById('iu-name-' + id)?.value.trim();
    if (!url) { showToast('URL gerekli', 'error'); return; }
    try {
        await apiRequest('api/issue_attachments.php?issue_id=' + id, 'POST', { issue_id: id, type: 'link', url, name: name||url });
        showToast('Link eklendi');
        document.getElementById('issue-upload-' + id).classList.add('hidden');
        loadIssueAttachments(id);
    } catch(err) { showToast(err.message,'error'); }
}

async function uploadIssueFile(id) {
    const fileInput = document.getElementById('iu-file-' + id);
    if (!fileInput?.files[0]) { showToast('Dosya seçin', 'error'); return; }
    const fd = new FormData();
    fd.append('issue_id', id);
    fd.append('type', 'file');
    fd.append('file', fileInput.files[0]);
    try {
        const res = await fetch('api/issue_attachments.php', { method:'POST', body:fd });
        const data = await res.json();
        if (data.error) throw new Error(data.error);
        showToast('Dosya yüklendi');
        document.getElementById('issue-upload-' + id).classList.add('hidden');
        loadIssueAttachments(id);
    } catch(err) { showToast(err.message,'error'); }
}

async function deleteIssueAttachment(attId, issueId) {
    if (!confirm('Bu eki silmek istiyor musunuz?')) return;
    try {
        await apiRequest('api/issue_attachments.php?id=' + attId, 'DELETE');
        loadIssueAttachments(issueId);
    } catch(err) { showToast(err.message,'error'); }
}

// ─── Issue İlerleme Geçmişi ──────────────────────────────────────
let _progressIssueId   = null;
let _progressMetricMax = 0;
let _progressLabel     = '';

function openProgressModal(issueId, label, metricMax) {
    _progressIssueId   = issueId;
    _progressMetricMax = metricMax;
    _progressLabel     = label;
    document.getElementById('progressIssueId').value     = issueId;
    document.getElementById('progressResolvedLabel').value = label || '';
    document.getElementById('progressResolvedValue').value = '';
    document.getElementById('progressNote').value          = '';
    document.getElementById('progressDate').value          = new Date().toISOString().slice(0,10);
    document.getElementById('progressMaxHint').textContent = metricMax ? 'Maks: ' + Number(metricMax).toLocaleString() : '';
    openModal('progressModal');
}

async function submitProgress(e) {
    e.preventDefault();
    const data = {
        action:          'add_progress',
        issue_id:        _progressIssueId,
        resolved_value:  parseInt(document.getElementById('progressResolvedValue').value) || 0,
        resolved_label:  document.getElementById('progressResolvedLabel').value || null,
        note:            document.getElementById('progressNote').value || null,
        recorded_at:     document.getElementById('progressDate').value,
    };
    try {
        await apiRequest('api/issues.php', 'POST', data);
        showToast('İlerleme kaydedildi');
        closeModal('progressModal');
        loadIssueProgress(_progressIssueId);
        // Progress bar'ı güncelle
        setTimeout(() => location.reload(), 600);
    } catch(err) { showToast(err.message, 'error'); }
}

async function loadIssueProgress(issueId) {
    const container = document.getElementById('issue-progress-' + issueId);
    if (!container) return;
    try {
        const rows = await apiRequest('api/issues.php?progress=1&issue_id=' + issueId, 'GET');
        if (!rows || rows.length === 0) {
            container.innerHTML = '<span class="text-xs text-slate-300">Henüz ilerleme kaydı yok</span>';
            return;
        }
        const issueEl  = document.getElementById('issue-' + issueId);
        const metricMax = parseInt(issueEl?.dataset.metricValue || 0);
        container.innerHTML = rows.map(r => {
            const pct = metricMax > 0 ? Math.min(100, Math.round(r.resolved_value / metricMax * 100)) : null;
            const barColor = pct === null ? 'bg-slate-300' : (pct >= 100 ? 'bg-emerald-500' : pct > 50 ? 'bg-amber-400' : 'bg-red-400');
            return `<div class="flex items-start gap-2 group">
                <div class="flex-shrink-0 w-1.5 h-1.5 rounded-full bg-brand-400 mt-1.5"></div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-xs font-semibold text-slate-700">${Number(r.resolved_value).toLocaleString()} ${r.resolved_label || ''}</span>
                        ${pct !== null ? `<div class="flex items-center gap-1.5"><div class="w-16 h-1.5 rounded-full bg-slate-200 overflow-hidden"><div class="h-full rounded-full ${barColor}" style="width:${pct}%"></div></div><span class="text-xs text-slate-400">%${pct}</span></div>` : ''}
                        <span class="text-xs text-slate-300 ml-auto">${r.recorded_at} · ${r.user_name || '—'}</span>
                        <button onclick="deleteIssueProgress(${r.id}, ${issueId})" class="opacity-0 group-hover:opacity-100 text-slate-300 hover:text-red-400 transition-opacity">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    ${r.note ? `<p class="text-xs text-slate-400 mt-0.5">${r.note}</p>` : ''}
                </div>
            </div>`;
        }).join('');
    } catch(err) {
        const container = document.getElementById('issue-progress-' + issueId);
        if(container) container.innerHTML = '<span class="text-xs text-red-400">Yüklenemedi</span>';
    }
}

async function deleteIssueProgress(progressId, issueId) {
    if (!confirm('Bu ilerleme kaydını silmek istiyor musunuz?')) return;
    try {
        await apiRequest('api/issues.php?progress_id=' + progressId, 'DELETE');
        showToast('Silindi');
        loadIssueProgress(issueId);
    } catch(err) { showToast(err.message, 'error'); }
}