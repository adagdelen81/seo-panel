<?php
// includes/tabs/tab_contract.php
// project.php tarafından require ile yüklenir
// Erişilebilir değişkenler: $projectId, $project, $tasks, $milestones, $isSeoTeam, $user, ...
?>

<?php
$contractTypeLabel = ['periodik' => 'Aylık Periyodik', 'sabit' => 'Sabit'];
$statusPayColors = [
    'beklemede' => 'bg-amber-50 text-amber-700 border-amber-200',
    'odendi'    => 'bg-emerald-50 text-emerald-700 border-emerald-200',
    'gecikti'   => 'bg-red-50 text-red-700 border-red-200',
    'iptal'     => 'bg-slate-100 text-slate-500 border-slate-200',
];
$statusPayLabels = ['beklemede' => 'Beklemede', 'odendi' => 'Ödendi', 'gecikti' => 'Gecikti', 'iptal' => 'İptal'];
?>

<!-- CONTRACT INFO CARD -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
    <!-- Sözleşme Bilgileri -->
    <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="font-semibold text-slate-900 flex items-center gap-2">
                <svg class="w-5 h-5 text-brand-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Sözleşme Bilgileri
            </h3>
            <button onclick="openModal('editContractModal')" class="inline-flex items-center gap-1.5 text-xs text-brand-600 hover:text-brand-700 font-medium px-3 py-1.5 rounded-lg hover:bg-brand-50 border border-brand-200 transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Düzenle
            </button>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            <div>
                <p class="text-xs text-slate-500 mb-1">Sözleşme Tipi</p>
                <?php if ($project['contract_type']): ?>
                <span class="inline-flex items-center text-sm font-medium text-slate-800">
                    <?php if ($project['contract_type'] === 'periodik'): ?>
                    <span class="w-2 h-2 rounded-full bg-blue-500 mr-1.5"></span>Aylık Periyodik
                    <?php else: ?>
                    <span class="w-2 h-2 rounded-full bg-purple-500 mr-1.5"></span>Sabit
                    <?php endif; ?>
                </span>
                <?php else: ?>
                <span class="text-sm text-slate-400 italic">Tanımsız</span>
                <?php endif; ?>
            </div>
            <div>
                <p class="text-xs text-slate-500 mb-1">Süre</p>
                <?php if ($project['contract_duration']): ?>
                <span class="text-sm font-medium text-slate-800">
                    <?= $project['contract_duration'] ?> <?= $project['contract_type'] === 'periodik' ? 'ay' : 'gün' ?>
                </span>
                <?php else: ?>
                <span class="text-sm text-slate-400 italic">—</span>
                <?php endif; ?>
            </div>
            <div>
                <p class="text-xs text-slate-500 mb-1">Başlangıç</p>
                <span class="text-sm font-medium text-slate-800">
                    <?= $project['contract_start_date'] ? date('d.m.Y', strtotime($project['contract_start_date'])) : '—' ?>
                </span>
            </div>
            <div>
                <p class="text-xs text-slate-500 mb-1">Bitiş</p>
                <?php if ($project['contract_end_date']): ?>
                <?php
                    $today = new DateTime();
                    $endDt = new DateTime($project['contract_end_date']);
                    $diff  = $today->diff($endDt);
                    $daysLeft = (int)$diff->days * ($endDt >= $today ? 1 : -1);
                ?>
                <span class="text-sm font-medium <?= $daysLeft < 0 ? 'text-red-600' : ($daysLeft <= 30 ? 'text-amber-600' : 'text-slate-800') ?>">
                    <?= date('d.m.Y', strtotime($project['contract_end_date'])) ?>
                    <span class="text-xs font-normal ml-1">(<?= $daysLeft < 0 ? abs($daysLeft).' gün geçti' : $daysLeft.' gün kaldı' ?>)</span>
                </span>
                <?php else: ?>
                <span class="text-sm text-slate-400 italic">—</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Güncel Ödeme Durumu -->
    <div class="bg-white rounded-xl border border-slate-200 p-6 overflow-hidden">
        <h3 class="font-semibold text-slate-900 mb-4 flex items-center gap-2">
            <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            Güncel Ödeme
        </h3>
        <?php if (empty($payments)): ?>
        <p class="text-sm text-slate-400 italic">Henüz ödeme tanımlanmamış</p>
        <?php else: ?>
        <?php
        $today3 = new DateTime('today');
        $overduePayments = array_values(array_filter($payments, fn($p) => $p['status'] === 'gecikti'));
        $pendingPayments = array_values(array_filter($payments, fn($p) => $p['status'] === 'beklemede'));
        $paidPayments    = array_values(array_filter($payments, fn($p) => $p['status'] === 'odendi'));
        $daysUntil = null;
        if (!empty($overduePayments)) {
            $featured = $overduePayments[0];
            $cardState = 'overdue';
        } elseif (!empty($pendingPayments)) {
            usort($pendingPayments, fn($a,$b) => strcmp($a['due_date'] ?? '9999', $b['due_date'] ?? '9999'));
            $featured = $pendingPayments[0];
            if ($featured['due_date']) {
                $dueDt = new DateTime($featured['due_date']);
                $daysUntil = (int)$today3->diff($dueDt)->days * ($dueDt >= $today3 ? 1 : -1);
            }
            $cardState = ($daysUntil !== null && $daysUntil <= 7) ? 'upcoming' : 'pending';
        } elseif (!empty($paidPayments)) {
            usort($paidPayments, fn($a,$b) => strcmp($b['due_date'] ?? '', $a['due_date'] ?? ''));
            $featured = $paidPayments[0];
            $cardState = 'paid';
        } else { $featured = null; $cardState = 'none'; }
        ?>
        <?php if ($featured): ?>
        <?php
        $cardStyles = [
            'paid'     => ['border' => 'border-emerald-300 bg-emerald-50', 'icon' => 'text-emerald-500'],
            'pending'  => ['border' => 'border-slate-200 bg-slate-50',   'icon' => 'text-slate-400'],
            'upcoming' => ['border' => 'border-amber-400 bg-amber-50',   'icon' => 'text-amber-500'],
            'overdue'  => ['border' => 'border-red-400 bg-red-50',       'icon' => 'text-red-500'],
        ];
        $cs = $cardStyles[$cardState];
        ?>
        <div class="rounded-xl border-2 <?= $cs['border'] ?> p-4">
            <?php if ($cardState === 'paid'): ?>
            <div class="flex items-start gap-2 mb-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5 <?= $cs['icon'] ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <p class="text-sm font-semibold text-emerald-700">Ödemenizi yaptığınız için teşekkürler!</p>
                    <p class="text-xs text-emerald-600 mt-0.5">Son ödeme: <strong><?= htmlspecialchars($featured['period_label'] ?? ($featured['due_date'] ? date('d.m.Y', strtotime($featured['due_date'])) : '—')) ?></strong></p>
                </div>
            </div>
            <?php elseif ($cardState === 'upcoming'): ?>
            <div class="flex items-start gap-2 mb-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5 <?= $cs['icon'] ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                <div>
                    <p class="text-sm font-semibold text-amber-700">Yaklaşan ödemeniz var</p>
                    <p class="text-xs text-amber-600 mt-0.5"><?= $daysUntil === 0 ? 'Bugün son gün!' : ($daysUntil === 1 ? 'Yarın!' : $daysUntil.' gün içinde') ?><?= $featured['period_label'] ? ' — '.$featured['period_label'] : '' ?></p>
                </div>
            </div>
            <?php elseif ($cardState === 'overdue'): ?>
            <div class="flex items-start gap-2 mb-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5 <?= $cs['icon'] ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <p class="text-sm font-semibold text-red-700">Ödemeniz gecikmiştir</p>
                    <p class="text-xs text-red-600 mt-0.5">Ödeme yapmanız beklenmektedir<?= $featured['period_label'] ? ' — '.$featured['period_label'] : '' ?></p>
                </div>
            </div>
            <?php else: ?>
            <div class="flex items-start gap-2 mb-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5 <?= $cs['icon'] ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <div>
                    <p class="text-sm font-semibold text-slate-700">Yaklaşan ödeme</p>
                    <p class="text-xs text-slate-500 mt-0.5"><?= htmlspecialchars($featured['period_label'] ?? '') ?></p>
                </div>
            </div>
            <?php endif; ?>
            <div class="flex items-baseline justify-between mt-2">
                <span class="text-2xl font-bold text-slate-900"><?= number_format($featured['amount_total'], 2, ',', '.') ?> ₺</span>
                <?php if ($featured['due_date']): ?>
                <span class="text-xs text-slate-400"><?= date('d.m.Y', strtotime($featured['due_date'])) ?></span>
                <?php endif; ?>
            </div>
            <p class="text-xs text-slate-400 mt-0.5"><?= $featured['vat_enabled'] ? 'KDV dahil (%20)' : 'KDV dahil değil' ?></p>
        </div>
        <?php
        $paidCnt2  = count(array_filter($payments, fn($p) => $p['status'] === 'odendi'));
        $totalCnt2 = count(array_filter($payments, fn($p) => $p['status'] !== 'iptal'));
        $pct2      = $totalCnt2 > 0 ? round($paidCnt2/$totalCnt2*100) : 0;
        ?>
        <div class="mt-4">
            <div class="flex justify-between text-xs text-slate-400 mb-1.5">
                <span><?= $paidCnt2 ?>/<?= $totalCnt2 ?> ödeme tamamlandı</span>
                <span><?= $pct2 ?>%</span>
            </div>
            <div class="h-1.5 bg-slate-100 rounded-full overflow-hidden">
                <div class="h-full bg-emerald-500 rounded-full" style="width:<?= $pct2 ?>%"></div>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- PAYMENTS TABLE -->
