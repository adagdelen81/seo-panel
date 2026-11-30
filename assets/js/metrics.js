// metrics.js — Önemli Veriler (Metrics) yönetimi
// window.APP bootstrap objesi project.php tarafından sağlanır

// ─── Proje Metrikleri ─────────────────────────────────────────────
function openMetricModal(metric) {
    document.getElementById('metricModalTitle').textContent = metric ? 'Veriyi Düzenle' : 'Veri Ekle';
    document.getElementById('metricId').value         = metric?.id || '';
    document.getElementById('metricLabel').value      = metric?.label || '';
    document.getElementById('metricTarget').value     = metric?.target_value ?? '';
    document.getElementById('metricShowOnOverview').checked = metric ? !!parseInt(metric.show_on_overview) : false;
    openModal('metricModal');
}

async function submitMetric(e) {
    e.preventDefault();
    const id   = document.getElementById('metricId').value;
    const data = {
        project_id:       window.APP.projectId,
        label:            document.getElementById('metricLabel').value,
        target_value:     document.getElementById('metricTarget').value.trim() || null,
        show_on_overview: document.getElementById('metricShowOnOverview').checked ? 1 : 0,
    };
    try {
        if (id) {
            await apiRequest('api/project_metrics.php?id=' + id, 'PUT', data);
            showToast('Güncellendi');
        } else {
            await apiRequest('api/project_metrics.php', 'POST', data);
            showToast('Eklendi');
        }
        closeModal('metricModal');
        setTimeout(() => location.reload(), 400);
    } catch(err) { showToast(err.message, 'error'); }
}

async function deleteMetric(id) {
    if (!confirm('Bu veriyi silmek istiyor musunuz?')) return;
    try {
        await apiRequest('api/project_metrics.php?id=' + id, 'DELETE');
        document.getElementById('metric-row-' + id)?.remove();
        showToast('Silindi');
    } catch(err) { showToast(err.message, 'error'); }
}

async function toggleMetricOverview(id, btn) {
    const current = parseInt(btn.dataset.active);
    const newVal  = current ? 0 : 1;
    try {
        await apiRequest('api/project_metrics.php?id=' + id, 'PUT', { show_on_overview: newVal });
        btn.dataset.active = newVal;
        btn.classList.toggle('bg-brand-500', !!newVal);
        btn.classList.toggle('bg-slate-200', !newVal);
        btn.querySelector('span').classList.toggle('translate-x-4', !!newVal);
        showToast(newVal ? 'Özette gösterilecek' : 'Özetten kaldırıldı');
    } catch(err) { showToast(err.message, 'error'); }
}

// ─── Metrik Giriş & Geçmiş ────────────────────────────────────────
let _entryMetric = null;
let _historyMetric = null;

function openAddEntryModal(metricData) {
    _entryMetric = metricData;
    document.getElementById('entryMetricLabel').textContent = metricData.label;
    document.getElementById('entryAmount').value = '';
    document.getElementById('entryNote').value = '';
    document.getElementById('entryDate').value = new Date().toISOString().split('T')[0];
    // Mevcut ay varsa default doldur
    if (metricData.current_month) {
        document.getElementById('entryMonthInfo').textContent = metricData.current_month + ". Aya eklenecek";
        document.getElementById('entryMonthInfo').classList.remove('hidden');
    } else {
        document.getElementById('entryMonthInfo').classList.add('hidden');
    }
    openModal('addEntryModal');
    setTimeout(() => document.getElementById('entryAmount').focus(), 100);
}

async function submitAddEntry(e) {
    e.preventDefault();
    const amount = parseInt(document.getElementById('entryAmount').value);
    if (!amount || amount <= 0) { showToast('Geçerli bir miktar girin', 'error'); return; }
    try {
        const res = await apiRequest('api/metric_history.php', 'POST', {
            metric_id:   _entryMetric.id,
            amount:      amount,
            work_month:  _entryMetric.current_month || null,
            note:        document.getElementById('entryNote').value,
            recorded_at: document.getElementById('entryDate').value,
        });
        showToast('+' + amount.toLocaleString() + ' eklendi');
        closeModal('addEntryModal');
        setTimeout(() => location.reload(), 400);
    } catch(err) { showToast(err.message, 'error'); }
}

async function openHistoryModal(metricData) {
    _historyMetric = metricData;
    document.getElementById('historyMetricLabel').textContent = metricData.label;
    document.getElementById('historyBody').innerHTML = '<tr><td colspan="4" class="text-center py-8 text-slate-300">Yükleniyor...</td></tr>';
    openModal('historyModal');
    try {
        const res = await apiRequest('api/metric_history.php?metric_id=' + metricData.id, 'GET');
        renderHistory(res.history, res.by_month);
    } catch(err) {
        document.getElementById('historyBody').innerHTML = '<tr><td colspan="4" class="text-center py-6 text-red-400">Yüklenemedi</td></tr>';
    }
}

function renderHistory(history, byMonth) {
    const tbody = document.getElementById('historyBody');
    if (!history.length) {
        tbody.innerHTML = '<tr><td colspan="4" class="text-center py-10 text-slate-300">Henüz giriş yok</td></tr>';
        return;
    }
    // Ay başlıklarıyla grupla
    let currentMonth = null;
    let html = '';
    for (const h of history) {
        const mo = h.work_month;
        if (mo !== currentMonth) {
            currentMonth = mo;
            const monthTotal = byMonth[mo] || 0;
            html += `<tr class="bg-slate-50">
                <td colspan="3" class="px-4 py-1.5 text-xs font-bold text-slate-500 uppercase tracking-wide">
                    ${mo ? mo + '. Ay' : 'Ay belirtilmemiş'} <span class="font-normal text-slate-400 ml-1">Toplam: ${monthTotal.toLocaleString('tr')}</span>
                </td>
                <td class="px-4 py-1.5"></td>
            </tr>`;
        }
        const dateStr = h.recorded_at ? new Date(h.recorded_at).toLocaleDateString('tr-TR') : '—';
        html += `<tr class="border-t border-slate-100 hover:bg-slate-50 group">
            <td class="px-4 py-2.5 text-sm font-bold text-slate-800 tabular-nums">+${parseInt(h.amount).toLocaleString('tr')}</td>
            <td class="px-4 py-2.5 text-xs text-slate-500">${h.note || '<span class="text-slate-300">—</span>'}</td>
            <td class="px-4 py-2.5 text-xs text-slate-400">${dateStr} ${h.user_name ? '<span class="text-slate-300">·</span> ' + h.user_name : ''}</td>
            <td class="px-4 py-2.5 text-right">
                ${window._isSeoTeam ? `<button onclick="deleteHistoryEntry(${h.id})" class="opacity-0 group-hover:opacity-100 text-slate-300 hover:text-red-500 transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>` : ''}
            </td>
        </tr>`;
    }
    tbody.innerHTML = html;
}

async function deleteHistoryEntry(id) {
    if (!confirm('Bu kaydı silmek istiyor musunuz? Genel toplam otomatik güncellenecek.')) return;
    try {
        await apiRequest('api/metric_history.php?id=' + id, 'DELETE');
        showToast('Silindi');
        openHistoryModal(_historyMetric); // geçmişi yenile
        setTimeout(() => location.reload(), 800);
    } catch(err) { showToast(err.message, 'error'); }
}