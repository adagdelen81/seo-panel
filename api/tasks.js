
// \u2500\u2500 UI TERC\u0130H S\u0130STEM\u0130 (DB bazl\u0131) \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
var _uiPrefs = {}; // { pref_key: bool }

async function _loadUIPrefs(prefix) {
    // \u00d6nce window.APP.uiPrefs\u2019dan y\u00fckle (PHP server-side, s\u0131f\u0131r gecikme)
    if (window.APP && window.APP.uiPrefs && Object.keys(window.APP.uiPrefs).length > 0) {
        Object.assign(_uiPrefs, window.APP.uiPrefs);
        return;
    }
    // Fallback: API'den \u00e7ek
    try {
        var url = 'api/preferences.php' + (prefix ? '?prefix=' + encodeURIComponent(prefix) : '');
        var data = await apiRequest(url, 'GET');
        Object.assign(_uiPrefs, data);
    } catch(e) {}
}

async function _saveUIPref(key, value) {
    _uiPrefs[key] = value;
    try {
        await apiRequest('api/preferences.php', 'POST', { key: key, value: value ? 1 : 0 });
    } catch(e) {}
}

function _getPref(key, defaultVal) {
    return key in _uiPrefs ? _uiPrefs[key] : (defaultVal || false);
}

// tasks.js v3 \u2014 ct_reorder aktif
// tasks.js \u2014 G\u00f6rev y\u00f6netimi, yorumlar, ekler, milestone, cat-picker, task-data
// window.APP bootstrap objesi project.php taraf\u0131ndan sa\u011flan\u0131r

// projectId: window.APP.projectId (project.php taraf\u0131ndan tan\u0131mlan\u0131r)

const statusClassMap = {
    'beklemede': 'bg-slate-100 text-slate-700',
    'ilerliyor': 'bg-blue-100 text-blue-700',
    'durduruldu': 'bg-orange-100 text-orange-700',
    'iptal edildi': 'bg-red-100 text-red-700',
    'tamamland\u0131': 'bg-emerald-100 text-emerald-700'
};
const priorityClassMap = {
    'acil': 'bg-red-50 text-red-700',
    'orta': 'bg-amber-50 text-amber-700',
    'd\u00fc\u015f\u00fck': 'bg-green-50 text-green-700'
};

document.addEventListener('DOMContentLoaded', function() {
    function initAllTaskSortables() {
        const seen = new Set();
        // Hem class-based hem id-based se\u00e7
        const candidates = [
            ...Array.from(document.querySelectorAll('tbody.task-list-body, tbody.no-ms-sortable')),
            document.getElementById('taskList'),  // company_tasks fallback
        ].filter(Boolean);

        const allBodies = candidates.filter(el => {
            if (seen.has(el)) return false;
            seen.add(el);
            return true;
        });

        console.log('[Sortable] Found tbodies:', allBodies.length, allBodies.map(b => b.id || b.className));

        allBodies.forEach(function(tbody) {
            const s = new Sortable(tbody, {
                handle: '.handle',
                animation: 200,
                ghostClass: 'sortable-ghost',
                chosenClass: 'sortable-chosen',
                dragClass: 'sortable-drag',
                draggable: '.task-row',
                filter: '.task-detail',
                preventOnFilter: false,
                group: 'tasks',
                onEnd: async function(evt) {
                    const fromBody = evt.from;
                    const toBody   = evt.to;

                    if (fromBody !== toBody) {
                        const taskId  = parseInt(evt.item.dataset.id);
                        const toMsId  = toBody.dataset.milestoneId;
                        const newMsId = (toMsId && toMsId !== '0') ? parseInt(toMsId) : null;
                        const placeholder = toBody.querySelector('.ms-empty-placeholder');
                        if (placeholder) placeholder.style.display = 'none';
                        try {
                            await apiRequest('api/tasks.php?id=' + taskId, 'PUT', { milestone_id: newMsId });
                        } catch(err) {
                            showToast('Milestone g\u00fcncellenemedi', 'error');
                        }
                    }

                    const bodies = fromBody === toBody ? [fromBody] : [fromBody, toBody];
                    const items  = [];
                    bodies.forEach(function(b) {
                        Array.from(b.querySelectorAll('.task-row')).forEach(function(el, i) {
                            items.push({ id: parseInt(el.dataset.id), order: i });
                        });
                    });
                    try {
                        await apiRequest('api/tasks.php', 'POST', { action: 'reorder', items });
                    } catch(err) {
                        showToast('S\u0131ralama g\u00fcncellenemedi', 'error');
                    }
                }
            });
            console.log('[Sortable] Initialized on:', tbody.id || tbody.className);
        });
    }

    initAllTaskSortables();

    // open_task parametresi varsa o g\u00f6revi otomatik a\u00e7
    (function() {
        var params  = new URLSearchParams(window.location.search);
        var taskId  = params.get('open_task');
        if (!taskId) return;
        var row = document.querySelector('.task-row[data-id="' + taskId + '"]');
        if (!row) return;
        // Milestone kapal\u0131ysa \u00f6nce a\u00e7
        var ms = row.closest('.milestone-block[data-ms-id]');
        if (ms) {
            var body = document.getElementById('ms-tasks-' + ms.dataset.msId);
            if (body && body.classList.contains('hidden')) toggleMilestone(parseInt(ms.dataset.msId));
        }
        // G\u00f6reve scroll ve detay\u0131 a\u00e7
        setTimeout(function() {
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
            var detailRow = document.getElementById('detail-' + taskId);
            if (detailRow && detailRow.classList.contains('hidden')) {
                detailRow.classList.remove('hidden');
                loadAttachments(parseInt(taskId));
                loadComments(parseInt(taskId));
            }
        }, 300);
    })();
});


function toggleTaskDetail(taskId, event) {
    // \u0130nteraktif elementlere t\u0131kland\u0131ysa toggle'\u0131 engelle
    if (event.target.closest('button, select, a, input, textarea, label, .task-title, .duration-badge, .inline-select')) return;

    const detailRow = document.getElementById('detail-' + taskId);
    if (!detailRow) return;
    const isHidden = detailRow.classList.contains('hidden');

    document.querySelectorAll('.task-detail').forEach(el => {
        if (el.id !== 'detail-' + taskId) el.classList.add('hidden');
    });

    if (isHidden) {
        detailRow.classList.remove('hidden');
        loadAttachments(taskId);
        loadComments(taskId);
        loadTaskData(taskId);
    } else {
        detailRow.classList.add('hidden');
    }
}

async function updateCategoryField(taskId, selectEl) {
    const value = selectEl.value;
    const opt   = selectEl.options[selectEl.selectedIndex];
    const color = opt ? opt.dataset.color : '';
    // Dot rengini g\u00fcncelle
    const dot = selectEl.parentElement?.querySelector('span.rounded-full');
    const label = selectEl.parentElement?.querySelector('span.inline-flex');
    if (dot) dot.style.background = color || '#94a3b8';
    if (label) {
        const textNode = label.childNodes[1];
        if (textNode) textNode.textContent = opt ? opt.textContent : '\u2014';
    }
    await updateTaskField(taskId, 'category_id', value, null);
}


// DOM \u00fczerinde durum g\u00fcncelle \u2014 sayfa yenilemesiz
function _updateTaskStatusDOM(taskId, newStatus) {
    var row = document.querySelector('.task-row[data-id="' + taskId + '"]');
    if (!row) return;

    // Select elementi g\u00fcncelle
    var sel = row.querySelector('select.inline-select');
    if (sel && sel.name !== 'priority') {
        sel.value = newStatus;
        sel.className = 'inline-select text-xs font-medium rounded-full px-2.5 py-1 border-0 cursor-pointer focus:ring-2 focus:ring-brand-500 ' + (statusClassMap[newStatus] || '');
    }

    // inline-style ile \u00e7al\u0131\u015fan status badge (DB renk sistemi)
    var badge = row.querySelector('.status-badge-inline');
    if (badge) {
        // Varsa inline stil g\u00fcncelle \u2014 basit g\u00f6rsel g\u00fcncelleme
        badge.textContent = newStatus;
    }

    // Tamamland\u0131 ise sat\u0131r\u0131 solukla\u015ft\u0131r
    if (newStatus === 'tamamland\u0131') {
        row.classList.add('opacity-60');
    } else {
        row.classList.remove('opacity-60');
    }

    // Milestone ilerleme \u00e7ubu\u011funu g\u00fcncelle
    _updateMilestoneProgress(row);
}

function _updateMilestoneProgress(taskRow) {
    var msBlock = taskRow.closest('.milestone-block');
    if (!msBlock) return;
    var allRows  = msBlock.querySelectorAll('.task-row');
    var doneRows = msBlock.querySelectorAll('.task-row.opacity-60');
    var total    = allRows.length;
    var done     = Array.from(allRows).filter(function(r) {
        var sel = r.querySelector('select.inline-select');
        return sel && sel.value === 'tamamland\u0131';
    }).length;
    if (!total) return;
    var pct = Math.round(done / total * 100);
    var bar = msBlock.querySelector('.ms-progress-bar');
    var pctEl = msBlock.querySelector('.ms-progress-pct');
    var doneEl = msBlock.querySelector('.ms-done-count');
    if (bar) bar.style.width = pct + '%';
    if (pctEl) pctEl.textContent = pct + '%';
    if (doneEl) doneEl.textContent = done + '/' + total;
}