<div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
    <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
        <h3 class="font-semibold text-slate-900">Ödemeler</h3>
        <div class="flex items-center gap-2">
            <?php if ($project['contract_type'] === 'periodik'): ?>
            <button onclick="openModal('setupPeriodicPaymentsModal')" class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 px-3 py-1.5 rounded-lg transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Periyodik Ödemeleri Oluştur
            </button>
            <?php endif; ?>
            <button onclick="openModal('addPaymentModal')" class="inline-flex items-center gap-1.5 text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Ödeme Ekle
            </button>
        </div>
    </div>

    <?php if (empty($payments)): ?>
    <div class="text-center py-16">
        <svg class="w-12 h-12 text-slate-200 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
        <p class="text-slate-400 text-sm">Henüz ödeme tanımlanmamış</p>
        <?php if ($project['contract_type'] === 'periodik'): ?>
        <p class="text-slate-400 text-xs mt-1">Periyodik ödemeleri otomatik oluşturabilirsiniz</p>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-200">
                    <th class="text-left px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Dönem / Tarih</th>
                    <th class="text-left px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Vade</th>
                    <th class="text-right px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">KDV Hariç</th>
                    <th class="text-right px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">KDV</th>
                    <th class="text-right px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Toplam</th>
                    <th class="text-center px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wider">Durum</th>
                    <th class="px-4 py-3 w-20"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payments as $pay): ?>
                <?php
                    $vatAmt = $pay['vat_enabled'] ? ($pay['amount_total'] - $pay['amount_net']) : 0;
                    $dueLabel = '';
                    if ($pay['due_date']) {
                        $dueLabel = date('d.m.Y', strtotime($pay['due_date']));
                        if ($pay['grace_days'] > 0) $dueLabel .= ' <span class="text-slate-400">(+'.$pay['grace_days'].' gün)</span>';
                    }
                ?>
                <tr class="border-b border-slate-100 hover:bg-slate-50/50 transition-colors">
                    <td class="px-4 py-3">
                        <div class="font-medium text-slate-800"><?= htmlspecialchars($pay['period_label'] ?? '—') ?></div>
                        <?php if ($pay['payment_day']): ?>
                        <div class="text-xs text-slate-400">Her ayın <?= $pay['payment_day'] ?>. günü</div>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-sm text-slate-600"><?= $dueLabel ? "<span>$dueLabel</span>" : '<span class="text-slate-300">—</span>' ?></td>
                    <td class="px-4 py-3 text-right text-sm text-slate-700"><?= number_format($pay['amount_net'], 2, ',', '.') ?> ₺</td>
                    <td class="px-4 py-3 text-right text-sm text-slate-500">
                        <?php if ($pay['vat_enabled']): ?>
                        <?= number_format($vatAmt, 2, ',', '.') ?> ₺
                        <span class="text-xs text-slate-400">(%20)</span>
                        <?php else: ?>
                        <span class="text-slate-300 text-xs">KDV'siz</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-right font-semibold text-slate-900"><?= number_format($pay['amount_total'], 2, ',', '.') ?> ₺</td>
                    <td class="px-4 py-3 text-center">
                        <select onchange="updatePaymentStatus(<?= $pay['id'] ?>, this.value, this)"
                            class="text-xs font-medium rounded-full px-2.5 py-1 border cursor-pointer focus:outline-none focus:ring-2 focus:ring-brand-500 <?= $statusPayColors[$pay['status']] ?? '' ?>">
                            <?php foreach ($statusPayLabels as $sv => $sl): ?>
                            <option value="<?= $sv ?>" <?= $pay['status'] === $sv ? 'selected' : '' ?>><?= $sl ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <div class="flex items-center justify-end gap-1">
                            <button onclick="editPayment(<?= htmlspecialchars(json_encode($pay)) ?>)" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-md hover:bg-brand-50 transition-colors" title="Düzenle">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </button>
                            <button onclick="if(confirm('Bu ödemeyi silmek istediğinize emin misiniz?')) deletePayment(<?= $pay['id'] ?>)" class="p-1.5 text-slate-400 hover:text-red-500 rounded-md hover:bg-red-50 transition-colors" title="Sil">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- EDIT CONTRACT MODAL -->
