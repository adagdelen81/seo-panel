<?php
$database_url = getenv('DATABASE_URL');

if ($database_url) {
    $parts = parse_url($database_url);
    $host = $parts['host'] ?? 'localhost';
    $port = $parts['port'] ?? 5432;
    $dbname = ltrim($parts['path'] ?? '/postgres', '/');
    $user = $parts['user'] ?? 'postgres';
    $pass = $parts['pass'] ?? '';

    try {
        $dsn = "pgsql:host=$host;port=$port;dbname=$dbname";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        die("Veritabanı bağlantısı kurulamadı: " . $e->getMessage());
    }
} else {
    $db_host    = 'localhost';
    $db_name    = 'alidagde_seopanel';
    $db_user    = 'alidagde_seopanel';
    $db_pass    = 'YOUR_DB_PASSWORD';
    $db_charset = 'utf8mb4';

    try {
        $dsn = "mysql:host=$db_host;dbname=$db_name;charset=$db_charset";
        $pdo = new PDO($dsn, $db_user, $db_pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        die("Veritabanı bağlantısı kurulamadı: " . $e->getMessage());
    }
}

// --- Temel tablolar ---
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS task_attachments (
        id " . ($database_url ? "SERIAL" : "INT AUTO_INCREMENT") . " PRIMARY KEY,
        task_id INT NOT NULL REFERENCES tasks(id) ON DELETE CASCADE,
        type VARCHAR(20) NOT NULL DEFAULT 'file',
        file_name VARCHAR(255),
        file_path VARCHAR(500),
        file_size INT DEFAULT 0,
        url VARCHAR(1000),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (PDOException $e) {}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS target_page_groups (
        id " . ($database_url ? "SERIAL" : "INT AUTO_INCREMENT") . " PRIMARY KEY,
        project_id INT NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
        name VARCHAR(200) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (PDOException $e) {}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS target_pages (
        id " . ($database_url ? "SERIAL" : "INT AUTO_INCREMENT") . " PRIMARY KEY,
        project_id INT NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
        url VARCHAR(500) NOT NULL,
        keyword VARCHAR(300) NOT NULL,
        group_id INT DEFAULT NULL REFERENCES target_page_groups(id) ON DELETE SET NULL,
        sort_order INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (PDOException $e) {}

try {
    if ($database_url) {
        $pdo->exec("ALTER TABLE tasks ADD COLUMN IF NOT EXISTS target_page_id INT DEFAULT NULL REFERENCES target_pages(id) ON DELETE SET NULL");
        $pdo->exec("ALTER TABLE target_pages ADD COLUMN IF NOT EXISTS group_id INT DEFAULT NULL REFERENCES target_page_groups(id) ON DELETE SET NULL");
        $pdo->exec("ALTER TABLE target_pages ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0");
    } else {
        try { $pdo->exec("ALTER TABLE tasks ADD COLUMN target_page_id INT DEFAULT NULL"); } catch (PDOException $e) {}
        try { $pdo->exec("ALTER TABLE target_pages ADD COLUMN group_id INT DEFAULT NULL"); } catch (PDOException $e) {}
        try { $pdo->exec("ALTER TABLE target_pages ADD COLUMN sort_order INT NOT NULL DEFAULT 0"); } catch (PDOException $e) {}
    }
} catch (PDOException $e) {}

// --- Migration: proje sözleşme alanları ve ödeme tablosu ---
if (!$database_url) {
    $newCols = [
        "ALTER TABLE projects ADD COLUMN website varchar(300) DEFAULT NULL AFTER description",
        "ALTER TABLE projects ADD COLUMN contract_type enum('periodik','sabit') DEFAULT NULL AFTER website",
        "ALTER TABLE projects ADD COLUMN contract_duration int(11) DEFAULT NULL AFTER contract_type",
        "ALTER TABLE projects ADD COLUMN contract_start_date date DEFAULT NULL AFTER contract_duration",
        "ALTER TABLE projects ADD COLUMN contract_end_date date DEFAULT NULL AFTER contract_start_date",
    ];
    foreach ($newCols as $sql) { try { $pdo->exec($sql); } catch (PDOException $e) {} }

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            payment_day TINYINT DEFAULT NULL,
            grace_days TINYINT NOT NULL DEFAULT 0,
            amount_net DECIMAL(12,2) NOT NULL,
            vat_enabled TINYINT(1) NOT NULL DEFAULT 1,
            amount_total DECIMAL(12,2) NOT NULL,
            due_date DATE DEFAULT NULL,
            status ENUM('beklemede','odendi','gecikti','iptal') NOT NULL DEFAULT 'beklemede',
            period_label VARCHAR(50) DEFAULT NULL,
            note TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
}

// --- Migration: companies tablosu ve kullanıcı rolleri ---
if (!$database_url) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS companies (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(200) NOT NULL,
            website VARCHAR(300) DEFAULT NULL,
            phone VARCHAR(50) DEFAULT NULL,
            address TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}

    try { $pdo->exec("ALTER TABLE users ADD COLUMN company_id INT DEFAULT NULL AFTER role"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE users ADD COLUMN title VARCHAR(100) DEFAULT NULL AFTER company_id"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS display_name VARCHAR(200) DEFAULT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE users ADD COLUMN display_name VARCHAR(200) DEFAULT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE projects ADD COLUMN company_id INT DEFAULT NULL AFTER client_id"); } catch (PDOException $e) {}

    try {
        $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin','staff','company_owner','company_member','client') NOT NULL DEFAULT 'company_member'");
    } catch (PDOException $e) {}

    try {
        $clients = $pdo->query("SELECT * FROM users WHERE role = 'client'")->fetchAll();
        foreach ($clients as $c) {
            $existing = $pdo->prepare("SELECT id FROM users WHERE id = ? AND company_id IS NOT NULL");
            $existing->execute([$c['id']]);
            if ($existing->fetch()) continue;
            $pdo->prepare("INSERT INTO companies (name) VALUES (?)")->execute([$c['name'] . ' Firması']);
            $companyId = $pdo->lastInsertId();
            $pdo->prepare("UPDATE users SET role = 'company_owner', company_id = ?, title = 'Firma Yetkilisi' WHERE id = ?")
                ->execute([$companyId, $c['id']]);
            $pdo->prepare("UPDATE projects SET company_id = ? WHERE client_id = ?")
                ->execute([$companyId, $c['id']]);
        }
    } catch (PDOException $e) {}
}

// --- Migration: fatura alanları, görev ay/hafta, milestone tablosu ---
if (!$database_url) {
    $companyCols = [
        "ALTER TABLE companies ADD COLUMN email VARCHAR(200) DEFAULT NULL AFTER name",
        "ALTER TABLE companies ADD COLUMN tax_number VARCHAR(50) DEFAULT NULL AFTER phone",
        "ALTER TABLE companies ADD COLUMN billing_address TEXT DEFAULT NULL AFTER tax_number",
        "ALTER TABLE companies ADD COLUMN billing_district VARCHAR(100) DEFAULT NULL AFTER billing_address",
        "ALTER TABLE companies ADD COLUMN billing_city VARCHAR(100) DEFAULT NULL AFTER billing_district",
    ];
    foreach ($companyCols as $sql) { try { $pdo->exec($sql); } catch (PDOException $e) {} }

    try { $pdo->exec("ALTER TABLE tasks ADD COLUMN work_month TINYINT DEFAULT NULL AFTER sort_order"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE tasks ADD COLUMN milestone_id INT DEFAULT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE tasks ADD CONSTRAINT fk_tasks_milestone FOREIGN KEY (milestone_id) REFERENCES project_milestones(id) ON DELETE SET NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE tasks ADD COLUMN work_week TINYINT DEFAULT NULL AFTER work_month"); } catch (PDOException $e) {}

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_milestones (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            title VARCHAR(300) NOT NULL,
            description TEXT DEFAULT NULL,
            due_date DATE DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
    // due_date kolonu yoksa ekle (mevcut kurulumlar için)
    try { $pdo->exec("ALTER TABLE project_milestones ADD COLUMN due_date DATE DEFAULT NULL"); } catch (PDOException $e) {}
}

// --- Migration: Şablon Sistemi ---
if (!$database_url) {

    // Şablon grubu (bir tip altında birden fazla şablon olabilir)
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            type_id INT DEFAULT NULL,
            name VARCHAR(300) NOT NULL,
            description TEXT DEFAULT NULL,
            sort_order INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (type_id) REFERENCES project_types(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}

    // Şablon milestone'ları
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_template_milestones (
            id INT AUTO_INCREMENT PRIMARY KEY,
            template_id INT NOT NULL,
            title VARCHAR(300) NOT NULL,
            sort_order INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (template_id) REFERENCES project_templates(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}

    // Şablon görev satırları
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_template_tasks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            template_id INT NOT NULL,
            template_milestone_id INT DEFAULT NULL,
            title VARCHAR(500) NOT NULL,
            description TEXT DEFAULT NULL,
            priority ENUM('dusuk','normal','yuksek','kritik') DEFAULT 'normal',
            category_id INT DEFAULT NULL,
            sort_order INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (template_id) REFERENCES project_templates(id) ON DELETE CASCADE,
            FOREIGN KEY (template_milestone_id) REFERENCES project_template_milestones(id) ON DELETE SET NULL,
            FOREIGN KEY (category_id) REFERENCES task_categories(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}

    // Mevcut kurulumlar için template_milestone_id kolonu ekle
    try { $pdo->exec("ALTER TABLE project_template_tasks ADD COLUMN template_milestone_id INT DEFAULT NULL"); } catch (PDOException $e) {}
}

// --- Migration: Proje Tipleri ---
if (!$database_url) {

    // 1. project_types tablosu
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_types (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(200) NOT NULL,
            slug VARCHAR(100) NOT NULL UNIQUE,
            description TEXT DEFAULT NULL,
            color VARCHAR(20) DEFAULT '#3b82f6',
            icon VARCHAR(100) DEFAULT 'briefcase',
            -- Sekme görünürlüğü
            show_target_pages TINYINT(1) DEFAULT 1,
            show_issues       TINYINT(1) DEFAULT 1,
            show_gsc          TINYINT(1) DEFAULT 0,
            show_contract     TINYINT(1) DEFAULT 1,
            show_work_period  TINYINT(1) DEFAULT 1,
            -- Görev alanları (JSON array: hangi alanlar aktif)
            task_fields JSON DEFAULT NULL,
            -- Genel ayarlar (genişletilebilir JSON)
            settings JSON DEFAULT NULL,
            sort_order INT DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}

    // 2. Varsayılan 'SEO Hizmeti' tipi
    try {
        $existing = $pdo->query("SELECT COUNT(*) as cnt FROM project_types WHERE slug='seo-hizmeti'")->fetch();
        if ((int)$existing['cnt'] === 0) {
            $defaultFields = json_encode([
                'title','description','priority','status','assignee',
                'category','target_page','work_month','attachments'
            ]);
            $defaultSettings = json_encode([
                'default_task_priority' => 'normal',
                'milestone_enabled'     => true,
            ]);
            $pdo->prepare("INSERT INTO project_types
                (name, slug, description, color, icon, show_target_pages, show_issues, show_gsc, show_contract, show_work_period, task_fields, settings, sort_order)
                VALUES (?, ?, ?, ?, ?, 1, 1, 0, 1, 1, ?, ?, 0)")
                ->execute([
                    'SEO Hizmeti', 'seo-hizmeti',
                    'Arama motoru optimizasyonu hizmet projeleri',
                    '#3b82f6', 'search',
                    $defaultFields, $defaultSettings
                ]);
        }
    } catch (PDOException $e) {}

    // 3. projects tablosuna type_id kolonu ekle
    try { $pdo->exec("ALTER TABLE projects ADD COLUMN type_id INT DEFAULT NULL AFTER name"); } catch (PDOException $e) {}
    try {
        $pdo->exec("ALTER TABLE projects ADD CONSTRAINT fk_projects_type
            FOREIGN KEY (type_id) REFERENCES project_types(id) ON DELETE SET NULL");
    } catch (PDOException $e) {}

    // 4. Mevcut projeleri SEO Hizmeti tipine bağla
    try {
        $seoTypeId = $pdo->query("SELECT id FROM project_types WHERE slug='seo-hizmeti' LIMIT 1")->fetchColumn();
        if ($seoTypeId) {
            $pdo->prepare("UPDATE projects SET type_id = ? WHERE type_id IS NULL")->execute([$seoTypeId]);
        }
    } catch (PDOException $e) {}

    // 5. task_categories tablosuna type_id ekle
    try { $pdo->exec("ALTER TABLE tasks ADD COLUMN IF NOT EXISTS due_date DATE DEFAULT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE tasks ADD COLUMN due_date DATE DEFAULT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE tasks ADD COLUMN IF NOT EXISTS completed_at DATE DEFAULT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE tasks ADD COLUMN completed_at DATE DEFAULT NULL"); } catch (PDOException $e) {}
    // Mevcut tamamlanmış görevler için due_date'i completed_at'e kopyala
    try { $pdo->exec("UPDATE tasks SET completed_at = due_date WHERE status = 'tamamlandı' AND completed_at IS NULL AND due_date IS NOT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE task_categories ADD COLUMN type_id INT DEFAULT NULL AFTER color"); } catch (PDOException $e) {}
    try {
        $pdo->exec("ALTER TABLE task_categories ADD CONSTRAINT fk_categories_type
            FOREIGN KEY (type_id) REFERENCES project_types(id) ON DELETE SET NULL");
    } catch (PDOException $e) {}

    // 6. Mevcut kategorileri SEO Hizmeti tipine bağla
    try {
        $seoTypeId = $pdo->query("SELECT id FROM project_types WHERE slug='seo-hizmeti' LIMIT 1")->fetchColumn();
        if ($seoTypeId) {
            $pdo->prepare("UPDATE task_categories SET type_id = ? WHERE type_id IS NULL")->execute([$seoTypeId]);
        }
    } catch (PDOException $e) {}

    // 7. Görev şablonları tablosu
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_type_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            type_id INT NOT NULL,
            title VARCHAR(500) NOT NULL,
            description TEXT DEFAULT NULL,
            category_id INT DEFAULT NULL,
            priority ENUM('dusuk','normal','yuksek','kritik') DEFAULT 'normal',
            sort_order INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (type_id) REFERENCES project_types(id) ON DELETE CASCADE,
            FOREIGN KEY (category_id) REFERENCES task_categories(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
}

// --- Migration: projects client_id → company_id düzeltmesi ---
if (!$database_url) {
    try {
        // Önce foreign key constraint'i kaldır
        $pdo->exec("ALTER TABLE projects DROP FOREIGN KEY projects_ibfk_1");
    } catch (PDOException $e) {}

    try {
        // company_id kolonu yoksa ekle
        $pdo->exec("ALTER TABLE projects ADD COLUMN company_id INT DEFAULT NULL AFTER client_id");
    } catch (PDOException $e) {}

    try {
        // Mevcut client_id değerlerini company_id'ye kopyala (eğer companies tablosunda eşleşiyorsa)
        // Önce companies tablosundaki kullanıcı eşleşmesine göre aktar
        $pdo->exec("UPDATE projects p
            INNER JOIN companies c ON c.id = p.client_id
            SET p.company_id = p.client_id
            WHERE p.company_id IS NULL AND p.client_id IS NOT NULL");
    } catch (PDOException $e) {}

    try {
        // client_id kolonunu kaldır
        $pdo->exec("ALTER TABLE projects DROP COLUMN client_id");
    } catch (PDOException $e) {}

    try {
        // company_id için yeni foreign key ekle
        $pdo->exec("ALTER TABLE projects ADD CONSTRAINT fk_projects_company
            FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL");
    } catch (PDOException $e) {}
}

// --- Migration: GSC entegrasyonu ---
if (!$database_url) {
    // Proje tablosuna GSC alanları
    $gscCols = [
        "ALTER TABLE projects ADD COLUMN gsc_enabled TINYINT(1) DEFAULT 0 AFTER contract_end_date",
        "ALTER TABLE projects ADD COLUMN gsc_site_url VARCHAR(300) DEFAULT NULL AFTER gsc_enabled",
    ];
    foreach ($gscCols as $sql) { try { $pdo->exec($sql); } catch (PDOException $e) {} }

    // GSC günlük genel istatistikler
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS gsc_daily_stats (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            stat_date DATE NOT NULL,
            clicks INT DEFAULT 0,
            impressions INT DEFAULT 0,
            ctr DECIMAL(6,4) DEFAULT 0,
            position DECIMAL(6,2) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_project_date (project_id, stat_date),
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}

    // GSC sayfa bazlı istatistikler
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS gsc_page_stats (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            stat_date DATE NOT NULL,
            page_url VARCHAR(1000) NOT NULL,
            clicks INT DEFAULT 0,
            impressions INT DEFAULT 0,
            ctr DECIMAL(6,4) DEFAULT 0,
            position DECIMAL(6,2) DEFAULT 0,
            UNIQUE KEY unique_project_date_page (project_id, stat_date, page_url(500)),
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}

    // GSC sorgu (anahtar kelime) istatistikleri
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS gsc_query_stats (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            stat_date DATE NOT NULL,
            query VARCHAR(500) NOT NULL,
            clicks INT DEFAULT 0,
            impressions INT DEFAULT 0,
            ctr DECIMAL(6,4) DEFAULT 0,
            position DECIMAL(6,2) DEFAULT 0,
            UNIQUE KEY unique_project_date_query (project_id, stat_date, query(200)),
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
}

// --- Migration: Sorunlar (issues) tablosu ---
if (!$database_url) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS issues (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            target_page_id INT DEFAULT NULL,
            category_id INT DEFAULT NULL,
            title VARCHAR(500) NOT NULL,
            description TEXT DEFAULT NULL,
            status ENUM('beklemede','cozuluyor','cozuldu') NOT NULL DEFAULT 'beklemede',
            priority ENUM('dusuk','normal','yuksek','kritik') NOT NULL DEFAULT 'normal',
            assignee_id INT DEFAULT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
            FOREIGN KEY (target_page_id) REFERENCES target_pages(id) ON DELETE SET NULL,
            FOREIGN KEY (category_id) REFERENCES task_categories(id) ON DELETE SET NULL,
            FOREIGN KEY (assignee_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS issue_attachments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            issue_id INT NOT NULL,
            type VARCHAR(20) NOT NULL DEFAULT 'file',
            file_name VARCHAR(255),
            file_path VARCHAR(500),
            file_size INT DEFAULT 0,
            url VARCHAR(1000),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (issue_id) REFERENCES issues(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
}

// --- Migration: Issue Metrik Alanları ---
if (!$database_url) {
    // show_metrics kolonu
    try { $pdo->exec("ALTER TABLE project_types ADD COLUMN show_metrics TINYINT(1) DEFAULT 1"); } catch (PDOException $e) {}
    // target_value VARCHAR'a çevir
    try { $pdo->exec("ALTER TABLE project_metrics MODIFY COLUMN target_value VARCHAR(100) DEFAULT NULL"); } catch (PDOException $e) {}

    $issueMetricCols = [
        "ALTER TABLE issues ADD COLUMN metric_label VARCHAR(200) DEFAULT NULL",
        "ALTER TABLE issues ADD COLUMN metric_value INT DEFAULT NULL",
        "ALTER TABLE issues ADD COLUMN affected_pages INT DEFAULT NULL",
        "ALTER TABLE issues ADD COLUMN resolved_label VARCHAR(200) DEFAULT NULL",
        "ALTER TABLE issues ADD COLUMN resolved_value INT DEFAULT NULL",
        "ALTER TABLE issues ADD COLUMN show_on_project TINYINT(1) NOT NULL DEFAULT 0",
    ];
    foreach ($issueMetricCols as $sql) {
        try { $pdo->exec($sql); } catch (PDOException $e) {}
    }
}

// --- Migration: Issue İlerleme Geçmişi ---
if (!$database_url) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS issue_progress (
            id INT AUTO_INCREMENT PRIMARY KEY,
            issue_id INT NOT NULL,
            resolved_value INT NOT NULL,
            resolved_label VARCHAR(200) DEFAULT NULL,
            note TEXT DEFAULT NULL,
            recorded_at DATE NOT NULL DEFAULT (CURDATE()),
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (issue_id) REFERENCES issues(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
}

// --- Migration: Proje Metrik Geçmişi ---
if (!$database_url) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_metric_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            metric_id INT NOT NULL,
            amount INT NOT NULL DEFAULT 0,
            work_month INT DEFAULT NULL,
            note VARCHAR(500) DEFAULT NULL,
            recorded_at DATE NOT NULL,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (metric_id) REFERENCES project_metrics(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
}

// --- Migration: Proje Metrikleri ---
if (!$database_url) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_metrics (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            label VARCHAR(300) NOT NULL,
            value INT NOT NULL DEFAULT 0,
            target_value VARCHAR(100) DEFAULT NULL, -- birim etiketi (ör: sayfa, adet)
            show_on_overview TINYINT(1) NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
}

// --- Migration: Proje Bildirimleri ---
if (!$database_url) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            company_id INT NOT NULL,
            type VARCHAR(50) NOT NULL,        -- task_added, task_done, issue_added, issue_updated, metric_updated, page_added, contract_updated
            title VARCHAR(300) NOT NULL,
            body VARCHAR(500) DEFAULT NULL,
            actor_name VARCHAR(150) DEFAULT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    } catch (PDOException $e) {}
}

// --- Migration: Proje Notları ---
if (!$database_url) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            title VARCHAR(300) NOT NULL,
            body TEXT DEFAULT NULL,
            category_id INT DEFAULT NULL,
            is_done TINYINT(1) NOT NULL DEFAULT 0,
            is_visible TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
            FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
}
if (!$database_url) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_note_attachments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            note_id INT NOT NULL,
            type ENUM('file','link') NOT NULL DEFAULT 'file',
            file_name VARCHAR(300) NOT NULL,
            file_path VARCHAR(500) DEFAULT NULL,
            url VARCHAR(1000) DEFAULT NULL,
            file_size INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (note_id) REFERENCES project_notes(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
}

// --- Migration: Timeline ---
if (!$database_url) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_timeline_nodes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            title VARCHAR(300) NOT NULL,
            date_start DATE DEFAULT NULL,
            date_end DATE DEFAULT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_done TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE project_timeline_nodes ADD COLUMN is_done TINYINT(1) NOT NULL DEFAULT 0"); } catch (PDOException $e) {}
}
if (!$database_url) {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS project_timeline_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            node_id INT NOT NULL,
            label VARCHAR(300) NOT NULL,
            note VARCHAR(200) DEFAULT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_done TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (node_id) REFERENCES project_timeline_nodes(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE project_timeline_items ADD COLUMN is_done TINYINT(1) NOT NULL DEFAULT 0"); } catch (PDOException $e) {}
}

// --- Migration: Milestone sort_order ---
if (!$database_url) {
    $msColumnAdded = false;
    try {
        $pdo->exec("ALTER TABLE project_milestones ADD COLUMN sort_order INT NOT NULL DEFAULT 0");
        $msColumnAdded = true; // Kolon yeni eklendi, sıralama ata
    } catch (PDOException $e) {}
    // Sadece kolon yeni eklendiyse created_at sırasına göre sort_order ata
    if ($msColumnAdded) {
        try {
            $pdo->exec("SET @row := -1");
            $pdo->exec("UPDATE project_milestones SET sort_order = (@row := @row + 1) ORDER BY project_id ASC, created_at ASC");
        } catch (PDOException $e) {}
    }
}

// --- Migration: Optimizasyon Kategorileri ---
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS opt_categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        color VARCHAR(7) NOT NULL DEFAULT '#6366f1',
        icon VARCHAR(50) NOT NULL DEFAULT 'tag',
        sort_order INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (PDOException $e) {}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS opt_subcategories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        category_id INT NOT NULL,
        name VARCHAR(100) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (category_id) REFERENCES opt_categories(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (PDOException $e) {}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS opt_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        target_page_id INT NOT NULL,
        category_id INT NOT NULL,
        subcategory_id INT DEFAULT NULL,
        content TEXT NOT NULL,
        is_used TINYINT(1) NOT NULL DEFAULT 0,
        sort_order INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (target_page_id) REFERENCES target_pages(id) ON DELETE CASCADE,
        FOREIGN KEY (category_id) REFERENCES opt_categories(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (PDOException $e) {}

// --- Migration: Optimizasyon Durum Takibi ---
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS page_opt_status (
        id INT AUTO_INCREMENT PRIMARY KEY,
        target_page_id INT NOT NULL,
        category_id INT NOT NULL,
        subcategory_id INT DEFAULT NULL,
        status ENUM('beklemede','devam_ediyor','tamamlandi') NOT NULL DEFAULT 'beklemede',
        note TEXT DEFAULT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (target_page_id) REFERENCES target_pages(id) ON DELETE CASCADE,
        FOREIGN KEY (category_id) REFERENCES opt_categories(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (PDOException $e) {}

// --- Migration: tasks.opt_subcategory_id ---
try {
    $col = $pdo->query("SHOW COLUMNS FROM tasks LIKE 'opt_subcategory_id'")->fetch();
    if (!$col) {
        $pdo->exec("ALTER TABLE tasks ADD COLUMN opt_subcategory_id INT DEFAULT NULL");
    }
} catch (PDOException $e) {}

// --- Migration: GSC sayfa+sorgu istatistikleri (optimize) ---
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS gsc_page_query_stats (
        id INT AUTO_INCREMENT PRIMARY KEY,
        project_id INT NOT NULL,
        stat_date DATE NOT NULL,
        page_url VARCHAR(500) NOT NULL,
        query VARCHAR(300) NOT NULL,
        clicks INT DEFAULT 0,
        impressions INT DEFAULT 0,
        ctr DECIMAL(6,4) DEFAULT 0,
        position DECIMAL(6,2) DEFAULT 0,
        UNIQUE KEY unique_page_query (project_id, stat_date, page_url(150), query(150)),
        INDEX idx_project_page_date (project_id, page_url(150), stat_date),
        FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=COMPRESSED");
} catch (PDOException $e) {}