async function updateTaskField(taskId, field, value, selectEl) {
    try {
        const data = {};
        data[field] = value;
        await apiRequest('api/tasks.php?id=' + taskId, 'PUT', data);
        showToast('G\u00fcncellendi');

        // DOM'da yerinde g\u00fcncelle \u2014 sayfa yenileme yok
        if (field === 'status') {
            _updateTaskStatusDOM(taskId, value);
            return;
        }
        if (field === 'priority') {
            if (selectEl) {
                selectEl.className = 'inline-select text-xs font-medium rounded-full px-2.5 py-1 border-0 cursor-pointer focus:ring-2 focus:ring-brand-500 ' + (priorityClassMap[value] || '');
            }
            return;
        }
        if (field === 'category_id' || field === 'assignee_id') {
            // Bu alanlar daha karma\u015f\u0131k \u2014 hafif yenileme
            setTimeout(() => location.reload(), 400);
            return;
        }
        if (selectEl) {
            selectEl.className = 'inline-select text-xs font-medium rounded-full px-2.5 py-1 border-0 cursor-pointer focus:ring-2 focus:ring-brand-500 ';
        }
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function submitEditProject(e) {
    e.preventDefault();
    const gscEl      = document.getElementById('editGscEnabled');
    const gscUrlEl   = document.getElementById('editGscSiteUrl');
    const data = {
        name:        document.getElementById('editProjectName').value,
        description: document.getElementById('editProjectDesc').value,
        website:     document.getElementById('editProjectWebsite').value,
        company_id:  document.getElementById('editProjectClient').value,
    };
    if (gscEl)    data.gsc_enabled  = gscEl.checked ? 1 : 0;
    if (gscUrlEl) data.gsc_site_url = gscUrlEl.value.trim();
    try {
        await apiRequest('api/projects.php?id=' + projectId, 'PUT', data);
        showToast('Proje g\u00fcncellendi');
        setTimeout(() => location.reload(), 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// Modal a\u00e7\u0131l\u0131nca Ay alan\u0131n\u0131 otomatik doldur
document.addEventListener('DOMContentLoaded', function() {
    const openBtn = document.querySelector('[onclick*="createTaskModal"]');
    if (openBtn) {
        openBtn.addEventListener('click', function() {
const cs = window.APP.contractStart;
            if (!cs) return;
            const diffDays = Math.floor((new Date() - new Date(cs)) / 86400000);
            const autoM = Math.max(1, Math.floor(diffDays / 30) + 1);
            const inp = document.getElementById('createWorkMonth');
            if (inp && !inp.value) {
                inp.value = autoM;
                const hint = document.getElementById('autoMonthHint');
                if (hint) hint.textContent = '(otomatik)';
            }
        });
    }
});

function openCreateTask(milestoneId, targetPageId) {
    openModal('createTaskModal');
    const msel = document.getElementById('createMilestoneId');
    if (msel && milestoneId) msel.value = milestoneId;
    const tsel = document.getElementById('createTargetPageId');
    if (tsel) {
        tsel.value = targetPageId || '';
        // Se\u00e7ili ise highlight
        if (targetPageId) {
            tsel.classList.add('ring-2', 'ring-brand-400');
            setTimeout(() => tsel.classList.remove('ring-2', 'ring-brand-400'), 2000);
        }
    }
}

async function submitCreateTask(e) {
    e.preventDefault();
    const f = e.target;
const contractStartProject = window.APP.contractStart;
    function calcAutoMonth() {
        if (!contractStartProject) return null;
        const start = new Date(contractStartProject);
        const now = new Date();
        const diffDays = Math.floor((now - start) / (1000 * 60 * 60 * 24));
        return Math.max(1, Math.floor(diffDays / 30) + 1);
    }
    const monthInput = document.getElementById('createWorkMonth');
    const workMonth = (monthInput && monthInput.value) ? parseInt(monthInput.value) : calcAutoMonth();
    const data = {
        title: f.title.value,
        description: f.description.value,
        project_id: projectId,
        category_id: f.category_id.value || null,
        subcategory_id: document.getElementById('createSubcategoryId')?.value || null,
        priority: f.priority.value,
        status: f.status.value,
        due_date: f.due_date.value || null,
        assignee_id: f.assignee_id.value || null,
        target_page_id: f.target_page_id.value || null,
        work_month: workMonth,
        milestone_id: document.getElementById('createMilestoneId')?.value || null,
    };
    try {
        await apiRequest('api/tasks.php', 'POST', data);
        showToast('G\u00f6rev olu\u015fturuldu');
        setTimeout(() => location.reload(), 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function editTask(task) {
    document.getElementById('editTaskId').value = task.id;
    document.getElementById('editTitle').value = task.title;
    document.getElementById('editDescription').value = task.description || '';
    document.getElementById('editCategory').value = task.category_id || '';
    updateModalSubcats('editSubcategoryWrap', 'editSubcategoryId', task.category_id);
    if (task.subcategory_id) { setTimeout(function(){ document.getElementById('editSubcategoryId').value = task.subcategory_id; }, 10); }
    document.getElementById('editPriority').value = task.priority;
    document.getElementById('editStatus').value = task.status;
    document.getElementById('editDueDate').value = task.due_date ? task.due_date.split('T')[0] : '';
    const editCompAt = document.getElementById('editCompletedAt');
    if (editCompAt) editCompAt.value = task.completed_at ? task.completed_at.split('T')[0] : '';
    const editDur = document.getElementById('editDurationMinutes');
    if (editDur) editDur.value = task.duration_minutes || '';
    document.getElementById('editAssignee').value = task.assignee_id || '';

    // Hedef sayfa \u2014 Choices.js varsa onunla set et
    document.getElementById('editTargetPage').value = task.target_page_id || '';
    if (_editChoices) _editChoices.setChoiceByValue(task.target_page_id ? String(task.target_page_id) : '');

    const editWorkMonth = document.getElementById('editWorkMonth');
    if (editWorkMonth) editWorkMonth.value = task.work_month || '';

    // Milestone \u2014 Choices.js varsa onunla set et
    const editMsId = document.getElementById('editMilestoneId');
    if (editMsId) editMsId.value = task.milestone_id || '';
    if (_editMsChoices) _editMsChoices.setChoiceByValue(task.milestone_id ? String(task.milestone_id) : '');

    openModal('editTaskModal');
}

async function submitEditTask(e) {
    e.preventDefault();
    const f = e.target;
    const id = document.getElementById('editTaskId').value;
    const editWM = document.getElementById('editWorkMonth');
    const data = {
        title: f.title.value,
        description: f.description.value,
        category_id: f.category_id.value || null,
        subcategory_id: document.getElementById('editSubcategoryId')?.value || null,
        priority: f.priority.value,
        status: f.status.value,
        due_date: f.due_date.value || null,
        completed_at: document.getElementById('editCompletedAt')?.value || null,
        assignee_id: f.assignee_id.value || null,
        target_page_id: f.target_page_id.value || null,
        work_month: editWM ? (editWM.value || null) : null,
        milestone_id: document.getElementById('editMilestoneId')?.value || null,
        duration_minutes: document.getElementById('editDurationMinutes')?.value || null,
    };
    try {
        await apiRequest('api/tasks.php?id=' + id, 'PUT', data);
        showToast('G\u00f6rev g\u00fcncellendi');
        closeModal('editTaskModal');
        var titleEl = document.querySelector('.task-row[data-id="' + id + '"] .task-title');
        if (titleEl) titleEl.textContent = data.title;
        if (data.status) _updateTaskStatusDOM(parseInt(id), data.status);
        setTimeout(() => location.reload(), 1000);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function deleteTask(id) {
    try {
        await apiRequest('api/tasks.php?id=' + id, 'DELETE');
        showToast('G\u00f6rev silindi');
        var row = document.querySelector('.task-row[data-id="' + id + '"]');
        var detailRow = document.getElementById('detail-' + id);
        if (row) {
            row.style.transition = 'opacity 0.2s';
            row.style.opacity = '0';
            setTimeout(function() {
                var msBlock = row ? row.closest('.milestone-block') : null;
                if (row) row.remove();
                if (detailRow) detailRow.remove();
                if (msBlock) _updateMilestoneProgress(msBlock);
            }, 200);
        }
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function cloneTask(id) {
    try {
        await apiRequest('api/tasks.php', 'POST', { action: 'clone', task_id: id });
        showToast('G\u00f6rev klonland\u0131');
        setTimeout(() => location.reload(), 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// --- Attachments ---
// \u2500\u2500 Son Kontrol \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
// \u2500\u2500 A\u00e7\u0131klama d\u00fczenleme \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
function toggleDescEdit(taskId) {
    const view = document.getElementById('desc-view-' + taskId);
    const edit = document.getElementById('desc-edit-' + taskId);
    if (!view || !edit) return;
    const isHidden = edit.classList.contains('hidden');
    view.classList.toggle('hidden', isHidden);
    edit.classList.toggle('hidden', !isHidden);
    if (isHidden) {
        const ta = document.getElementById('desc-textarea-' + taskId);
        if (ta) { ta.focus(); ta.setSelectionRange(ta.value.length, ta.value.length); }
    }
}

async function saveDescription(taskId) {
    const ta = document.getElementById('desc-textarea-' + taskId);
    if (!ta) return;
    const val = ta.value;
    try {
        await apiRequest('api/tasks.php?id=' + taskId, 'PUT', { description: val });
        const view = document.getElementById('desc-view-' + taskId);
        if (view) {
            view.innerHTML = val
                ? val.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/\n/g,'<br>')
                : '<span class="text-slate-400 italic">A\u00e7\u0131klama eklenmemi\u015f</span>';
        }
        toggleDescEdit(taskId);
        showToast('A\u00e7\u0131klama g\u00fcncellendi');
    } catch(e) { showToast(e.message || 'Kaydedilemedi', 'error'); }
}

async function toggleSeoApproved(taskId, btn) {
    const current = btn.getAttribute('data-approved') === '1';
    const newVal  = current ? 0 : 1;
    try {
        await apiRequest('api/tasks.php?id=' + taskId, 'PUT', { seo_approved: newVal });
        btn.setAttribute('data-approved', newVal ? '1' : '0');
        btn.title = newVal ? 'Onayland\u0131 \u2014 kald\u0131rmak i\u00e7in t\u0131kla' : 'Son kontrol\u00fc onayla';
        if (newVal) {
            btn.className = 'w-6 h-6 rounded flex items-center justify-center mx-auto transition-all bg-emerald-500 text-white hover:bg-emerald-600';
        } else {
            btn.className = 'w-6 h-6 rounded flex items-center justify-center mx-auto transition-all border-2 border-slate-300 text-transparent hover:border-emerald-400';
        }
        showToast(newVal ? 'Son kontrol onayland\u0131 \u2713' : 'Onay kald\u0131r\u0131ld\u0131');
    } catch(e) { showToast(e.message, 'error'); }
}

// \u2500\u2500 Yorumlar \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
const __commentFiles = {}; // taskId \u2192 FileList

document.addEventListener('change', function(e) {
    if (!e.target.classList.contains('comment-file-input')) return;
    const taskId  = e.target.getAttribute('data-task-id');
    const files   = Array.from(e.target.files);
    __commentFiles[taskId] = (__commentFiles[taskId] || []).concat(files);
    renderFileChips(taskId);
});

function renderFileChips(taskId) {
    const container = document.getElementById('comment-files-' + taskId);
    if (!container) return;
    const files = __commentFiles[taskId] || [];
    container.innerHTML = files.map((f, i) => `
        <span class="inline-flex items-center gap-1 text-xs bg-slate-100 text-slate-600 px-2 py-0.5 rounded-full">
            ${escHtml(f.name.length > 16 ? f.name.slice(0,14)+'\u2026' : f.name)}
            <button type="button" onclick="removeCommentFile(${taskId}, ${i})" class="text-slate-400 hover:text-red-500 ml-0.5">\u00d7</button>
        </span>`).join('');
}

function removeCommentFile(taskId, idx) {
    __commentFiles[taskId] = (__commentFiles[taskId] || []).filter((_, i) => i !== idx);
    renderFileChips(taskId);
}

async function loadComments(taskId) {
    const container = document.getElementById('comments-' + taskId);
    if (!container) return;
    try {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const res  = await fetch('api/task_comments.php?task_id=' + taskId, { headers: { 'X-CSRF-Token': csrf } });
        const comments = await res.json();

        // G\u00f6r\u00fcld\u00fc olarak i\u015faretle
        fetch('api/task_comments.php', {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ task_id: taskId })
        }).then(() => {
            // Badge'i hemen gizle
            const badge = document.getElementById('unread-badge-' + taskId);
            if (badge) { badge.classList.add('hidden'); badge.classList.remove('inline-flex'); }
            // Milestone badge'ini g\u00fcncelle
            if (typeof updateMsBadgeForTask === "function") updateMsBadgeForTask(taskId);
        });

        if (!Array.isArray(comments) || comments.length === 0) {
            container.innerHTML = '<p class="text-xs text-slate-400 italic">Hen\u00fcz yorum yok</p>';
            return;
        }
        container.innerHTML = comments.map(cm => renderComment(cm)).join('');
    } catch(e) {
        container.innerHTML = '<p class="text-xs text-red-400 italic">Yorumlar y\u00fcklenemedi</p>';
    }
}

function getInitials(name) {
    return (name || '?').split(' ').map(w => w[0]).join('').substring(0,2).toUpperCase();
}

function avatarColor(name) {
    const colors = [
        ['#3b82f6','#1d4ed8'], ['#8b5cf6','#6d28d9'], ['#ec4899','#be185d'],
        ['#f59e0b','#b45309'], ['#10b981','#047857'], ['#ef4444','#b91c1c'],
        ['#06b6d4','#0e7490'], ['#f97316','#c2410c'],
    ];
    let h = 0; for (let c of (name||'')) h = (h*31 + c.charCodeAt(0)) & 0xffff;
    const [bg, border] = colors[h % colors.length];
    return { bg, border };
}

function renderComment(cm, replyTarget) {
    const isSeo       = ['admin','staff'].includes(cm.user_role);
    const displayName = cm.user_display_name || cm.user_name || '?';
    const initials    = getInitials(displayName);
    const { bg, border } = avatarColor(displayName);

    const dt = new Date(cm.created_at.replace(' ','T'));
    const dateStr = dt.toLocaleDateString('tr-TR',{day:'2-digit',month:'2-digit',year:'numeric'})
                  + ' ' + dt.toLocaleTimeString('tr-TR',{hour:'2-digit',minute:'2-digit'});

    // Al\u0131nt\u0131 (yan\u0131tla)
    let quoteHtml = '';
    if (cm.reply_to && cm.reply_to_body) {
        const quoteName = cm.reply_to_display_name || cm.reply_to_name || '';
        const quoteBody = cm.reply_to_body.length > 80 ? cm.reply_to_body.substring(0,80)+'\u2026' : cm.reply_to_body;
        quoteHtml = `<div class="mb-2 px-2 py-1.5 rounded-lg border-l-2 ${isSeo ? 'border-white/40 bg-white/10' : 'border-brand-300 bg-brand-50'} text-xs">
            <span class="font-semibold ${isSeo ? 'text-white/80' : 'text-brand-600'}">${escHtml(quoteName)}</span>
            <p class="${isSeo ? 'text-white/70' : 'text-slate-500'} mt-0.5 leading-relaxed">${escHtml(quoteBody)}</p>
        </div>`;
    }

    // Ekler
    let attachHtml = '';
    if (cm.attachments && cm.attachments.length > 0) {
        attachHtml = '<div class="flex flex-wrap gap-1.5 mt-2">' + cm.attachments.map(att => {
            const mime = att.mime_type || '';
            const url  = att.file_path;
            if (mime.startsWith('image/')) {
                return `<a href="${escHtml(url)}" target="_blank" onclick="event.stopPropagation()">
                    <img src="${escHtml(url)}" class="max-h-36 max-w-[200px] rounded-xl object-cover cursor-zoom-in shadow-sm" loading="lazy">
                </a>`;
            } else if (mime.startsWith('video/')) {
                return `<video src="${escHtml(url)}" controls class="max-h-44 max-w-[280px] rounded-xl shadow-sm" preload="metadata" onclick="event.stopPropagation()"></video>`;
            } else {
                return `<a href="${escHtml(url)}" target="_blank" onclick="event.stopPropagation()"
                    class="inline-flex items-center gap-1.5 text-xs px-2.5 py-1.5 rounded-lg font-medium ${isSeo ? 'bg-white/15 text-white hover:bg-white/25' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'} transition-colors">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    ${escHtml(att.file_name)}
                </a>`;
            }
        }).join('') + '</div>';
    }

    const canDelete = window.APP.isSeoTeam || window.APP.userId === cm.user_id;

    // SEO: sa\u011fda mavi, M\u00fc\u015fteri: solda beyaz/gri
    if (isSeo) {
        return `<div class="flex flex-col items-end gap-0.5 group">
            <div class="flex items-end gap-2 flex-row-reverse max-w-[82%]">
                <div class="w-7 h-7 rounded-full flex-shrink-0 flex items-center justify-center text-white text-xs font-bold shadow-sm" style="background:${bg};border:2px solid ${border}">
                    ${initials}
                </div>
                <div class="flex flex-col items-end gap-1">
                    <div class="flex items-center gap-2 flex-row-reverse">
                        <span class="text-xs font-semibold text-brand-600">${escHtml(displayName)}</span>
                        <span class="text-xs text-slate-400">${dateStr}</span>
                        <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                            <button onclick="event.stopPropagation(); startReplyBtn(this)" data-task="${cm.task_id}" data-id="${cm.id}" data-name="${escHtml(displayName).replace(/"/g,'&quot;')}" data-body="${escHtml(cm.body).replace(/"/g,'&quot;')}"
                                class="text-xs text-slate-400 hover:text-brand-500 px-1.5 py-0.5 rounded transition-colors flex items-center gap-0.5">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                Yan\u0131tla
                            </button>
                            ${canDelete ? `<button onclick="event.stopPropagation(); deleteComment(${cm.id}, ${cm.task_id})" class="text-xs text-slate-300 hover:text-red-400 px-1 py-0.5 rounded transition-colors">\u2715</button>` : ''}
                        </div>
                    </div>
                    <div class="bg-brand-600 text-white px-3.5 py-2.5 rounded-2xl rounded-tr-sm shadow-md">
                        ${quoteHtml}
                        <p class="text-sm whitespace-pre-wrap leading-relaxed" style="overflow-wrap:anywhere">${escHtml(cm.body)}</p>
                        ${attachHtml}
                    </div>
                </div>
            </div>
        </div>`;
    } else {
        return `<div class="flex flex-col items-start gap-0.5 group">
            <div class="flex items-end gap-2 max-w-[82%]">
                <div class="w-7 h-7 rounded-full flex-shrink-0 flex items-center justify-center text-white text-xs font-bold shadow-sm" style="background:${bg};border:2px solid ${border}">
                    ${initials}
                </div>
                <div class="flex flex-col items-start gap-1">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold text-slate-600">${escHtml(displayName)}</span>
                        <span class="text-xs text-slate-400">${dateStr}</span>
                        <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                            <button onclick="event.stopPropagation(); startReplyBtn(this)" data-task="${cm.task_id}" data-id="${cm.id}" data-name="${escHtml(displayName).replace(/"/g,'&quot;')}" data-body="${escHtml(cm.body).replace(/"/g,'&quot;')}"
                                class="text-xs text-slate-400 hover:text-brand-500 px-1.5 py-0.5 rounded transition-colors flex items-center gap-0.5">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                Yan\u0131tla
                            </button>
                            ${canDelete ? `<button onclick="event.stopPropagation(); deleteComment(${cm.id}, ${cm.task_id})" class="text-xs text-slate-300 hover:text-red-400 px-1 py-0.5 rounded transition-colors">\u2715</button>` : ''}
                        </div>
                    </div>
                    <div class="bg-white border border-slate-200 text-slate-800 px-3.5 py-2.5 rounded-2xl rounded-tl-sm shadow-sm">
                        ${quoteHtml}
                        <p class="text-sm whitespace-pre-wrap leading-relaxed" style="overflow-wrap:anywhere">${escHtml(cm.body)}</p>
                        ${attachHtml}
                    </div>
                </div>
            </div>
        </div>`;
    }
}

async function submitComment(taskId) {
    const textarea  = document.getElementById('comment-input-' + taskId);
    const body      = textarea ? textarea.value.trim() : '';
    if (!body) { showToast('Yorum bo\u015f olamaz', 'error'); return; }

    const csrf    = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const fd      = new FormData();
    fd.append('task_id', taskId);
    fd.append('body', body);
    // reply_to
    const replyId = textarea.dataset.replyTo;
    if (replyId) fd.append('reply_to', replyId);
    const files = __commentFiles[taskId] || [];
    files.forEach(f => fd.append('files[]', f));

    try {
        const res  = await fetch('api/task_comments.php', { method:'POST', headers:{'X-CSRF-Token':csrf}, body:fd });
        const json = await res.json();
        if (json.error) { showToast(json.error, 'error'); return; }

        textarea.value = '';
        delete textarea.dataset.replyTo;
        cancelReply(taskId);
        __commentFiles[taskId] = [];
        renderFileChips(taskId);

        const container = document.getElementById('comments-' + taskId);
        if (container) {
            const placeholder = container.querySelector('p.italic');
            if (placeholder) placeholder.remove();
            container.insertAdjacentHTML('beforeend', renderComment(json));
            container.lastElementChild.scrollIntoView({ behavior:'smooth', block:'nearest' });
        }
    } catch(e) { showToast('Yorum g\u00f6nderilemedi', 'error'); }
}

function startReplyBtn(btn) {
    const taskId    = parseInt(btn.dataset.task);
    const commentId = parseInt(btn.dataset.id);
    const name      = btn.dataset.name;
    const body      = btn.dataset.body;
    startReply(taskId, commentId, name, body);
}

function startReply(taskId, commentId, name, body) {
    const textarea = document.getElementById('comment-input-' + taskId);
    if (!textarea) return;
    textarea.dataset.replyTo = commentId;
    textarea.focus();

    // Mevcut \u00f6nizlemeyi kald\u0131r
    cancelReply(taskId);

    // Yan\u0131tla \u00f6nizlemesi
    const preview = document.createElement('div');
    preview.id = 'reply-preview-' + taskId;
    preview.className = 'flex items-start gap-2 px-3 py-2 bg-brand-50 border border-brand-200 rounded-lg text-xs';
    const short = body.length > 60 ? body.substring(0,60) + '\u2026' : body;
    preview.innerHTML = `
        <div class="flex-1 min-w-0">
            <span class="font-semibold text-brand-600">${escHtml(name)}</span>
            <span class="text-slate-500 ml-1">${escHtml(short)}</span>
        </div>
        <button onclick="event.stopPropagation(); cancelReply(${taskId})" class="text-slate-400 hover:text-red-500 flex-shrink-0">\u2715</button>`;
    textarea.parentNode.insertBefore(preview, textarea);
}

function cancelReply(taskId) {
    const el = document.getElementById('reply-preview-' + taskId);
    if (el) el.remove();
    const ta = document.getElementById('comment-input-' + taskId);
    if (ta) delete ta.dataset.replyTo;
}

async function deleteComment(commentId, taskId) {
    if (!confirm('Bu yorum silinsin mi?')) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    try {
        await apiRequest('api/task_comments.php?id=' + commentId, 'DELETE');
        showToast('Yorum silindi');
        loadComments(taskId);
    } catch(e) { showToast(e.message, 'error'); }
}

async function loadAttachments(taskId) {
    const container = document.getElementById('attachments-' + taskId);
    if (!container) return;
    try {
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
        const res = await fetch('api/attachments.php?task_id=' + taskId, {
            headers: { 'X-CSRF-Token': csrfToken }
        });
        const attachments = await res.json();
        if (!Array.isArray(attachments) || attachments.length === 0) {
            container.innerHTML = '<p class="text-xs text-slate-400 italic">Hen\u00fcz ek eklenmemi\u015f</p>';
            return;
        }
        container.innerHTML = attachments.map(att => {
            const icon = att.type === 'link' ? linkIcon() : fileIcon(att.file_name);
            const name = att.file_name || att.url || 'Dosya';
            const href = att.type === 'link' ? att.url : (att.file_path ? (att.file_path.startsWith('/') || att.file_path.startsWith('http') ? att.file_path : '/' + att.file_path) : '');
            const target = att.type === 'link' ? ' target="_blank" rel="noopener"' : ' target="_blank"';
            const size = att.file_size ? ' <span class="text-slate-400">(' + formatSize(att.file_size) + ')</span>' : '';
            const mime = att.mime_type || '';
            const ext = (att.file_name || '').split('.').pop().toLowerCase();
            const isImage = mime.startsWith('image/') || ['jpg','jpeg','png','gif','webp'].includes(ext);
            const isVideo = mime.startsWith('video/') || ['mp4','webm','mov','avi'].includes(ext);

            if (isImage) {
                return `<div class="relative group rounded-xl overflow-hidden border border-slate-200 hover:border-slate-300 transition-colors">
                    <a href="${href}" target="_blank" onclick="event.stopPropagation()">
                        <img src="${href}" class="w-full max-h-48 object-cover cursor-zoom-in" loading="lazy" alt="${escHtml(name)}">
                    </a>
                    <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/50 to-transparent px-2 py-1.5 flex items-center justify-between opacity-0 group-hover:opacity-100 transition-opacity">
                        <span class="text-xs text-white truncate">${escHtml(name)}</span>
                        <button onclick="event.stopPropagation(); deleteAttachment(${att.id}, ${taskId})" class="p-1 text-white/70 hover:text-red-400 rounded transition-colors" title="Sil">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>`;
            }

            if (isVideo) {
                return `<div class="relative group rounded-xl overflow-hidden border border-slate-200">
                    <video src="${href}" controls class="w-full max-h-48 rounded-xl" preload="metadata" onclick="event.stopPropagation()"></video>
                    <div class="flex items-center justify-between gap-2 px-2 py-1.5 bg-slate-50">
                        <span class="text-xs text-slate-600 truncate">${escHtml(name)}</span>
                        <button onclick="event.stopPropagation(); deleteAttachment(${att.id}, ${taskId})" class="p-1 text-slate-400 hover:text-red-500 rounded transition-colors" title="Sil">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>`;
            }

            return `<div class="flex items-center justify-between gap-2 p-2 rounded-lg bg-white border border-slate-200 hover:border-slate-300 transition-colors group">
                <a href="${escHtml(href)}"${target} class="flex items-center gap-2 min-w-0 flex-1 text-xs text-slate-700 hover:text-brand-600 transition-colors" onclick="event.stopPropagation()">
                    ${icon}
                    <span class="truncate">${escHtml(name)}</span>${size}
                </a>
                <button onclick="event.stopPropagation(); deleteAttachment(${att.id}, ${taskId})" class="opacity-0 group-hover:opacity-100 p-1 text-slate-400 hover:text-red-500 rounded transition-all" title="Sil">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>`;
        }).join('');
    } catch (err) {
        container.innerHTML = '<p class="text-xs text-red-500">Ekler y\u00fcklenemedi</p>';
    }
}

function fileIcon(name) {
    const ext = (name || '').split('.').pop().toLowerCase();
    const colors = { pdf: 'text-red-500', xlsx: 'text-green-600', xls: 'text-green-600', csv: 'text-green-600', doc: 'text-blue-600', docx: 'text-blue-600', zip: 'text-amber-600' };
    const color = colors[ext] || 'text-slate-500';
    return `<svg class="w-4 h-4 flex-shrink-0 ${color}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>`;
}

function linkIcon() {
    return `<svg class="w-4 h-4 flex-shrink-0 text-brand-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>`;
}

function formatSize(bytes) {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / 1048576).toFixed(1) + ' MB';
}

function escHtml(s) {
    const d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
}

function openAttachFileModal(taskId) {
    document.getElementById('attachFileTaskId').value = taskId;
    document.getElementById('attachFileInput').value = '';
    openModal('attachFileModal');
}

function openAttachLinkModal(taskId) {
    document.getElementById('attachLinkTaskId').value = taskId;
    document.getElementById('attachLinkUrl').value = '';
    document.getElementById('attachLinkName').value = '';
    openModal('attachLinkModal');
}

async function submitAttachFile(e) {
    e.preventDefault();
    const form = e.target;
    const taskId = document.getElementById('attachFileTaskId').value;
    const fileInput = document.getElementById('attachFileInput');

    if (!fileInput.files.length) return;

    const formData = new FormData();
    formData.append('task_id', taskId);
    formData.append('type', 'file');
    formData.append('file', fileInput.files[0]);

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    const btn = document.getElementById('attachFileBtn');
    btn.textContent = 'Y\u00fckleniyor...';
    btn.disabled = true;

    try {
        const res = await fetch('api/attachments.php?task_id=' + taskId, {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrfToken },
            body: formData
        });
        const json = await res.json();
        if (!res.ok) throw new Error(json.error || 'Y\u00fckleme ba\u015far\u0131s\u0131z');
        showToast('Dosya y\u00fcklendi');
        closeModal('attachFileModal');
        loadAttachments(taskId);
    } catch (err) {
        showToast(err.message, 'error');
    } finally {
        btn.textContent = 'Y\u00fckle';
        btn.disabled = false;
    }
}

async function submitAttachLink(e) {
    e.preventDefault();
    const taskId = document.getElementById('attachLinkTaskId').value;
    const url = document.getElementById('attachLinkUrl').value;
    const name = document.getElementById('attachLinkName').value;

    const formData = new FormData();
    formData.append('task_id', taskId);
    formData.append('type', 'link');
    formData.append('url', url);
    formData.append('file_name', name || url);

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    try {
        const res = await fetch('api/attachments.php?task_id=' + taskId, {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrfToken },
            body: formData
        });
        const json = await res.json();
        if (!res.ok) throw new Error(json.error || 'Ekleme ba\u015far\u0131s\u0131z');
        showToast('Link eklendi');
        closeModal('attachLinkModal');
        loadAttachments(taskId);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function deleteAttachment(id, taskId) {
    if (!confirm('Bu eki silmek istedi\u011finize emin misiniz?')) return;
    try {
        await apiRequest('api/attachments.php?id=' + id, 'DELETE');
        showToast('Ek silindi');
        loadAttachments(taskId);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// --- Target Pages ---
async function submitCreateTargetPage(e) {
    e.preventDefault();
    const f = e.target;
    const data = {
        project_id: projectId,
        url: f.url.value,
        keyword: f.keyword.value,
        group_id: f.group_id.value || null,
    };
    try {
        await apiRequest('api/target_pages.php', 'POST', data);
        showToast('Hedef sayfa eklendi');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function editTargetPage(tp) {
    document.getElementById('editTargetPageId').value = tp.id;
    document.getElementById('editTargetPageUrl').value = tp.url;
    document.getElementById('editTargetPageKeyword').value = tp.keyword;
    const groupSelect = document.getElementById('editTargetPageGroup');
    if (groupSelect) groupSelect.value = tp.group_id || '';
    openModal('editTargetPageModal');
}

async function submitEditTargetPage(e) {
    e.preventDefault();
    const id = document.getElementById('editTargetPageId').value;
    const groupSelect = document.getElementById('editTargetPageGroup');
    const data = {
        url: document.getElementById('editTargetPageUrl').value,
        keyword: document.getElementById('editTargetPageKeyword').value,
        group_id: groupSelect ? (groupSelect.value || null) : null,
    };
    try {
        await apiRequest('api/target_pages.php?id=' + id, 'PUT', data);
        showToast('Hedef sayfa g\u00fcncellendi');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function deleteTargetPage(id) {
    try {
        await apiRequest('api/target_pages.php?id=' + id, 'DELETE');
        showToast('Hedef sayfa silindi');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// --- Groups ---
function toggleGroup(groupId) {
    const content = document.getElementById('groupContent-' + groupId);
    const chevron = document.getElementById('groupChevron-' + groupId);
    if (!content) return;
    const isHidden = content.classList.contains('hidden');
    if (isHidden) {
        content.classList.remove('hidden');
        if (chevron) chevron.style.transform = 'rotate(0deg)';
    } else {
        content.classList.add('hidden');
        if (chevron) chevron.style.transform = 'rotate(-90deg)';
    }
}

async function submitCreateGroup(e) {
    e.preventDefault();
    const f = e.target;
    const data = {
        project_id: projectId,
        name: f.name.value,
    };
    try {
        await apiRequest('api/target_page_groups.php', 'POST', data);
        showToast('Grup olu\u015fturuldu');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function editGroup(group) {
    document.getElementById('editGroupId').value = group.id;
    document.getElementById('editGroupName').value = group.name;
    openModal('editGroupModal');
}

async function submitEditGroup(e) {
    e.preventDefault();
    const id = document.getElementById('editGroupId').value;
    const data = {
        name: document.getElementById('editGroupName').value,
    };
    try {
        await apiRequest('api/target_page_groups.php?id=' + id, 'PUT', data);
        showToast('Grup g\u00fcncellendi');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function deleteGroup(id) {
    try {
        await apiRequest('api/target_page_groups.php?id=' + id, 'DELETE');
        showToast('Grup silindi');
        setTimeout(() => { window.location.href = 'project.php?id=' + projectId + '&tab=pages'; }, 500);
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// --- Drag-and-drop for target pages within groups ---
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.tp-sortable').forEach(function(tbody) {
        new Sortable(tbody, {
            handle: '.handle',
            animation: 200,
            ghostClass: 'sortable-ghost',
            chosenClass: 'sortable-chosen',
            dragClass: 'sortable-drag',
            group: 'target-pages',
            filter: '.tp-empty-placeholder',
            onAdd: function(evt) {
                const placeholder = evt.to.querySelector('.tp-empty-placeholder');
                if (placeholder) placeholder.remove();
            },
            onEnd: async function(evt) {
                const fromGroupId = evt.from.dataset.groupId;
                const toGroupId = evt.to.dataset.groupId;
                const allItems = [];
                [evt.from, evt.to].forEach(function(container) {
                    const gId = container.dataset.groupId;
                    Array.from(container.querySelectorAll('.tp-row')).forEach(function(el, i) {
                        allItems.push({
                            id: parseInt(el.dataset.id),
                            order: i,
                            group_id: gId === '0' ? null : parseInt(gId),
                        });
                    });
                });
                try {
                    await apiRequest('api/target_pages.php', 'POST', { action: 'reorder', items: allItems });
                    if (evt.from !== evt.to) {
                        setTimeout(() => location.reload(), 300);
                    }
                } catch (err) {
                    showToast('S\u0131ralama g\u00fcncellenemedi', 'error');
                }
            }
        });
    });
});

// ---

// --- G\u00f6rev S\u00fcresi Inline Edit ---
var _durPopup = null;

function openDurationEdit(taskId, currentVal) {
    closeDurationEdit();
    var badge = document.getElementById('dur-badge-' + taskId);
    if (!badge) return;

    var popup = document.createElement('div');
    popup.id  = 'dur-popup';
    popup.className = 'fixed z-50 bg-white border border-slate-200 rounded-xl shadow-lg p-3 flex items-center gap-2';
    popup.style.cssText = 'min-width:160px';
    popup.onclick = function(e) { e.stopPropagation(); };

    var input = document.createElement('input');
    input.type = 'number';
    input.min  = '1';
    input.placeholder = 'Dakika';
    input.value = currentVal || '';
    input.className = 'w-20 px-2 py-1 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-500';

    var label = document.createElement('span');
    label.textContent = 'dk';
    label.className = 'text-xs text-slate-400';

    var btn = document.createElement('button');
    btn.textContent = '\u2713';
    btn.className = 'px-2 py-1 text-xs font-bold text-white bg-brand-600 hover:bg-brand-700 rounded-lg transition-colors';
    btn.onclick = function() { saveDuration(taskId, input.value); };

    input.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') saveDuration(taskId, input.value);
        if (e.key === 'Escape') closeDurationEdit();
    });

    popup.appendChild(input);
    popup.appendChild(label);
    popup.appendChild(btn);
    document.body.appendChild(popup);
    _durPopup = popup;

    // Pozisyon \u2014 badge'in alt\u0131na, scroll'u hesaba kat
    var rect = badge.getBoundingClientRect();
    popup.style.top  = (rect.bottom + window.scrollY + 6) + 'px';
    popup.style.left = Math.min(rect.left + window.scrollX, window.innerWidth - 200) + 'px';
    popup.style.position = 'absolute';
    document.body.style.position = 'relative';
    input.focus();
    input.select();
}

function closeDurationEdit() {
    if (_durPopup) { _durPopup.remove(); _durPopup = null; }
}

async function saveDuration(taskId, val) {
    closeDurationEdit();
    var minutes = val === '' ? null : parseInt(val);
    try {
        await apiRequest('api/tasks.php?id=' + taskId, 'PUT', { duration_minutes: minutes });
        // Badge g\u00fcncelle
        var badge = document.getElementById('dur-badge-' + taskId);
        if (badge) {
            var span = badge.querySelector('span');
            if (span) span.textContent = minutes ? minutes + ' dk' : '\u2014';
            if (minutes) badge.classList.remove('text-slate-400');
        }
        showToast('S\u00fcre kaydedildi');
    } catch(e) {
        showToast('Kaydedilemedi', 'error');
    }
}

document.addEventListener('click', function() { closeDurationEdit(); });

// --- Okunmam\u0131\u015f Yorum Bildirimleri ---
(function initUnreadPolling() {
    var _projectId = window.APP.projectId;
    var _csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // Milestone \u2192 g\u00f6rev listesi haritas\u0131 (badge toplam\u0131 i\u00e7in)
    var _msTaskMap = {};
    document.querySelectorAll('.milestone-block[data-ms-id]').forEach(function(ms) {
        var msId = ms.dataset.msId;
        var taskIds = Array.from(ms.querySelectorAll('.task-row[data-id]')).map(function(r) { return parseInt(r.dataset.id); });
        _msTaskMap[msId] = taskIds;
    });

    function updateBadges(counts) {
        // G\u00f6rev badge'leri
        document.querySelectorAll('.unread-badge').forEach(function(badge) {
            var taskId = badge.id.replace('unread-badge-', '');
            var count  = counts[taskId] || 0;
            if (count > 0) {
                badge.querySelector('.badge-count').textContent = count;
                badge.classList.remove('hidden');
                badge.classList.add('inline-flex');
            } else {
                badge.classList.add('hidden');
                badge.classList.remove('inline-flex');
            }
        });

        // Milestone badge'leri
        document.querySelectorAll('.ms-unread-badge').forEach(function(badge) {
            var msId = badge.id.replace('ms-unread-', '');
            var taskIds = _msTaskMap[msId] || [];
            var total = taskIds.reduce(function(sum, tid) { return sum + (counts[tid] || 0); }, 0);
            if (total > 0) {
                var taskCount = taskIds.filter(function(tid) { return (counts[tid] || 0) > 0; }).length;
                badge.querySelector('.ms-badge-count').textContent = total;
                badge.classList.remove('hidden');
                badge.classList.add('inline-flex');
            } else {
                badge.classList.add('hidden');
                badge.classList.remove('inline-flex');
            }
        });
    }

    function fetchUnread() {
        fetch('api/task_comments.php?unread_counts=1&project_id=' + _projectId, {
            headers: { 'X-CSRF-Token': _csrf }
        })
        .then(function(r) { return r.json(); })
        .then(function(data) { if (data.counts) updateBadges(data.counts); })
        .catch(function() {});
    }

    // \u0130lk y\u00fckleme
    fetchUnread();
    // 30 saniyede bir kontrol
    setInterval(fetchUnread, 30000);

    // Global: bir g\u00f6rev okundu\u011funda milestone badge g\u00fcncelle
    window.updateMsBadgeForTask = function(taskId) {
        setTimeout(fetchUnread, 500);
    };
})();

// --- Milestone Toggle (localStorage haf\u0131zal\u0131) ---
var _msStorageKey = 'ms_hidden_' + (window.APP ? window.APP.projectId : 'project');

function _getMsHidden() {
    try { return JSON.parse(localStorage.getItem(_msStorageKey) || '[]'); } catch(e) { return []; }
}
function _setMsHidden(arr) {
    localStorage.setItem(_msStorageKey, JSON.stringify(arr));
}

function _applyMsState(msId, hidden) {
    var tasks  = document.getElementById('ms-tasks-' + msId);
    var btn    = document.getElementById('toggle-btn-' + msId);
    var knob   = document.getElementById('toggle-knob-' + msId);
    if (tasks) tasks.classList.toggle('hidden', hidden);
    if (btn)   btn.style.background = hidden ? 'rgba(255,255,255,0.15)' : 'rgba(255,255,255,0.35)';
    if (knob)  knob.classList.toggle('translate-x-4', !hidden);
    if (knob)  knob.classList.toggle('translate-x-0.5', hidden);
}

// --- Milestone Tamamland\u0131 Toggle ---
// \u2500\u2500 Milestone Klonlama \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
function openCloneMilestoneModal(msId, title) {
    document.getElementById('cloneMsSourceId').value = msId;
    document.getElementById('cloneMsTitle').value = title + ' (Kopya)';
    openModal('cloneMilestoneModal');
    setTimeout(() => document.getElementById('cloneMsTitle').select(), 100);
}

async function submitCloneMilestone() {
    const srcId = document.getElementById('cloneMsSourceId').value;
    const title = document.getElementById('cloneMsTitle').value.trim();
    if (!title) { alert('Ba\u015fl\u0131k gereklidir'); return; }
    try {
        const res = await apiRequest('api/milestones.php?action=clone', 'POST', { milestone_id: parseInt(srcId), title });
        showToast(res.task_count + ' g\u00f6revle birlikte klonland\u0131');
        closeModal('cloneMilestoneModal');
        setTimeout(() => location.reload(), 600);
    } catch(e) { showToast(e.message, 'error'); }
}

// \u2500\u2500 Toplu Hedef Sayfa De\u011fi\u015ftirme \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
var _bulkMsId = null;
var _bulkChoices = null;

function openBulkTargetPageModal(msId) {
    _bulkMsId = msId;
    // G\u00f6rev listesini doldur
    const taskList = document.getElementById('bulkTaskList');
    const rows = document.querySelectorAll('#ms-block-' + msId + ' .task-row');
    taskList.innerHTML = '';
    if (rows.length === 0) {
        taskList.innerHTML = "<p class='text-xs text-slate-400 text-center py-3'>Bu milestone\u2019da g\u00f6rev yok</p>";
    } else {
        rows.forEach(function(row) {
            const id = row.dataset.id;
            const titleEl = row.querySelector('.task-title, td .font-medium, td:nth-child(2) span, td:nth-child(2)');
            const title = titleEl ? titleEl.textContent.trim() : 'G\u00f6rev #' + id;
            const div = document.createElement('label');
            div.className = 'flex items-center gap-2 px-2 py-1.5 rounded hover:bg-slate-50 cursor-pointer';
            div.innerHTML = '<input type="checkbox" class="bulk-task-cb rounded" value="' + id + '" checked> <span class="text-xs text-slate-700 truncate">' + title + '</span>';
            taskList.appendChild(div);
        });
    }
    // Modal\u0131 do\u011frudan a\u00e7
    const modal = document.getElementById('bulkTargetPageModal');
    modal.classList.remove('hidden');
    setTimeout(function() { modal.classList.add('modal-active'); }, 10);
    setTimeout(function() {
        var el = document.getElementById('bulkTargetPageSelect');
        if (el && !el._bulkChoices) {
            el._bulkChoices = new Choices(el, {
                searchEnabled: true,
                searchPlaceholderValue: 'URL veya anahtar kelime ara...',
                itemSelectText: '',
                noResultsText: 'Sonu\u00e7 bulunamad\u0131',
                shouldSort: false,
                allowHTML: false,
            });
        }
    }, 50);
}

function toggleSelectAllBulk() {
    const cbs = document.querySelectorAll('.bulk-task-cb');
    const allChecked = Array.from(cbs).every(cb => cb.checked);
    cbs.forEach(cb => cb.checked = !allChecked);
    document.getElementById('selectAllBulkBtn').textContent = allChecked ? 'T\u00fcm\u00fcn\u00fc Se\u00e7' : 'Se\u00e7imi Kald\u0131r';
}

async function submitBulkTargetPage() {
    const tpVal = document.getElementById('bulkTargetPageSelect').value;
    const selected = Array.from(document.querySelectorAll('.bulk-task-cb:checked')).map(cb => cb.value);
    if (selected.length === 0) { alert('En az bir g\u00f6rev se\u00e7in'); return; }
    try {
        await Promise.all(selected.map(id =>
            apiRequest('api/tasks.php?id=' + id, 'PUT', { target_page_id: tpVal || null })
        ));
        showToast(selected.length + ' g\u00f6rev g\u00fcncellendi');
        closeModal('bulkTargetPageModal');
        setTimeout(() => location.reload(), 600);
    } catch(e) { showToast(e.message, 'error'); }
}

// \u2500\u2500 G\u00f6rev Ba\u015fl\u0131\u011f\u0131 Inline Edit \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
function startInlineEditTitle(span, taskId) {
    if (span.querySelector('input')) return; // zaten edit modunda
    const original = span.textContent.trim();
    const w = Math.max(span.offsetWidth, 160);

    const input = document.createElement('input');
    input.type = 'text';
    input.value = original;
    input.className = 'task-title-input font-medium text-slate-900 bg-white border border-brand-400 rounded px-1 focus:outline-none focus:ring-2 focus:ring-brand-500';
    input.style.width = Math.min(w + 40, 420) + 'px';
    input.style.fontSize = 'inherit';

    span.textContent = '';
    span.appendChild(input);
    input.focus();
    input.select();

    async function save() {
        const val = input.value.trim();
        if (!val || val === original) {
            span.textContent = original;
            return;
        }
        try {
            await apiRequest('api/tasks.php?id=' + taskId, 'PUT', { title: val });
            span.textContent = val;
            showToast('Ba\u015fl\u0131k g\u00fcncellendi');
        } catch(e) {
            span.textContent = original;
            showToast('Hata: ' + e.message, 'error');
        }
    }

    input.addEventListener('blur', save);
    input.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') { e.preventDefault(); input.blur(); }
        if (e.key === 'Escape') { input.removeEventListener('blur', save); span.textContent = original; }
    });
}

// Kategori se\u00e7ilince alt kategori dropdown'\u0131 g\u00fcncelle (modal i\u00e7in)
function updateModalSubcats(wrapId, selectId, catId) {
    var wrap = document.getElementById(wrapId);
    var sel  = document.getElementById(selectId);
    if (!wrap || !sel) return;
    var cat = _categoriesData.find(function(c){ return c.id === parseInt(catId); });
    if (!cat || !cat.subcategories.length) { wrap.classList.add('hidden'); sel.value = ''; return; }
    wrap.classList.remove('hidden');
    sel.innerHTML = '<option value="">Alt kategori se\u00e7in (opsiyonel)</option>';
    cat.subcategories.forEach(function(s) {
        sel.innerHTML += '<option value="'+s.id+'">'+escHtml(s.name)+'</option>';
    });
}

// \u2500\u2500 Kategori / Alt Kategori Se\u00e7ici \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
var _catPickerTaskId = null;
var _categoriesData = window.APP.categories;

function openCatPicker(taskId, currentCatId, currentSubId) {
    _catPickerTaskId = taskId;
    var popup = document.getElementById('catPickerPopup');
    var list  = document.getElementById('catPickerList');
    
    // Tree view HTML olu\u015ftur
    var html = '<div class="py-1">';
    html += '<button onclick="selectCat('+taskId+', null, null)" class="w-full text-left px-3 py-2 text-xs text-slate-400 hover:bg-slate-50 transition-colors">\u2014 Kategori yok</button>';
    
    _categoriesData.forEach(function(cat) {
        var isCatSel = cat.id === currentCatId;
        html += '<div>';
        html += '<button onclick="'+(cat.subcategories.length ? 'toggleCatNode(\'node-'+cat.id+'\')' : 'selectCat('+taskId+','+cat.id+',null)')+'" ';
        html += 'class="w-full text-left px-3 py-2 text-xs font-medium flex items-center gap-2 hover:bg-slate-50 transition-colors '+(isCatSel&&!currentSubId?'bg-indigo-50 text-indigo-700':'text-slate-700')+'">';
        html += '<span class="w-2 h-2 rounded-full flex-shrink-0" style="background:'+cat.color+'"></span>';
        html += cat.name;
        if (cat.subcategories.length) {
            html += '<svg class="w-3 h-3 text-slate-400 ml-auto transition-transform" id="chev-'+cat.id+'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>';
        }
        html += '</button>';
        
        if (cat.subcategories.length) {
            html += '<div id="node-'+cat.id+'" class="'+(isCatSel?'':'hidden')+'">';
            // Ana kategoriyi se\u00e7 (alt kategorisiz)
            html += '<button onclick="selectCat('+taskId+','+cat.id+',null)" class="w-full text-left pl-8 pr-3 py-1.5 text-xs text-slate-500 hover:bg-slate-50 flex items-center gap-1.5 '+(isCatSel&&!currentSubId?'text-indigo-600 font-medium':'')+'">'+
                '<span class="text-slate-300 text-base leading-none">\u25cb</span> Genel (alt kategori yok)</button>';
            cat.subcategories.forEach(function(sub) {
                var isSubSel = isCatSel && sub.id === currentSubId;
                html += '<button onclick="selectCat('+taskId+','+cat.id+','+sub.id+')" ';
                html += 'class="w-full text-left pl-8 pr-3 py-1.5 text-xs flex items-center gap-1.5 hover:bg-slate-50 transition-colors '+(isSubSel?'text-indigo-600 font-medium bg-indigo-50/50':'text-slate-600')+'">';
                html += '<span class="text-slate-300">\u2514</span> '+escHtml(sub.name);
                html += '</button>';
            });
            html += '</div>';
        }
        html += '</div>';
    });
    html += '</div>';
    list.innerHTML = html;
    
    // Pozisyon
    var cell = document.getElementById('cat-cell-'+taskId);
    if (cell) {
        var rect = cell.getBoundingClientRect();
        popup.style.visibility = 'hidden';
        popup.classList.remove('hidden');
        var popupH = popup.offsetHeight;
        var popupW = popup.offsetWidth;
        popup.classList.add('hidden');
        popup.style.visibility = '';

        var spaceBelow = window.innerHeight - rect.bottom;
        var spaceAbove = rect.top;
        var top, left;

        // fixed pozisyon \u2014 scrollY ekleme
        if (spaceBelow < popupH + 8 && spaceAbove > spaceBelow) {
            top = Math.max(4, rect.top - popupH - 4);
        } else {
            top = rect.bottom + 4;
            if (top + popupH > window.innerHeight - 8) {
                top = Math.max(4, window.innerHeight - popupH - 8);
            }
        }

        left = rect.left;
        if (left + popupW > window.innerWidth - 8) {
            left = window.innerWidth - popupW - 8;
        }
        left = Math.max(8, left);

        popup.style.top  = top + 'px';
        popup.style.left = left + 'px';
    }
    popup.classList.remove('hidden');
    
    // D\u0131\u015far\u0131 t\u0131klay\u0131nca kapat
    setTimeout(function() {
        document.addEventListener('click', _closeCatPickerOnOutside, {once: true});
    }, 10);
}

function toggleCatNode(nodeId) {
    var node = document.getElementById(nodeId);
    if (!node) return;
    var chevId = 'chev-' + nodeId.replace('node-','');
    var chev = document.getElementById(chevId);
    node.classList.toggle('hidden');
    if (chev) chev.style.transform = node.classList.contains('hidden') ? '' : 'rotate(180deg)';
}

function _closeCatPickerOnOutside(e) {
    var popup = document.getElementById('catPickerPopup');
    if (popup && !popup.contains(e.target)) closeCatPicker();
}

function closeCatPicker() {
    document.getElementById('catPickerPopup').classList.add('hidden');
    document.removeEventListener('click', _closeCatPickerOnOutside);
}

async function selectCat(taskId, catId, subId) {
    closeCatPicker();
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    var res = await fetch('api/tasks.php?id=' + taskId, {
        method: 'PUT',
        headers: {'Content-Type':'application/json','X-CSRF-Token':csrf},
        body: JSON.stringify({category_id: catId, subcategory_id: subId})
    });
    var d = await res.json();
    if (d.success) {
        showToast('Kategori g\u00fcncellendi');
        // G\u00f6rsel g\u00fcncelle
        var cell = document.getElementById('cat-cell-'+taskId);
        if (cell) {
            var cat = catId ? _categoriesData.find(function(c){ return c.id===catId; }) : null;
            var sub = (cat && subId) ? cat.subcategories.find(function(s){ return s.id===subId; }) : null;
            var html = '';
            if (cat) {
                html += '<span class="inline-flex items-center gap-1.5 text-xs text-slate-700 font-medium cursor-pointer select-none pointer-events-none">';
                html += '<span class="w-2 h-2 rounded-full flex-shrink-0" style="background:'+cat.color+'"></span>'+escHtml(cat.name)+'</span>';
                if (sub) html += '<span class="inline-flex items-center gap-1 text-xs text-slate-400 pointer-events-none pl-3"><span class="text-slate-300">\u2514</span> '+escHtml(sub.name)+'</span>';
            } else {
                html += '<span class="text-xs text-slate-300">\u2014</span>';
            }
            // T\u0131klama div'ini tekrar ekle
            html += '<div class="absolute inset-0 cursor-pointer" onclick="event.stopPropagation(); openCatPicker('+taskId+','+(catId||'null')+','+(subId||'null')+')"></div>';
            cell.innerHTML = html;
        }
    } else { showToast(d.error || 'Hata', 'error'); }
}

async function toggleMilestoneDone(msId, isDone) {
    try {
        await apiRequest('api/milestones.php?id=' + msId, 'PUT', { is_done: isDone });
        // Sayfay\u0131 yenile \u2014 ikon ve stil g\u00fcncellensin
        location.reload();
    } catch(e) {
        showToast('Kaydedilemedi', 'error');
    }
}

function toggleMilestone(msId) {
    var tasks = document.getElementById('ms-tasks-' + msId);
    if (!tasks) return;
    var isNowHidden = !tasks.classList.contains('hidden');
    _applyMsState(msId, isNowHidden);
    _saveUIPref('ms_open_' + msId, !isNowHidden);
    // Tamamlanm\u0131\u015f milestone: g\u00f6revleri lazy y\u00fckle
    if (!isNowHidden && tasks.dataset.done === '1' && !tasks.dataset.loaded) {
        tasks.dataset.loaded = '1'; _loadDoneMilestoneTasks(msId, tasks);
    }
}

async function _loadDoneMilestoneTasks(msId, container) {
    // Y\u00fckleniyor placeholder ekle
    container.innerHTML = '<div class="px-5 py-4 text-xs text-slate-400 flex items-center gap-2">'
        + '<svg class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>'
        + 'G\u00f6revler y\u00fckleniyor...</div>';
    try {
        var resp = await apiRequest('api/milestone_tasks.php?milestone_id=' + msId, 'GET');
        if (!resp || !resp.html) {
            container.innerHTML = '<p class="px-5 py-4 text-xs text-slate-400 italic">G\u00f6rev bulunamad\u0131</p>';
            return;
        }
        // renderTaskRow <tr> sat\u0131rlar\u0131 d\u00f6nd\u00fcr\u00fcyor, tablo yap\u0131s\u0131na sar
        container.innerHTML = '<div class="overflow-x-auto"><table class="w-full text-sm task-table" data-milestone="' + msId + '"><tbody>' + resp.html + '</tbody></table></div>';
        container.classList.remove('hidden');
    } catch(e) {
        container.innerHTML = '<p class="px-5 py-4 text-xs text-red-400">Y\u00fcklenemedi</p>';
        container.classList.remove('hidden');
    }
}


// applyUIPrefs'te lazy milestone de\u011ferlendir
async function submitCreateMilestone(e) {
    e.preventDefault();
    var phaseEl = document.getElementById('msFaseId');
    var phaseId = phaseEl ? (phaseEl.value || null) : null;
    try {
        var newMs = await apiRequest('api/milestones.php', 'POST', {
            project_id:  projectId,
            title:       document.getElementById('msTitle').value,
            description: document.getElementById('msDesc').value,
        });
        // Faz atama
        if (phaseId && newMs && newMs.milestone && newMs.milestone.id) {
            await apiRequest('api/phases.php?action=assign_ms', 'POST', {
                milestone_id: newMs.milestone.id,
                phase_id: parseInt(phaseId)
            });
        }
        showToast('Milestone olu\u015fturuldu');
        setTimeout(() => location.reload(), 500);
    } catch(err) { showToast(err.message, 'error'); }
}

function openEditMilestoneModal(ms) {
    document.getElementById('editMsId').value      = ms.id;
    document.getElementById('editMsTitle').value   = ms.title;
    document.getElementById('editMsDesc').value    = ms.description || '';
    document.getElementById('editMsDueDate').value = ms.due_date || '';
    openModal('editMilestoneModal');
}

async function submitEditMilestone(e) {
    e.preventDefault();
    const id = document.getElementById('editMsId').value;
    try {
        await apiRequest('api/milestones.php?id=' + id, 'PUT', {
            title:       document.getElementById('editMsTitle').value,
            due_date:    document.getElementById('editMsDueDate').value || null,
            description: document.getElementById('editMsDesc').value,
        });
        showToast('Milestone g\u00fcncellendi');
        setTimeout(() => location.reload(), 500);
    } catch(err) { showToast(err.message, 'error'); }
}

async function deleteMilestone(id) {
    try {
        await apiRequest('api/milestones.php?id=' + id, 'DELETE');
        showToast('Milestone silindi');
        setTimeout(() => location.reload(), 500);
    } catch(err) { showToast(err.message, 'error'); }
}

// ---

// \u2500\u2500 G\u00f6rev Verileri (Maddeler + Notlar) \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500

async function loadTaskData(taskId) {
    await Promise.all([loadTaskItems(taskId), loadTaskNotes(taskId)]);
}

async function loadTaskItems(taskId) {
    var container = document.getElementById('task-items-' + taskId);
    if (!container) return;
    try {
        var res = await fetch('api/task_items.php?task_id=' + taskId);
        var items = await res.json();
        renderTaskItems(taskId, items);
    } catch(e) { if(container) container.innerHTML = ''; }
}

function renderTaskItems(taskId, items) {
    var container = document.getElementById('task-items-' + taskId);
    if (!container) return;
    if (!items.length) { container.innerHTML = '<p class="text-xs text-slate-400 italic">Hen\u00fcz madde eklenmemi\u015f</p>'; return; }
    container.innerHTML = items.map(function(it) {
        var chkCls  = it.is_used ? 'text-emerald-500' : 'text-slate-300 opacity-0 group-hover/item:opacity-100';
        var chkSvg  = it.is_used
            ? '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M8 12l3 3 5-5"/></svg>'
            : '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/></svg>';
        return '<div class="flex items-start gap-1.5 py-0.5 group/item" data-item-id="'+it.id+'">' +
            '<span class="text-xs flex-1 leading-relaxed '+(it.is_used?'line-through text-slate-400':'text-slate-700')+'" id="ti-text-'+it.id+'">'+escHtml(it.content)+'</span>' +
            '<button onclick="toggleTaskItem('+taskId+','+it.id+','+(it.is_used?'false':'true')+')" class="flex-shrink-0 p-0.5 rounded-full '+chkCls+' transition-all mt-0.5" id="ti-chk-'+it.id+'">'+chkSvg+'</button>' +
            '<button onclick="deleteTaskItem('+taskId+','+it.id+')" class="flex-shrink-0 p-0.5 text-slate-300 hover:text-red-500 opacity-0 group-hover/item:opacity-100 transition-all mt-0.5"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>' +
            '</div>';
    }).join('');
}

function showItemInput(taskId) {
    var w = document.getElementById('item-input-'+taskId);
    if (!w) return;
    w.classList.remove('hidden');
    var ta = document.getElementById('item-textarea-'+taskId);
    if (ta) { ta.value=''; ta.focus(); }
}
function hideItemInput(taskId) { var w=document.getElementById('item-input-'+taskId); if(w) w.classList.add('hidden'); }

async function saveTaskItems(taskId) {
    var ta = document.getElementById('item-textarea-'+taskId);
    if (!ta || !ta.value.trim()) return;
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    var res = await fetch('api/task_items.php', { method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':csrf}, body: JSON.stringify({task_id:taskId, content:ta.value}) });
    var d = await res.json();
    if (d.success) { hideItemInput(taskId); loadTaskItems(taskId); showToast('Madde eklendi'); }
    else { showToast(d.error||'Hata','error'); }
}

async function toggleTaskItem(taskId, id, isUsed) {
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    await fetch('api/task_items.php?id='+id, { method:'PUT', headers:{'Content-Type':'application/json','X-CSRF-Token':csrf}, body:JSON.stringify({is_used:isUsed}) });
    var t=document.getElementById('ti-text-'+id), b=document.getElementById('ti-chk-'+id);
    if(t){ t.classList.toggle('line-through',isUsed); t.classList.toggle('text-slate-400',isUsed); t.classList.toggle('text-slate-700',!isUsed); }
    if(b){
        var cs='<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M8 12l3 3 5-5"/></svg>';
        var es='<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/></svg>';
        b.innerHTML=isUsed?cs:es;
        b.setAttribute('onclick','toggleTaskItem('+taskId+','+id+','+(isUsed?'false':'true')+')');
        if(isUsed){b.classList.remove('text-slate-300','opacity-0','group-hover/item:opacity-100');b.classList.add('text-emerald-500');}
        else{b.classList.remove('text-emerald-500');b.classList.add('text-slate-300','opacity-0','group-hover/item:opacity-100');}
    }
}

async function deleteTaskItem(taskId, id) {
    if(!confirm('Bu maddeyi silmek istiyor musunuz?')) return;
    var csrf=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')||'';
    var res=await fetch('api/task_items.php?id='+id,{method:'DELETE',headers:{'X-CSRF-Token':csrf}});
    var d=await res.json();
    if(d.success){
        document.querySelector('[data-item-id="'+id+'"]')?.remove();
        var c=document.getElementById('task-items-'+taskId);
        if(c&&!c.querySelector('[data-item-id]')) c.innerHTML='<p class="text-xs text-slate-400 italic">Hen\u00fcz madde eklenmemi\u015f</p>';
    }
}

async function loadTaskNotes(taskId) {
    var container=document.getElementById('task-notes-'+taskId);
    if(!container) return;
    try {
        var res=await fetch('api/task_notes.php?task_id='+taskId);
        var notes=await res.json();
        renderTaskNotes(taskId,notes);
    } catch(e){ if(container) container.innerHTML=''; }
}

function renderTaskNotes(taskId, notes) {
    var c=document.getElementById('task-notes-'+taskId);
    if(!c) return;
    if(!notes.length){ c.innerHTML='<p class="text-xs text-slate-400 italic">Hen\u00fcz not eklenmemi\u015f</p>'; return; }
    c.innerHTML=notes.map(function(n){
        var d=new Date(n.created_at).toLocaleDateString('tr-TR',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'});
        return '<div class="bg-amber-50/60 border border-amber-100 rounded-lg px-3 py-2 group/note" data-note-id="'+n.id+'">' +
            '<div class="flex items-center justify-between mb-1">' +
            '<span class="text-xs text-amber-700 font-medium">'+escHtml(n.user_name||'')+'</span>' +
            '<div class="flex items-center gap-1"><span class="text-xs text-amber-500">'+d+'</span>' +
            '<button onclick="deleteTaskNote('+taskId+','+n.id+')" class="p-0.5 text-slate-300 hover:text-red-500 opacity-0 group-hover/note:opacity-100 transition-all"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>' +
            '</div></div>' +
            '<p class="text-xs text-slate-700 leading-relaxed whitespace-pre-wrap">'+escHtml(n.content)+'</p></div>';
    }).join('');
}

function showNoteInput(taskId){ var w=document.getElementById('note-input-'+taskId); if(!w) return; w.classList.remove('hidden'); var ta=document.getElementById('note-textarea-'+taskId); if(ta){ta.value='';ta.focus();} }
function hideNoteInput(taskId){ var w=document.getElementById('note-input-'+taskId); if(w) w.classList.add('hidden'); }

async function saveTaskNote(taskId) {
    var ta=document.getElementById('note-textarea-'+taskId);
    if(!ta||!ta.value.trim()) return;
    var csrf=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')||'';
    var res=await fetch('api/task_notes.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({task_id:taskId,content:ta.value})});
    var d=await res.json();
    if(d.success){hideNoteInput(taskId);loadTaskNotes(taskId);showToast('Not eklendi');}
    else{showToast(d.error||'Hata','error');}
}

async function deleteTaskNote(taskId, id) {
    if(!confirm('Bu notu silmek istiyor musunuz?')) return;
    var csrf=document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')||'';
    var res=await fetch('api/task_notes.php?id='+id,{method:'DELETE',headers:{'X-CSRF-Token':csrf}});
    var d=await res.json();
    if(d.success){
        document.querySelector('[data-note-id="'+id+'"]')?.remove();
        var c=document.getElementById('task-notes-'+taskId);
        if(c&&!c.querySelector('[data-note-id]')) c.innerHTML='<p class="text-xs text-slate-400 italic">Hen\u00fcz not eklenmemi\u015f</p>';
    }
}

// ---

var STORAGE_KEY = 'lastTargetPageId_window.APP.projectId';
var _createChoices = null;
var _editChoices = null;

var _createMsChoices = null;
var _editMsChoices = null;

function makeChoices(el, placeholder) {
    return new Choices(el, {
        searchEnabled: true,
        searchPlaceholderValue: placeholder || 'Ara...',
        itemSelectText: '',
        noResultsText: 'Sonu\u00e7 bulunamad\u0131',
        shouldSort: false,
        allowHTML: false,
    });
}

function initTargetPageChoices() {
    var createEl = document.getElementById('createTargetPageId');
    if (createEl && !_createChoices) _createChoices = makeChoices(createEl, 'URL veya anahtar kelime ara...');

    var editEl = document.getElementById('editTargetPage');
    if (editEl && !_editChoices) _editChoices = makeChoices(editEl, 'URL veya anahtar kelime ara...');

    var createMsEl = document.getElementById('createMilestoneId');
    if (createMsEl && !_createMsChoices) _createMsChoices = makeChoices(createMsEl, 'Milestone ara...');

    var editMsEl = document.getElementById('editMilestoneId');
    if (editMsEl && !_editMsChoices) _editMsChoices = makeChoices(editMsEl, 'Milestone ara...');
}

// DOMContentLoaded'da bir kez init et
document.addEventListener('DOMContentLoaded', function() {
    initTargetPageChoices();
});

// openCreateTask patch \u2014 do\u011frudan fonksiyonu de\u011fi\u015ftir
var _origOpenCreateTask = window.openCreateTask;
window.openCreateTask = function(milestoneId, targetPageId) {
    _origOpenCreateTask(milestoneId, targetPageId);
    setTimeout(function() {
        if (!_createChoices) initTargetPageChoices();
        // Hedef sayfa \u2014 sadece targetPageId verilmi\u015fse set et, localStorage kullanma
        if (_createChoices) {
            _createChoices.setChoiceByValue(targetPageId ? String(targetPageId) : '');
        }
        // Milestone
        if (_createMsChoices && milestoneId) {
            _createMsChoices.setChoiceByValue(String(milestoneId));
        }
    }, 100);
};

// G\u00f6rev olu\u015fturulunca son se\u00e7ileni kaydet (art\u0131k kullan\u0131lm\u0131yor ama b\u0131rak\u0131yoruz)
var _origSubmitCreateTask = window.submitCreateTask;
window.submitCreateTask = function(e) {
    return _origSubmitCreateTask(e);
};

// Create modal a\u00e7\u0131l\u0131nca sadece choices init et \u2014 localStorage'dan se\u00e7im yapma
document.addEventListener('click', function(e) {
    var btn = e.target.closest('[onclick*="createTaskModal"]');
    if (btn) {
        setTimeout(function() {
            if (!_createChoices) initTargetPageChoices();
            // Site geneli olarak s\u0131f\u0131rla
            if (_createChoices) _createChoices.setChoiceByValue('');
        }, 100);
    }
});

// \u2500\u2500 FAZ Y\u00d6NET\u0130M\u0130 \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500

function openCreatePhaseModal() {
    var modal = document.getElementById('createPhaseModal');
    if (!modal) {
        modal = document.createElement('div');
        modal.id = 'createPhaseModal';
        modal.className = 'fixed inset-0 z-50 hidden modal-enter';
        modal.innerHTML = `
        <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('createPhaseModal')"></div>
        <div class="flex items-center justify-center min-h-full p-4">
            <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
                <div class="flex items-center justify-between mb-5">
                    <h3 class="text-lg font-semibold text-slate-900">Yeni Faz</h3>
                    <button onclick="closeModal('createPhaseModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Faz Ad\u0131 *</label>
                        <input type="text" id="phaseTitle" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="\u00d6rn: Faz 1 \u2014 Teknik SEO">
                    </div>
                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" onclick="closeModal('createPhaseModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">\u0130ptal</button>
                        <button type="button" onclick="submitCreatePhase()" class="px-4 py-2.5 text-sm font-medium text-white bg-slate-800 rounded-lg hover:bg-slate-900">Faz Olu\u015ftur</button>
                    </div>
                </div>
            </div>
        </div>`;
        document.body.appendChild(modal);
    }
    document.getElementById('phaseTitle').value = '';
    openModal('createPhaseModal');
    setTimeout(function() { document.getElementById('phaseTitle').focus(); }, 100);
}


function openCreateMilestoneForPhase(phaseId) {
    // Faz dropdown'unu ayarla
    var sel = document.getElementById('msFaseId');
    if (sel) sel.value = phaseId || '';
    openModal('createMilestoneModal');
}

async function submitCreatePhase() {
    var title = document.getElementById('phaseTitle').value.trim();
    if (!title) { showToast('Faz ad\u0131 gerekli', 'error'); return; }
    try {
        await apiRequest('api/phases.php', 'POST', { project_id: projectId, title: title });
        showToast('Faz olu\u015fturuldu');
        closeModal('createPhaseModal');
        setTimeout(function() { location.reload(); }, 500);
    } catch(e) { showToast(e.message, 'error'); }
}

function openEditPhaseModal(phaseId, title) {
    var modal = document.getElementById('editPhaseModal');
    if (!modal) {
        modal = document.createElement('div');
        modal.id = 'editPhaseModal';
        modal.className = 'fixed inset-0 z-50 hidden modal-enter';
        modal.innerHTML = `
        <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editPhaseModal')"></div>
        <div class="flex items-center justify-center min-h-full p-4">
            <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-md p-6">
                <div class="flex items-center justify-between mb-5">
                    <h3 class="text-lg font-semibold text-slate-900">Faz D\u00fczenle</h3>
                    <button onclick="closeModal('editPhaseModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
                </div>
                <div class="space-y-4">
                    <input type="hidden" id="editPhaseId">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Faz Ad\u0131 *</label>
                        <input type="text" id="editPhaseTitle" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" onclick="closeModal('editPhaseModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">\u0130ptal</button>
                        <button type="button" onclick="submitEditPhase()" class="px-4 py-2.5 text-sm font-medium text-white bg-slate-800 rounded-lg hover:bg-slate-900">Kaydet</button>
                    </div>
                </div>
            </div>
        </div>`;
        document.body.appendChild(modal);
    }
    document.getElementById('editPhaseId').value = phaseId;
    document.getElementById('editPhaseTitle').value = title;
    openModal('editPhaseModal');
}

async function submitEditPhase() {
    var id    = document.getElementById('editPhaseId').value;
    var title = document.getElementById('editPhaseTitle').value.trim();
    if (!title) { showToast('Faz ad\u0131 gerekli', 'error'); return; }
    try {
        await apiRequest('api/phases.php?id=' + id, 'PUT', { title: title });
        showToast('Faz g\u00fcncellendi');
        closeModal('editPhaseModal');
        setTimeout(function() { location.reload(); }, 500);
    } catch(e) { showToast(e.message, 'error'); }
}

async function deletePhase(id) {
    if (!confirm("Bu faz\u0131 silmek istedi\u011finize emin misiniz? \u0130\u00e7indeki milestone'lar faz atamas\u0131 kald\u0131r\u0131larak korunur.")) return;
    try {
        await apiRequest('api/phases.php?id=' + id, 'DELETE');
        showToast('Faz silindi');
        setTimeout(function() { location.reload(); }, 500);
    } catch(e) { showToast(e.message, 'error'); }
}

function togglePhase(phaseId) {
    var container = document.getElementById('phase-ms-' + phaseId);
    var btn       = document.getElementById('phase-toggle-btn-' + phaseId);
    var knob      = document.getElementById('phase-toggle-knob-' + phaseId);
    if (!container) return;
    var collapsed = container.classList.toggle('hidden');
    // Switch g\u00f6r\u00fcn\u00fcm\u00fc
    if (btn) {
        btn.classList.toggle('bg-indigo-400', !collapsed);
        btn.classList.toggle('bg-slate-200', collapsed);
    }
    if (knob) {
        knob.classList.toggle('translate-x-4', !collapsed);
    }
    // DB'ye kaydet
    _saveUIPref('phase_open_' + phaseId, !collapsed);
}

// Sayfa y\u00fcklenince DB'den tercihler ile milestone ve faz durumlar\u0131n\u0131 uygula
async function applyUIPrefs() {
    var prefix = 'ms_open_';
    await _loadUIPrefs(''); // T\u00fcm prefs'i y\u00fckle (ms_ ve phase_ dahil)

    // Milestone durumlar\u0131
    document.querySelectorAll('.milestone-block[data-ms-id]').forEach(function(block) {
        var msId  = block.dataset.msId;
        var isOpen = _getPref('ms_open_' + msId, false);
        _applyMsState(parseInt(msId), !isOpen);
        // A\u00e7\u0131k ve lazy ise y\u00fckle
        if (isOpen) {
            var tasksEl = document.getElementById('ms-tasks-' + msId);
            if (tasksEl && tasksEl.dataset.done === '1') {
                if (!tasksEl.dataset.loaded) { tasksEl.dataset.loaded = "1"; _loadDoneMilestoneTasks(msId, tasksEl); }
            }
        }
    });

    // Faz durumlar\u0131
    document.querySelectorAll('.phase-block[data-phase-id]').forEach(function(block) {
        var phaseId   = block.dataset.phaseId;
        var container = document.getElementById('phase-ms-' + phaseId);
        var btn       = document.getElementById('phase-toggle-btn-' + phaseId);
        var knob      = document.getElementById('phase-toggle-knob-' + phaseId);
        if (!container) return;
        var isOpen = _getPref('phase_open_' + phaseId, false);
        if (isOpen) {
            container.classList.remove('hidden');
            if (btn)  { btn.classList.add('bg-indigo-400'); btn.classList.remove('bg-slate-200'); }
            if (knob) knob.classList.add('translate-x-4');
        } else {
            container.classList.add('hidden');
            if (btn)  { btn.classList.remove('bg-indigo-400'); btn.classList.add('bg-slate-200'); }
            if (knob) knob.classList.remove('translate-x-4');
        }
    });
}

// Script y\u00fcklenir y\u00fcklenmez \u00e7al\u0131\u015ft\u0131r (flash \u00f6nlemek i\u00e7in)
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', applyUIPrefs);
} else {
    applyUIPrefs();
}

// Milestone Sortable (faz i\u00e7i + faz d\u0131\u015f\u0131)
(function initMilestoneSortable() {
    if (typeof Sortable === 'undefined') return;

    function bindContainer(container) {
        if (!container || container._msSortable) return;
        container._msSortable = true;
        Sortable.create(container, {
            group: 'phase-milestones',
            handle: '.ms-drag-handle',
            draggable: '.milestone-block',
            animation: 150,
            ghostClass: 'opacity-40',
            onEnd: async function(evt) {
                var fromPhaseId = evt.from.dataset.phaseId || null;
                var toPhaseId   = evt.to.dataset.phaseId   || null;
                var msId = parseInt(evt.item.dataset.msId);

                if (fromPhaseId !== toPhaseId) {
                    try {
                        await apiRequest('api/phases.php?action=assign_ms', 'POST', {
                            milestone_id: msId,
                            phase_id: toPhaseId ? parseInt(toPhaseId) : null
                        });
                    } catch(e) { showToast('Faz atama hatas\u0131', 'error'); }
                }

                var containers = [evt.from, evt.to];
                for (var i = 0; i < containers.length; i++) {
                    var c = containers[i];
                    var order = Array.from(c.querySelectorAll('.milestone-block[data-ms-id]')).map(function(el, idx) {
                        return { id: parseInt(el.dataset.msId), sort_order: idx };
                    });
                    if (order.length) {
                        try { await apiRequest('api/milestones.php?action=reorder', 'POST', { order: order }); } catch(e) {}
                    }
                }
            }
        });
    }

    document.querySelectorAll('[data-phase-ms-wrap]').forEach(bindContainer);
    var noPhase = document.getElementById('msNoPhaseWrap');
    if (noPhase) bindContainer(noPhase);
})();

// Faz Sortable
(function initPhaseSortable() {
    var wrap = document.getElementById('taskTableWrap');
    if (!wrap || typeof Sortable === 'undefined') return;
    Sortable.create(wrap, {
        handle: '.phase-drag-handle',
        draggable: '.phase-block',
        animation: 150,
        ghostClass: 'opacity-40',
        onEnd: async function() {
            var blocks = wrap.querySelectorAll('.phase-block[data-phase-id]');
            var order  = Array.from(blocks).map(function(el, i) {
                return { id: parseInt(el.dataset.phaseId), sort_order: i };
            });
            try {
                await apiRequest('api/phases.php?action=reorder', 'POST', { order: order });
            } catch(e) { showToast('S\u0131ralama kaydedilemedi', 'error'); }
        }
    });
})();
