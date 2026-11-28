<?php
/**
 * Stellt Poolshop-CMS-Daten aus export_poolshop_cms.php wieder her.
 *
 * Aufruf: php scripts/restore_poolshop_cms.php pfad/zum/cms_snapshot.json
 */
declare(strict_types=1);

require_once __DIR__ . '/../db/database.php';

if ($argc < 2) {
    fwrite(STDERR, "Usage: php restore_poolshop_cms.php snapshot.json\n");
    exit(1);
}

$path = $argv[1];
if (!is_readable($path)) {
    fwrite(STDERR, "Datei nicht lesbar: {$path}\n");
    exit(1);
}

$data = json_decode((string) file_get_contents($path), true);
if (!is_array($data)) {
    fwrite(STDERR, "Ungültiges JSON.\n");
    exit(1);
}

if (!initDatabase()) {
    fwrite(STDERR, "Datenbank nicht verfügbar.\n");
    exit(1);
}

$db = db();

if ($db->tableExists('website_menu_items') && !empty($data['menu_items'])) {
    $db->query('DELETE FROM website_menu_items');
    foreach ($data['menu_items'] as $row) {
        unset($row['id']);
        $db->insert('website_menu_items', $row);
    }
}

if ($db->tableExists('website_menus') && !empty($data['menus'])) {
    $db->query('DELETE FROM website_menus');
    foreach ($data['menus'] as $row) {
        unset($row['id']);
        $db->insert('website_menus', $row);
    }
}

if ($db->tableExists('website_pages') && !empty($data['pages'])) {
    $db->query('DELETE FROM website_pages');
    foreach ($data['pages'] as $row) {
        unset($row['id']);
        $db->insert('website_pages', $row);
    }
}

if ($db->tableExists('company_settings') && !empty($data['settings'])) {
    foreach ($data['settings'] as $row) {
        $key = (string) ($row['setting_key'] ?? '');
        if ($key === '') {
            continue;
        }
        $exists = $db->fetchOne('SELECT id FROM company_settings WHERE setting_key = ?', [$key]);
        if ($exists) {
            $db->update('company_settings', ['setting_value' => (string) ($row['setting_value'] ?? '')], 'setting_key = ?', [$key]);
        } else {
            $db->insert('company_settings', ['setting_key' => $key, 'setting_value' => (string) ($row['setting_value'] ?? '')]);
        }
    }
}

echo "Restore abgeschlossen aus: {$path}\n";
