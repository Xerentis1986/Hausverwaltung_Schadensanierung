<?php
/**
 * Tabellen + Standard-Katalog
 */
require_once __DIR__ . '/includes/FensterKonfigurator.php';

if (!function_exists('db')) {
    return ['success' => false, 'message' => 'Datenbank nicht verfügbar'];
}

try {
    FensterKonfigurator::ensureSchema();
    FensterKonfigurator::migrateCatalogUniqueKey();
    FensterKonfigurator::seedCatalogIfEmpty();
    return ['success' => true, 'message' => 'Fenster-Konfigurator installiert (Katalog bereit).'];
} catch (Throwable $e) {
    return ['success' => false, 'message' => $e->getMessage()];
}
