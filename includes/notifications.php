<?php
/**
 * notifications.php — Bildirim oluşturma yardımcısı
 * Her API dosyasından include edilir, addNotification() ile bildirim üretilir.
 */

function addNotification(PDO $pdo, int $projectId, string $type, string $title, string $body = '', string $actorName = '') {
    try {
        // company_id'yi projeden al
        $s = $pdo->prepare("SELECT company_id FROM projects WHERE id = ?");
        $s->execute([$projectId]);
        $row = $s->fetch();
        if (!$row || !$row['company_id']) return;

        $pdo->prepare("INSERT INTO project_notifications
            (project_id, company_id, type, title, body, actor_name)
            VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([$projectId, $row['company_id'], $type, $title, $body, $actorName]);
    } catch (Exception $e) {}
}

// Bildirim tipine göre ikon + renk
function notifMeta(string $type): array {
    return match($type) {
        'task_added'        => ['icon'=>'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2', 'color'=>'text-blue-500', 'bg'=>'bg-blue-50'],
        'task_done'         => ['icon'=>'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0',                                                                                        'color'=>'text-emerald-500','bg'=>'bg-emerald-50'],
        'issue_added'       => ['icon'=>'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z','color'=>'text-red-500',    'bg'=>'bg-red-50'],
        'issue_updated'     => ['icon'=>'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z',           'color'=>'text-amber-500',  'bg'=>'bg-amber-50'],
        'metric_updated'    => ['icon'=>'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6',                                                                                                     'color'=>'text-violet-500', 'bg'=>'bg-violet-50'],
        'page_added'        => ['icon'=>'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1','color'=>'text-sky-500',    'bg'=>'bg-sky-50'],
        'contract_updated'  => ['icon'=>'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',           'color'=>'text-indigo-500', 'bg'=>'bg-indigo-50'],
        default             => ['icon'=>'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0',                                                                           'color'=>'text-slate-500',  'bg'=>'bg-slate-50'],
    };
}
