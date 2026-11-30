// contract.js — Sözleşme ve Ödemeler
// window.APP bootstrap objesi project.php tarafından sağlanır

const contractType = window.APP.contractType;

// --- Contract Edit ---
function updateDurationLabel() {
    const type = document.getElementById('editContractType').value;
    document.getElementById('durationUnitLabel').textContent = type === 'sabit' ? '(gün)' : '(ay)';
}

function autoCalcEndDate() {
    const type   = document.getElementById('editContractType').value;
    const start  = document.querySelector('[name="contract_start_date"]').value;
    const dur    = parseInt(document.querySelector('[name="contract_duration"]').value);
    if (!start || !dur || !type) return;
    const d = new Date(start);
    if (type === 'periodik') d.setMonth(d.getMonth() + dur);
    else d.setDate(d.getDate() + dur);
    document.getElementById('editContractEndDate').value = d.toISOString().slice(0, 10);
}

async function submitEditContract(e) {
    e.preventDefault();
    const f = e.target;
    const data = {
        contract_type:         f.contract_type.value,
        contract_duration:     f.contract_duration.value,
        contract_start_date:   f.contract_start_date.value,
        contract_end_date:     f.contract_end_date.value,
    };
    try {
        await apiRequest('api/projects.php?id=window.APP.projectId', 'PUT', data);
        showToast('Sözleşme bilgileri güncellendi');
        setTimeout(() => location.reload(), 600);
    } catch (err) { showToast(err.message, 'error'); }
}

// --- Payment Calc ---
function recalcPaymentAdd() {
    const vat = document.getElementById('addVatToggle').checked;
    const net = parseFloat(document.getElementById('addAmountNet').value) || 0;
    const total = vat ? Math.round(net * 1.20 * 100) / 100 : net;
    const totalEl = document.getElementById('addAmountTotal');
    totalEl.value = total > 0 ? total.toFixed(2) : '';
    // If no VAT, make total editable
    totalEl.readOnly = vat;
    totalEl.className = vat
        ? 'w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm bg-slate-100 focus:outline-none'
        : 'w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500';
}

function recalcPaymentEdit() {
    const vat = document.getElementById('editVatToggle').checked;
    const net = parseFloat(document.getElementById('editAmountNet').value) || 0;
    const total = vat ? Math.round(net * 1.20 * 100) / 100 : net;
    const totalEl = document.getElementById('editAmountTotal');
    totalEl.value = total > 0 ? total.toFixed(2) : '';
    totalEl.readOnly = vat;
    totalEl.className = vat
        ? 'w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm bg-slate-100 focus:outline-none'
        : 'w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500';
}

function recalcPeriodicTotal() {
    const vat = document.getElementById('periodicVatToggle').checked;
    const net = parseFloat(document.getElementById('periodicAmountNet').value) || 0;
    const total = vat ? Math.round(net * 1.20 * 100) / 100 : net;
    document.getElementById('periodicAmountTotal').value = total > 0 ? total.toFixed(2) : '';
}

// --- Add Payment ---
async function submitAddPayment(e) {
    e.preventDefault();
    const f = e.target;
    const vatEnabled = f.vat_enabled.checked ? 1 : 0;
    const amountNet  = parseFloat(f.amount_net.value) || 0;
    const amountTotal = vatEnabled
        ? Math.round(amountNet * 1.20 * 100) / 100
        : (parseFloat(f.amount_total.value) || amountNet);
    const data = {
        project_id:   window.APP.projectId,
        period_label: f.period_label.value,
        payment_day:  f.payment_day.value || null,
        due_date:     f.due_date.value || null,
        grace_days:   parseInt(f.grace_days.value) || 0,
        vat_enabled:  vatEnabled,
        amount_net:   amountNet,
        amount_total: amountTotal,
        note:         f.note.value,
    };
    try {
        await apiRequest('api/payments.php', 'POST', data);
        showToast('Ödeme eklendi');
        setTimeout(() => location.reload(), 600);
    } catch (err) { showToast(err.message, 'error'); }
}

// --- Edit Payment ---
function editPayment(pay) {
    document.getElementById('editPaymentId').value    = pay.id;
    document.getElementById('editPeriodLabel').value  = pay.period_label || '';
    document.getElementById('editPaymentDay').value   = pay.payment_day || '';
    document.getElementById('editDueDate').value      = pay.due_date || '';
    document.getElementById('editGraceDays').value    = pay.grace_days || 0;
    document.getElementById('editVatToggle').checked  = pay.vat_enabled == 1;
    document.getElementById('editAmountNet').value    = parseFloat(pay.amount_net).toFixed(2);
    document.getElementById('editAmountTotal').value  = parseFloat(pay.amount_total).toFixed(2);
    document.getElementById('editPaymentStatus').value = pay.status;
    document.getElementById('editPaymentNote').value  = pay.note || '';
    recalcPaymentEdit();
    openModal('editPaymentModal');
}

