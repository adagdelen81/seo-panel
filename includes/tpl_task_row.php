<div class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50 group" id="ttask-<?= $tt['id'] ?>">
    <span class="text-xs font-bold text-slate-300 w-5 text-right flex-shrink-0"><?= $i+1 ?></span>
    <div class="flex-1 min-w-0">
        <p class="text-xs font-semibold text-slate-800"><?= htmlspecialchars($tt['title']) ?></p>
        <?php if ($tt['description']): ?>
        <p class="text-xs text-slate-400 truncate mt-0.5"><?= htmlspecialchars($tt['description']) ?></p>
        <?php endif; ?>
    </div>
    <div class="flex items-center gap-2 flex-shrink-0">
        <?php if (!empty($tt['cat_name'])): ?>
        <span class="text-xs px-1.5 py-0.5 rounded font-medium" style="background:<?= htmlspecialchars($tt['cat_color']) ?>22;color:<?= htmlspecialchars($tt['cat_color']) ?>"><?= htmlspecialchars($tt['cat_name']) ?></span>
        <?php endif; ?>
        <span class="text-xs <?= $pColors[$tt['priority']] ?>"><?= $pLabels[$tt['priority']] ?></span>
        <div class="flex gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
            <button onclick="editTplTask(<?= $tt['id'] ?>, <?= htmlspecialchars(json_encode($tt), ENT_QUOTES) ?>)"
                class="p-1 text-slate-300 hover:text-brand-500 rounded">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </button>
            <button onclick="deleteTplTask(<?= $tt['id'] ?>)"
                class="p-1 text-slate-300 hover:text-red-500 rounded">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            </button>
        </div>
    </div>
</div>
