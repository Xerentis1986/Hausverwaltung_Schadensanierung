<?php
/**
 * Optionaler Installer (ZIP/Add-on). Kernmodul nutzt DB-Updates 2.79.0 / 2.80.0.
 *
 * @return array{success: bool, message?: string}
 */
if (!function_exists('db')) {
    return ['success' => false, 'message' => 'Datenbank nicht verfügbar'];
}

try {
    $pdo = db()->getConnection();

    $pdo->exec("CREATE TABLE IF NOT EXISTS price_adjustment_runs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        number VARCHAR(40) NOT NULL,
        name VARCHAR(200) NOT NULL,
        notes TEXT NULL,
        status ENUM('draft','previewed','applied','undone','cancelled') NOT NULL DEFAULT 'draft',
        action_type VARCHAR(40) NOT NULL,
        action_value DECIMAL(12,4) NOT NULL DEFAULT 0,
        action_direction ENUM('up','down') NOT NULL DEFAULT 'up',
        filter_category_id INT NULL,
        filter_discount_group VARCHAR(80) NULL,
        filter_hauptwarengruppe VARCHAR(120) NULL,
        filter_supplier_id INT NULL,
        filter_article_id INT NULL,
        filter_search VARCHAR(255) NULL,
        filter_is_active TINYINT(1) NULL DEFAULT 1,
        affected_count INT NOT NULL DEFAULT 0,
        skipped_trial_count INT NOT NULL DEFAULT 0,
        sum_ek_diff DECIMAL(14,2) NOT NULL DEFAULT 0,
        sum_vk_diff DECIMAL(14,2) NOT NULL DEFAULT 0,
        created_by INT NULL,
        applied_by INT NULL,
        applied_at DATETIME NULL,
        undone_by INT NULL,
        undone_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_price_adj_number (number),
        INDEX idx_price_adj_status (status),
        INDEX idx_price_adj_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS price_adjustment_lines (
        id INT AUTO_INCREMENT PRIMARY KEY,
        run_id INT NOT NULL,
        article_id INT NOT NULL,
        article_number VARCHAR(80) NOT NULL DEFAULT '',
        article_name VARCHAR(255) NOT NULL DEFAULT '',
        old_purchase_price DECIMAL(12,4) NOT NULL DEFAULT 0,
        new_purchase_price DECIMAL(12,4) NOT NULL DEFAULT 0,
        old_selling_price DECIMAL(12,4) NOT NULL DEFAULT 0,
        new_selling_price DECIMAL(12,4) NOT NULL DEFAULT 0,
        old_vk_markup_percent DECIMAL(10,4) NULL,
        new_vk_markup_percent DECIMAL(10,4) NULL,
        skipped_trial TINYINT(1) NOT NULL DEFAULT 0,
        applied TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_price_adj_line (run_id, article_id),
        INDEX idx_price_adj_lines_run (run_id),
        INDEX idx_price_adj_lines_article (article_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS price_adjustment_audit (
        id INT AUTO_INCREMENT PRIMARY KEY,
        run_id INT NOT NULL,
        user_id INT NULL,
        action VARCHAR(50) NOT NULL,
        details VARCHAR(1000) NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_price_adj_audit_run (run_id, created_at),
        INDEX idx_price_adj_audit_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS price_promotions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        number VARCHAR(40) NOT NULL,
        name VARCHAR(200) NOT NULL,
        notes TEXT NULL,
        status ENUM('draft','scheduled','active','ended','cancelled') NOT NULL DEFAULT 'draft',
        valid_from DATE NOT NULL,
        valid_to DATE NOT NULL,
        action_type VARCHAR(40) NOT NULL,
        action_value DECIMAL(12,4) NOT NULL DEFAULT 0,
        action_direction ENUM('up','down') NOT NULL DEFAULT 'up',
        filter_category_id INT NULL,
        filter_discount_group VARCHAR(80) NULL,
        filter_hauptwarengruppe VARCHAR(120) NULL,
        filter_supplier_id INT NULL,
        filter_article_id INT NULL,
        filter_search VARCHAR(255) NULL,
        filter_is_active TINYINT(1) NULL DEFAULT 1,
        affected_count INT NOT NULL DEFAULT 0,
        skipped_trial_count INT NOT NULL DEFAULT 0,
        skipped_overlap_count INT NOT NULL DEFAULT 0,
        sum_vk_diff DECIMAL(14,2) NOT NULL DEFAULT 0,
        created_by INT NULL,
        activated_by INT NULL,
        activated_at DATETIME NULL,
        ended_by INT NULL,
        ended_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_price_promo_number (number),
        INDEX idx_price_promo_status (status),
        INDEX idx_price_promo_dates (valid_from, valid_to),
        INDEX idx_price_promo_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS price_promotion_lines (
        id INT AUTO_INCREMENT PRIMARY KEY,
        promotion_id INT NOT NULL,
        article_id INT NOT NULL,
        article_number VARCHAR(80) NOT NULL DEFAULT '',
        article_name VARCHAR(255) NOT NULL DEFAULT '',
        base_selling_price DECIMAL(12,4) NOT NULL DEFAULT 0,
        promo_selling_price DECIMAL(12,4) NOT NULL DEFAULT 0,
        base_vk_markup_percent DECIMAL(10,4) NULL,
        promo_vk_markup_percent DECIMAL(10,4) NULL,
        skipped_trial TINYINT(1) NOT NULL DEFAULT 0,
        skipped_overlap TINYINT(1) NOT NULL DEFAULT 0,
        applied TINYINT(1) NOT NULL DEFAULT 0,
        restored TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_price_promo_line (promotion_id, article_id),
        INDEX idx_price_promo_lines_promo (promotion_id),
        INDEX idx_price_promo_lines_article (article_id),
        INDEX idx_price_promo_lines_applied (applied, restored)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS price_promotion_audit (
        id INT AUTO_INCREMENT PRIMARY KEY,
        promotion_id INT NOT NULL,
        user_id INT NULL,
        action VARCHAR(50) NOT NULL,
        details VARCHAR(1000) NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_price_promo_audit_promo (promotion_id, created_at),
        INDEX idx_price_promo_audit_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $settingsFile = dirname(__DIR__) . '/settings/settings.class.php';
    if (is_file($settingsFile)) {
        require_once $settingsFile;
        if (method_exists('Settings', 'ensureMissingModulePermissionKeys')) {
            Settings::ensureMissingModulePermissionKeys();
        }
        $perms = Settings::getModulePermissions();
        $changed = false;
        foreach ($perms as $role => $map) {
            if ($role === 'monteur') {
                continue;
            }
            if (empty($map['preispflege'])) {
                $perms[$role]['preispflege'] = true;
                $changed = true;
            }
        }
        if ($changed) {
            Settings::saveModulePermissions($perms);
        }
    }

    return ['success' => true, 'message' => 'Preispflege-Tabellen (inkl. Preisaktionen) und Rechte bereit.'];
} catch (Throwable $e) {
    return ['success' => false, 'message' => 'install.php: ' . $e->getMessage()];
}
