<?php
/**
 * PDF Download Endpunkt für alle Belege
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/pdf_export.php';

Auth::requireLogin();

$type = $_GET['type'] ?? '';
$id = intval($_GET['id'] ?? 0);

if (!$type || !$id) {
    die('Fehlende Parameter');
}

$allowedTypes = ['offer', 'order', 'invoice'];

if (!in_array($type, $allowedTypes)) {
    die('Unbekannter Dokumenttyp');
}

try {
    generatePDF($type, $id, true);
} catch (Exception $e) {
    die('Fehler: ' . htmlspecialchars($e->getMessage()));
}