async function submitEditPayment(e) {
    e.preventDefault();
    const id = document.getElementById('editPaymentId').value;
    const vatEnabled = document.getElementById('editVatToggle').checked ? 1 : 0;
    const amountNet  = parseFloat(document.getElementById('editAmountNet').value) || 0;
    const amountTotal = vatEnabled
        ? Math.round(amountNet * 1.20 * 100) / 100
        : (parseFloat(document.getElementById('editAmountTotal').value) || amountNet);
    const data = {
        period_label: document.getElementById('editPeriodLabel').value,
        payment_day:  document.getElementById('editPaymentDay').value || null,
        due_date:     document.getElementById('editDueDate').value || null,
        grace_days:   parseInt(document.getElementById('editGraceDays').value) || 0,
        vat_enabled:  vatEnabled,
        amount_net:   amountNet,
        amount_total: amountTotal,
        status:       document.getElementById('editPaymentStatus').value,
        note:         document.getElementById('editPaymentNote').value,
    };
    try {
        await apiRequest('api/payments.php?id=' + id, 'PUT', data);
        showToast('Ödeme güncellendi');
        setTimeout(() => location.reload(), 600);
    } catch (err) { showToast(err.message, 'error'); }
}

async function updatePaymentStatus(id, status, el) {
    const originalClass = el.className;
    try {
        await apiRequest('api/payments.php?id=' + id, 'PUT', { status });
        const colors = {
            'beklemede': 'bg-amber-50 text-amber-700 border-amber-200',
            'odendi':    'bg-emerald-50 text-emerald-700 border-emerald-200',
            'gecikti':   'bg-red-50 text-red-700 border-red-200',
            'iptal':     'bg-slate-100 text-slate-500 border-slate-200',
        };
        el.className = el.className.replace(/bg-\S+|text-\S+|border-\S+/g, '').trim();
        el.className += ' ' + (colors[status] || '');
        showToast('Durum güncellendi');
    } catch (err) { showToast(err.message, 'error'); }
}

async function deletePayment(id) {
    try {
        await apiRequest('api/payments.php?id=' + id, 'DELETE');
        showToast('Ödeme silindi');
        setTimeout(() => location.reload(), 500);
    } catch (err) { showToast(err.message, 'error'); }
}

// --- Setup Periodic ---
async function submitSetupPeriodic(e) {
    e.preventDefault();
    const f = e.target;
    const startMonth = f.start_month.value; // "2026-01"
    const months     = parseInt(f.months.value);
    const payDay     = parseInt(f.payment_day.value) || 1;
    const graceDays  = parseInt(f.grace_days.value) || 0;
    const vatEnabled = f.vat_enabled.checked ? 1 : 0;
    const amountNet  = parseFloat(f.amount_net.value) || 0;
    const amountTotal = vatEnabled ? Math.round(amountNet * 1.20 * 100) / 100 : amountNet;

    const trMonths = ['Ocak','Şubat','Mart','Nisan','Mayıs','Haziran','Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];
    const payments = [];

    for (let i = 0; i < months; i++) {
        const d = new Date(startMonth + '-01');
        d.setMonth(d.getMonth() + i);
        const year  = d.getFullYear();
        const month = d.getMonth(); // 0-indexed
        const day   = Math.min(payDay, new Date(year, month + 1, 0).getDate());
        const dueDate = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        payments.push({
            payment_day:  payDay,
            grace_days:   graceDays,
            amount_net:   amountNet,
            vat_enabled:  vatEnabled,
            amount_total: amountTotal,
            due_date:     dueDate,
            period_label: trMonths[month] + ' ' + year,
        });
    }

    try {
        await apiRequest('api/payments.php', 'POST', { action: 'bulk_create', project_id: window.APP.projectId, payments });
        showToast(months + ' ödeme oluşturuldu');
        setTimeout(() => location.reload(), 600);
    } catch (err) { showToast(err.message, 'error'); }
}

// ---

let _pendingTplId = null;

function openApplyTplModal() {
    openModal('applyTplModal');
}

function applyTemplate(tplId, tplName, taskCount, msCount) {
    _pendingTplId = tplId;
    document.getElementById('confirmTplTitle').textContent = '"' + tplName + '" uygulanacak';
    let desc = taskCount + ' görev projeye eklenecek';
    if (msCount > 0) desc += ', ' + msCount + ' yeni milestone oluşturulacak';
    document.getElementById('confirmTplDesc').textContent = desc + '. Devam edilsin mi?';
    openModal('confirmTplModal');
}

async function confirmApply() {
    if (!_pendingTplId) return;
    const btn = document.getElementById('confirmApplyBtn');
    btn.textContent = 'Uygulanıyor...';
    btn.disabled = true;

    try {
        const res = await apiRequest('api/apply_template.php', 'POST', {
            project_id:  window.APP.projectId,
            template_id: _pendingTplId,
        });
        showToast(res.created + ' görev eklendi' + (res.milestones > 0 ? ', ' + res.milestones + ' milestone oluşturuldu' : '') + '!');
        closeModal('confirmTplModal');
        closeModal('applyTplModal');
        setTimeout(() => location.reload(), 600);
    } catch(err) {
        showToast(err.message, 'error');
        btn.textContent = 'Uygula';
        btn.disabled = false;
    }
}