<div id="editContractModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editContractModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-xl p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Sözleşme Bilgilerini Düzenle</h3>
                <button onclick="closeModal('editContractModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="editContractForm" onsubmit="submitEditContract(event)" class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Sözleşme Tipi</label>
                        <select name="contract_type" id="editContractType" onchange="updateDurationLabel()"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                            <option value="">Seçin</option>
                            <option value="periodik" <?= ($project['contract_type'] ?? '') === 'periodik' ? 'selected' : '' ?>>Aylık Periyodik</option>
                            <option value="sabit" <?= ($project['contract_type'] ?? '') === 'sabit' ? 'selected' : '' ?>>Sabit</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Süre <span id="durationUnitLabel">(<?= $project['contract_type'] === 'sabit' ? 'gün' : 'ay' ?>)</span></label>
                        <input type="number" name="contract_duration" min="1" value="<?= htmlspecialchars($project['contract_duration'] ?? '') ?>"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
                            placeholder="Örn: 12">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlangıç Tarihi</label>
                        <input type="date" name="contract_start_date" value="<?= htmlspecialchars($project['contract_start_date'] ?? '') ?>"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500"
                            onchange="autoCalcEndDate()">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Bitiş Tarihi <span class="text-xs text-slate-400">(otomatik)</span></label>
                        <input type="date" name="contract_end_date" id="editContractEndDate" value="<?= htmlspecialchars($project['contract_end_date'] ?? '') ?>"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editContractModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ADD PAYMENT MODAL -->
