<?php
/**
 * Modul-Framework laden (einbinden nach database.php)
 */

require_once __DIR__ . '/ModuleManager.php';

if (function_exists('db')) {
    try {
        ModuleManager::boot();
    } catch (Throwable $e) {
        error_log('ModuleManager::boot fehlgeschlagen: ' . $e->getMessage());
    }
}
