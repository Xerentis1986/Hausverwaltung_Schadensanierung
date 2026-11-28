<?php
if (!function_exists('db')) {
    return ['success' => false, 'message' => 'Datenbank nicht verfügbar'];
}
$pdo = db()->getConnection();
$pdo->exec("CREATE TABLE IF NOT EXISTS document_layout_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    doc_type VARCHAR(40) NOT NULL,
    name VARCHAR(120) NOT NULL,
    layout_json LONGTEXT NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_doc_type (doc_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS document_layout_template_versions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    template_id INT NOT NULL,
    version_no INT NOT NULL,
    action_type VARCHAR(32) NOT NULL,
    name VARCHAR(120) NOT NULL,
    layout_json LONGTEXT NOT NULL,
    changed_by INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_template (template_id),
    FOREIGN KEY (template_id) REFERENCES document_layout_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
return ['success' => true];