<div id="addPaymentModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('addPaymentModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Ödeme Ekle</h3>
                <button onclick="closeModal('addPaymentModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="addPaymentForm" onsubmit="submitAddPayment(event)" class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Dönem / Açıklama</label>
                        <input type="text" name="period_label" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: Mart 2026">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ödeme Günü <span class="text-xs text-slate-400">(periodik)</span></label>
                        <input type="number" name="payment_day" min="1" max="31" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: 17">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ödeme Tarihi</label>
                        <input type="date" name="due_date" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Vade <span class="text-xs text-slate-400">(+gün)</span></label>
                        <input type="number" name="grace_days" min="0" value="0" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <!-- KDV Toggle -->
                <div class="bg-slate-50 rounded-lg p-4">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-sm font-medium text-slate-700">KDV (%20)</span>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="addVatToggle" name="vat_enabled" value="1" checked class="sr-only peer" onchange="recalcPaymentAdd()">
                            <div class="w-10 h-5 bg-slate-200 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-brand-500 rounded-full peer peer-checked:after:translate-x-5 peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-brand-600"></div>
                        </label>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-slate-500 mb-1" id="addNetLabel">KDV Hariç Tutar (₺)</label>
                            <input type="number" name="amount_net" id="addAmountNet" step="0.01" min="0" oninput="recalcPaymentAdd()"
                                class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="0.00">
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Toplam Tutar (₺)</label>
                            <input type="number" name="amount_total" id="addAmountTotal" step="0.01" min="0"
                                class="w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm bg-slate-100 focus:outline-none" readonly placeholder="0.00">
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Not <span class="text-xs text-slate-400">(isteğe bağlı)</span></label>
                    <textarea name="note" rows="2" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none" placeholder="Ödeme notu..."></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('addPaymentModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Ekle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- EDIT PAYMENT MODAL -->
