<?php
/**
 * Rechnung löschen - Weiterleitung zur Bestätigungsseite
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$invoiceId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($invoiceId <= 0) {
    header('Location: index.php?error=Keine gültige Rechnungs-ID');
    exit;
}

// Master: direkt löschen. Sonst Bestätigungsseite mit Admin-Passwort.
if (Auth::isMasterUser()) {
    header('Location: delete_process.php?id=' . $invoiceId . '&confirmed=1');
    exit;
}
header('Location: delete_confirm.php?id=' . $invoiceId);
exit;
