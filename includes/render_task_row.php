<?php
// includes/render_task_row.php
// renderTaskRow fonksiyonu — project.php ve target_page.php tarafından ortak kullanılır
// require_once ile yükle: require_once __DIR__ . '/includes/render_task_row.php';

function renderTaskRow($task, $isSeoTeam, $isAdmin, $user, $statusOptions, $statusColors, $statusDots, $priorityOptions, $priorityColors, $attachmentCounts, $targetPages, $isPeriodik, $statusLabels = [], $statusInlineStyles = [], $statusDotColors = []) {
    global $categories, $users;
    $isMyTask = ($task['assignee_id'] == $user['id']);
    $rowBg = $isMyTask ? 'bg-brand-50/40' : '';
    
    // Dönem etiketi — sadece Ay
    $donemHtml = '';
    if ($task['work_month']) {
        $donemHtml = '<span class="inline-flex items-center text-xs font-medium bg-violet-50 text-violet-700 px-1.5 py-0.5 rounded">' . $task['work_month'] . '. Ay</span>';
    } else {
        $donemHtml = '<span class="text-xs text-slate-300">—</span>';
    }
    
    // Kapsam
    $kapsamHtml = '';
    if ($task['target_page_id']) {
        $slug = parse_url($task['target_page_url'] ?? '', PHP_URL_PATH) ?: ($task['target_page_url'] ?? '');
        $shortSlug = mb_strlen($slug) > 20 ? mb_substr($slug, 0, 20) . '...' : $slug;
        $kapsamHtml = '<a href="target_page.php?id=' . $task['target_page_id'] . '" onclick="event.stopPropagation()" class="inline-flex items-center gap-1 text-xs text-purple-700 bg-purple-50 hover:bg-purple-100 px-2 py-0.5 rounded-full max-w-[120px] transition-colors" title="' . htmlspecialchars($task['target_page_url'] ?? '') . '">'
            . '<svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>'
            . '<span class="truncate">' . htmlspecialchars($shortSlug) . '</span></a>';
    } else {
        $kapsamHtml = '<span class="inline-flex items-center gap-1 text-xs text-sky-700 bg-sky-50 px-2 py-0.5 rounded-full"><svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>Site Geneli</span>';
    }
    
    $taskJson = htmlspecialchars(json_encode($task));
    $attCount = $attachmentCounts[$task['id']] ?? 0;
    
    echo '<tr class="task-row border-b border-slate-100 hover:bg-slate-50/50 transition-colors cursor-pointer ' . $rowBg . '" data-id="' . $task['id'] . '" onclick="toggleTaskDetail(' . $task['id'] . ', event)">';
    
    // Handle
    echo '<td class="px-3 py-3 handle cursor-grab text-slate-300 hover:text-slate-500" onclick="event.stopPropagation()"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8h16M4 16h16"/></svg></td>';
    
    // Başlık
    echo '<td class="px-3 py-3"><div class="flex items-center gap-2">';
    echo '<span class="task-title font-medium text-slate-900 cursor-text hover:bg-slate-100 rounded px-1 -mx-1 transition-colors" onclick="event.stopPropagation(); startInlineEditTitle(this, ' . $task['id'] . ')" title="Başlığı düzenlemek için tıkla">' . htmlspecialchars($task['title']) . '</span>';
    if ($isMyTask) echo '<span class="inline-flex items-center text-xs font-medium text-brand-700 bg-brand-100 px-1.5 py-0.5 rounded-full">Benim</span>';
    if ($attCount > 0) echo '<span class="inline-flex items-center gap-0.5 text-xs text-slate-400"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>' . $attCount . '</span>';
    echo '<span class="unread-badge hidden items-center gap-1 text-xs font-bold text-white bg-blue-700 px-1.5 py-0.5 rounded-full animate-pulse" id="unread-badge-' . $task['id'] . '"><svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg><span class="badge-count"></span></span>';
    // Süre badge — SEO ekibi her görevi, firma kendi görevini girebilir
    if ($isSeoTeam || $isMyTask) {
        $dur = $task['duration_minutes'] ?? null;
        $durLabel = $dur ? $dur . ' dk' : '';
        echo '<span class="duration-badge inline-flex items-center gap-0.5 text-xs text-slate-400 hover:text-brand-600 cursor-pointer transition-colors" onclick="event.stopPropagation(); openDurationEdit(' . $task['id'] . ', ' . ($dur ?? 'null') . ')" id="dur-badge-' . $task['id'] . '" title="Süre gir">';
        echo '<svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0"/></svg>';
        echo $durLabel ? '<span>' . $durLabel . '</span>' : '<span class="text-slate-300">—</span>';
        echo '</span>';
    }
    echo '</div></td>';
    
    // Dönem
    echo '<td class="px-3 py-3"><div class="flex items-center gap-1 flex-wrap">' . $donemHtml . '</div></td>';

    // Veri ikonu — Dönem ile Kapsam arasında
    echo '<td class="px-1 py-3 w-6 text-center">';
    if (!empty($task['items_count']) && $task['items_count'] > 0) {
        echo '<span class="animate-pulse inline-flex" title="' . $task['items_count'] . ' görev verisi mevcut">';
        echo '<svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v4c0 1.657 4.03 3 9 3s9-1.343 9-3V5"/><path d="M3 9v4c0 1.657 4.03 3 9 3s9-1.343 9-3V9"/><path d="M3 13v4c0 1.657 4.03 3 9 3s9-1.343 9-3v-4"/></svg>';
        echo '</span>';
    }
    echo '</td>';

    // Kapsam
    echo '<td class="px-3 py-3">' . $kapsamHtml . '</td>';
    
    // Durum
    echo '<td class="px-3 py-3">';
    $statusStyle = isset($statusInlineStyles[$task['status']]) ? $statusInlineStyles[$task['status']] : '';
    $statusClass = $statusColors[$task['status']] ?? 'bg-slate-100 text-slate-700';
    $dotColor    = isset($statusDotColors[$task['status']]) ? 'background:' . $statusDotColors[$task['status']] . ';' : '';
    $dotClass    = $statusDots[$task['status']] ?? 'bg-slate-400';
    if ($isSeoTeam || $isMyTask) {
        $selectStyle = $statusStyle ? ' style="' . htmlspecialchars($statusStyle) . '"' : '';
        echo '<select onchange="updateTaskField(' . $task['id'] . ', \'status\', this.value, this)" class="inline-select text-xs font-medium rounded-full px-2.5 py-1 border-0 cursor-pointer focus:ring-2 focus:ring-brand-500 ' . $statusClass . '"' . $selectStyle . '>';
        foreach ($statusOptions as $s) echo '<option value="' . $s . '"' . ($task['status'] === $s ? ' selected' : '') . '>' . ($statusLabels[$s] ?? ucfirst($s)) . '</option>';
        echo '</select>';
    } else {
        $spanStyle = $statusStyle ? ' style="' . htmlspecialchars($statusStyle) . '"' : '';
        $dotStyle  = $dotColor   ? ' style="' . htmlspecialchars($dotColor) . '"' : '';
        echo '<span class="inline-flex items-center gap-1.5 text-xs font-medium rounded-full px-2.5 py-1 ' . $statusClass . '"' . $spanStyle . '><span class="w-1.5 h-1.5 rounded-full ' . $dotClass . '"' . $dotStyle . '></span>' . ($statusLabels[$task['status']] ?? ucfirst($task['status'])) . '</span>';
    }
    echo '</td>';
    
    // Öncelik
    echo '<td class="px-3 py-3" onclick="event.stopPropagation()"><select onchange="updateTaskField(' . $task['id'] . ', \'priority\', this.value, this)" class="inline-select text-xs font-medium rounded-full px-2.5 py-1 border-0 cursor-pointer ' . ($priorityColors[$task['priority']] ?? '') . '">';
    foreach ($priorityOptions as $p) echo '<option value="' . $p . '"' . ($task['priority'] === $p ? ' selected' : '') . '>' . ucfirst($p) . '</option>';
    echo '</select></td>';
    
    // Kategori
    echo '<td class="px-3 py-3">';
    if ($isSeoTeam) {
        $catColor   = htmlspecialchars($task['category_color'] ?? '#94a3b8');
        $catName    = $task['category_name'] ? htmlspecialchars($task['category_name']) : '—';
        $subName    = $task['subcategory_name'] ? htmlspecialchars($task['subcategory_name']) : '';
        echo '<div class="relative inline-flex flex-col gap-0.5" onclick="event.stopPropagation()" id="cat-cell-' . $task['id'] . '">';
        // Görünen etiket
        echo '<span class="inline-flex items-center gap-1.5 text-xs text-slate-700 font-medium cursor-pointer select-none pointer-events-none">';
        echo '<span class="w-2 h-2 rounded-full flex-shrink-0" style="background:' . $catColor . '"></span>';
        echo $catName;
        echo '</span>';
        if ($subName) {
            echo '<span class="inline-flex items-center gap-1 text-xs text-slate-400 pointer-events-none pl-3">';
            echo '<span class="text-slate-300">└</span> ' . $subName;
            echo '</span>';
        }
        $catColorsJson = htmlspecialchars(json_encode(array_combine(array_column($categories, 'id'), array_column($categories, 'color'))), ENT_QUOTES);
        // Gizli select — tıklanınca kategori/alt kategori seçim popup'ı aç
        echo '<div class="absolute inset-0 cursor-pointer" onclick="event.stopPropagation(); openCatPicker(' . $task['id'] . ', ' . ($task['category_id'] ?? 'null') . ', ' . ($task['subcategory_id'] ?? 'null') . ')"></div>';
        echo '</div>';
    } else {
        if ($task['category_name']) {
            echo '<div class="inline-flex flex-col gap-0.5">';
            echo '<span class="inline-flex items-center gap-1.5 text-xs text-slate-600"><span class="w-2 h-2 rounded-full flex-shrink-0" style="background:' . htmlspecialchars($task['category_color']) . '"></span>' . htmlspecialchars($task['category_name']) . '</span>';
            if ($task['subcategory_name']) echo '<span class="text-xs text-slate-400 pl-3"><span class="text-slate-300">└</span> ' . htmlspecialchars($task['subcategory_name']) . '</span>';
            echo '</div>';
        } else echo '<span class="text-xs text-slate-300">—</span>';
    }
    echo '</td>';
    
    // Hedeflenen Tarih
    echo '<td class="hidden px-3 py-3">';
    echo $task['due_date'] ? '<span class="text-xs text-slate-600">' . date('d.m.Y', strtotime($task['due_date'])) . '</span>' : '<span class="text-xs text-slate-300">—</span>';
    echo '</td>';

    // Tamamlanma Tarihi
    echo '<td class="px-3 py-3">';
    if (!empty($task['completed_at'])) {
        echo '<span class="text-xs text-emerald-600 font-medium">' . date('d.m.Y', strtotime($task['completed_at'])) . '</span>';
    } else {
        echo '<span class="text-xs text-slate-300">—</span>';
    }
    echo '</td>';

    // Son Kontrol (sadece SEO ekibi değiştirebilir)
    $approved   = !empty($task['seo_approved']);
    $approvedId = 'approve-' . $task['id'];
    echo '<td class="px-3 py-3 text-center">';
    if ($isSeoTeam) {
        echo '<button onclick="toggleSeoApproved(' . $task['id'] . ', this)" 
            data-approved="' . ($approved ? '1' : '0') . '"
            title="' . ($approved ? 'Onaylandı — kaldırmak için tıkla' : 'Son kontrolü onayla') . '"
            class="w-6 h-6 rounded flex items-center justify-center mx-auto transition-all ' . ($approved ? 'bg-emerald-500 text-white hover:bg-emerald-600' : 'border-2 border-slate-300 text-transparent hover:border-emerald-400') . '">';
        echo '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>';
        echo '</button>';
    } else {
        // Müşteri sadece görebilir
        if ($approved) {
            echo '<span class="inline-flex w-6 h-6 rounded bg-emerald-500 items-center justify-center mx-auto"><svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg></span>';
        } else {
            echo '<span class="inline-flex w-5 h-5 rounded border-2 border-slate-200 mx-auto"></span>';
        }
    }
    echo '</td>';

    // Atanan
    echo '<td class="px-3 py-3">';
    $userSvg = '<svg class="w-3 h-3 inline mr-0.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>';
    if ($isSeoTeam) {
        echo '<select onchange="updateTaskField(' . $task['id'] . ', \'assignee_id\', this.value, this)" class="inline-select text-xs font-medium rounded-full px-2.5 py-1 border-0 cursor-pointer focus:ring-2 focus:ring-brand-500 bg-slate-100 text-slate-600">';
        echo '<option value="">—</option>';
        foreach ($users as $u) {
            $sel = ($task['assignee_id'] == $u['id']) ? ' selected' : '';
            $label = htmlspecialchars($u['display_name'] ?: $u['name']);
            echo '<option value="' . $u['id'] . '"' . $sel . '>' . $label . '</option>';
        }
        echo '</select>';
    } else {
        echo $task['assignee_name'] ? '<span class="text-xs text-slate-600">' . $userSvg . htmlspecialchars($task['assignee_name']) . '</span>' : '<span class="text-xs text-slate-300">—</span>';
    }
    echo '</td>';
    
    // Aksiyonlar
    echo '<td class="px-3 py-3 text-right" onclick="event.stopPropagation()">';
    if ($isSeoTeam) {
        echo '<div class="flex items-center justify-end gap-1">';
        echo '<button onclick="editTask(' . $taskJson . ')" class="p-1.5 text-slate-400 hover:text-brand-600 rounded-md hover:bg-brand-50 transition-colors" title="Düzenle"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg></button>';
        echo '<button onclick="cloneTask(' . $task['id'] . ')" class="p-1.5 text-slate-400 hover:text-emerald-600 rounded-md hover:bg-emerald-50 transition-colors" title="Klonla"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg></button>';
        echo '<button onclick="if(confirm(\'Bu görevi silmek istediğinize emin misiniz?\')) deleteTask(' . $task['id'] . ')" class="p-1.5 text-slate-400 hover:text-red-500 rounded-md hover:bg-red-50 transition-colors" title="Sil"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg></button>';
        echo '</div>';
    }
    echo '</td>';
    echo '</tr>';
}