<div id="editPaymentModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('editPaymentModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Ödeme Düzenle</h3>
                <button onclick="closeModal('editPaymentModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form id="editPaymentForm" onsubmit="submitEditPayment(event)" class="space-y-4">
                <input type="hidden" id="editPaymentId">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Dönem / Açıklama</label>
                        <input type="text" id="editPeriodLabel" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ödeme Günü</label>
                        <input type="number" id="editPaymentDay" min="1" max="31" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ödeme Tarihi</label>
                        <input type="date" id="editDueDate" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Vade (+gün)</label>
                        <input type="number" id="editGraceDays" min="0" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="bg-slate-50 rounded-lg p-4">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-sm font-medium text-slate-700">KDV (%20)</span>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="editVatToggle" value="1" class="sr-only peer" onchange="recalcPaymentEdit()">
                            <div class="w-10 h-5 bg-slate-200 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-brand-500 rounded-full peer peer-checked:after:translate-x-5 peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-brand-600"></div>
                        </label>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">KDV Hariç Tutar (₺)</label>
                            <input type="number" id="editAmountNet" step="0.01" min="0" oninput="recalcPaymentEdit()"
                                class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Toplam Tutar (₺)</label>
                            <input type="number" id="editAmountTotal" step="0.01" min="0"
                                class="w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm bg-slate-100 focus:outline-none" readonly>
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Durum</label>
                    <select id="editPaymentStatus" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 bg-white">
                        <option value="beklemede">Beklemede</option>
                        <option value="odendi">Ödendi</option>
                        <option value="gecikti">Gecikti</option>
                        <option value="iptal">İptal</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Not</label>
                    <textarea id="editPaymentNote" rows="2" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none"></textarea>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('editPaymentModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- SETUP PERIODIC PAYMENTS MODAL -->
<div id="setupPeriodicPaymentsModal" class="fixed inset-0 z-50 hidden modal-enter">
    <div class="modal-backdrop absolute inset-0 bg-black/30 backdrop-blur-sm" onclick="closeModal('setupPeriodicPaymentsModal')"></div>
    <div class="flex items-center justify-center min-h-full p-4">
        <div class="modal-content relative bg-white rounded-xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-lg font-semibold text-slate-900">Periyodik Ödemeleri Oluştur</h3>
                <button onclick="closeModal('setupPeriodicPaymentsModal')" class="p-1 text-slate-400 hover:text-slate-600 rounded-md">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="bg-amber-50 border border-amber-200 text-amber-700 rounded-lg px-4 py-3 text-sm mb-5">
                Bu işlem mevcut ödemeleri silip yeniden oluşturacaktır. Devam etmek istiyor musunuz?
            </div>
            <form id="setupPeriodicForm" onsubmit="submitSetupPeriodic(event)" class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Başlangıç Ayı</label>
                        <input type="month" name="start_month" value="<?= date('Y-m', strtotime($project['contract_start_date'] ?? 'now')) ?>"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ay Sayısı</label>
                        <input type="number" name="months" min="1" max="60" value="<?= (int)($project['contract_duration'] ?? 12) ?>"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Ödeme Günü</label>
                        <input type="number" name="payment_day" min="1" max="28" value="1"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="Örn: 17">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1.5">Vade (+gün)</label>
                        <input type="number" name="grace_days" min="0" value="0"
                            class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </div>
                </div>
                <div class="bg-slate-50 rounded-lg p-4">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-sm font-medium text-slate-700">KDV (%20)</span>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" id="periodicVatToggle" name="vat_enabled" value="1" checked class="sr-only peer" onchange="recalcPeriodicTotal()">
                            <div class="w-10 h-5 bg-slate-200 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-brand-500 rounded-full peer peer-checked:after:translate-x-5 peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-brand-600"></div>
                        </label>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Aylık KDV Hariç Tutar (₺)</label>
                            <input type="number" name="amount_net" id="periodicAmountNet" step="0.01" min="0" oninput="recalcPeriodicTotal()"
                                class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-brand-500" placeholder="0.00">
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Aylık Toplam (₺)</label>
                            <input type="number" id="periodicAmountTotal" step="0.01" readonly
                                class="w-full px-3 py-2.5 border border-slate-200 rounded-lg text-sm bg-slate-100 focus:outline-none" placeholder="0.00">
                        </div>
                    </div>
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeModal('setupPeriodicPaymentsModal')" class="px-4 py-2.5 text-sm font-medium text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200 transition-colors">İptal</button>
                    <button type="submit" class="px-4 py-2.5 text-sm font-medium text-white bg-brand-600 rounded-lg hover:bg-brand-700 transition-colors">Ödemeleri Oluştur</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="assets/js/contract.js"></script>