function renderTaskDetailRow($task, $isSeoTeam) {
    $id = $task['id'];
    ?>
                <tr class="task-detail hidden" id="detail-<?= $task['id'] ?>">
                    <td colspan="12" class="px-0 py-0">
                        <div class="bg-slate-50/80 border-t border-slate-100 px-6 py-5">
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <div>
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Açıklama</h4>
                                    <div id="desc-view-<?= $task['id'] ?>"
                                        onclick="event.stopPropagation(); toggleDescEdit(<?= $task['id'] ?>)"
                                        class="text-sm text-slate-700 leading-relaxed min-h-[2rem] cursor-text rounded-lg px-2 py-1 -mx-2 hover:bg-slate-100/70 transition-colors group"
                                        title="Düzenlemek için tıkla">
                                        <?= $task['description'] ? nl2br(htmlspecialchars($task['description'])) : '<span class="text-slate-400 italic">Açıklama eklemek için tıkla...</span>' ?>
                                    </div>
                                    <div id="desc-edit-<?= $task['id'] ?>" class="hidden" onclick="event.stopPropagation()">
                                        <textarea id="desc-textarea-<?= $task['id'] ?>" rows="4"
                                            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg resize-y focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"
                                            onkeydown="if(event.key==='Escape'){toggleDescEdit(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveDescription(<?= $task['id'] ?>)}"
                                        ><?= htmlspecialchars($task['description'] ?? '') ?></textarea>
                                        <div class="flex gap-2 mt-1.5 items-center">
                                            <button onclick="saveDescription(<?= $task['id'] ?>)"
                                                class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">Kaydet</button>
                                            <button onclick="toggleDescEdit(<?= $task['id'] ?>)"
                                                class="text-xs text-slate-500 hover:text-slate-700 px-3 py-1.5 rounded-lg border border-slate-200 hover:border-slate-300 transition-colors">İptal</button>
                                            <span class="text-xs text-slate-400 ml-1">Ctrl+Enter ile kaydet, Esc ile iptal</span>
                                        </div>
                                    </div>
                                    <div class="mt-3 flex flex-wrap gap-4 text-xs text-slate-500">
                                        <span>Oluşturulma: <?= date('d.m.Y H:i', strtotime($task['created_at'])) ?></span>
                                    </div>
                                    <!-- Ekler -->
                                    <div class="mt-4">
                                        <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3">Ekler</h4>
                                        <div id="attachments-<?= $task['id'] ?>" class="space-y-2">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div class="mt-3 flex items-center gap-2">
                                            <button onclick="event.stopPropagation(); openAttachFileModal(<?= $task['id'] ?>)"
                                                class="inline-flex items-center gap-1.5 text-xs text-brand-600 hover:text-brand-700 font-medium px-2.5 py-1.5 rounded-lg border border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                                Dosya Yükle
                                            </button>
                                            <?php if ($isSeoTeam): ?>
                                            <button onclick="event.stopPropagation(); openAttachLinkModal(<?= $task['id'] ?>)"
                                                class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 font-medium px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                                Bağlantı Ekle
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <!-- Görev Verileri (Sağ Kolon) -->
                                <div onclick="event.stopPropagation()">
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3 flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5 text-brand-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                        Görev Verileri
                                    </h4>
                                    <!-- Maddeler -->
                                    <div class="mb-4">
                                        <div class="flex items-center justify-between mb-1.5">
                                            <span class="text-xs font-medium text-slate-500">Maddeler</span>
                                            <button onclick="showItemInput(<?= $task['id'] ?>)" class="text-xs text-brand-600 hover:text-brand-700 font-medium flex items-center gap-0.5">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> Ekle
                                            </button>
                                        </div>
                                        <div id="task-items-<?= $task['id'] ?>" class="space-y-1">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div id="item-input-<?= $task['id'] ?>" class="hidden mt-2">
                                            <textarea id="item-textarea-<?= $task['id'] ?>" rows="2" placeholder="Madde ekle (her satır ayrı madde)..."
                                                class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-400 resize-none"
                                                onkeydown="if(event.key==='Escape'){hideItemInput(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveTaskItems(<?= $task['id'] ?>)}"></textarea>
                                            <div class="flex gap-1.5 mt-1">
                                                <button onclick="saveTaskItems(<?= $task['id'] ?>)" class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-2.5 py-1 rounded-lg">Kaydet</button>
                                                <button onclick="hideItemInput(<?= $task['id'] ?>)" class="text-xs text-slate-500 px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-50">İptal</button>
                                                <span class="text-xs text-slate-400 self-center">Ctrl+Enter</span>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Notlar -->
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <span class="text-xs font-medium text-slate-500">Notlar</span>
                                            <button onclick="showNoteInput(<?= $task['id'] ?>)" class="text-xs text-brand-600 hover:text-brand-700 font-medium flex items-center gap-0.5">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg> Ekle
                                            </button>
                                        </div>
                                        <div id="task-notes-<?= $task['id'] ?>" class="space-y-2">
                                            <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                        </div>
                                        <div id="note-input-<?= $task['id'] ?>" class="hidden mt-2">
                                            <textarea id="note-textarea-<?= $task['id'] ?>" rows="3" placeholder="Not ekle..."
                                                class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-400 resize-none"
                                                onkeydown="if(event.key==='Escape'){hideNoteInput(<?= $task['id'] ?>)} if((event.ctrlKey||event.metaKey)&&event.key==='Enter'){saveTaskNote(<?= $task['id'] ?>)}"></textarea>
                                            <div class="flex gap-1.5 mt-1">
                                                <button onclick="saveTaskNote(<?= $task['id'] ?>)" class="text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-2.5 py-1 rounded-lg">Kaydet</button>
                                                <button onclick="hideNoteInput(<?= $task['id'] ?>)" class="text-xs text-slate-500 px-2.5 py-1 rounded-lg border border-slate-200 hover:bg-slate-50">İptal</button>
                                                <span class="text-xs text-slate-400 self-center">Ctrl+Enter</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <!-- Yorumlar -->
                                <div class="col-span-2 mt-2 pt-4 border-t border-slate-100">
                                    <h4 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3 flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                        Yorumlar
                                    </h4>
                                    <div id="comments-<?= $task['id'] ?>" class="space-y-3 mb-3 bg-slate-50 rounded-xl p-3 min-h-[60px]">
                                        <div class="text-xs text-slate-400 italic">Yükleniyor...</div>
                                    </div>
                                    <div class="flex flex-col gap-2 mt-2" onclick="event.stopPropagation()">
                                        <textarea id="comment-input-<?= $task['id'] ?>" rows="2"
                                            placeholder="Yorum yazın..."
                                            class="w-full px-3 py-2 text-sm border border-slate-200 rounded-lg resize-none focus:outline-none focus:ring-2 focus:ring-brand-400 focus:border-transparent"></textarea>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <label class="inline-flex items-center gap-1.5 text-xs text-slate-500 hover:text-brand-600 cursor-pointer px-2.5 py-1.5 rounded-lg border border-slate-200 hover:border-brand-200 hover:bg-brand-50 transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                                Dosya Ekle
                                                <input type="file" class="hidden comment-file-input" data-task-id="<?= $task['id'] ?>" multiple accept="image/*,video/*,.pdf">
                                            </label>
                                            <div id="comment-files-<?= $task['id'] ?>" class="flex flex-wrap gap-1"></div>
                                            <button onclick="submitComment(<?= $task['id'] ?>)"
                                                class="ml-auto inline-flex items-center gap-1.5 text-xs font-medium text-white bg-brand-600 hover:bg-brand-700 px-3 py-1.5 rounded-lg transition-colors">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                                                Gönder
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
<?php
}
?>