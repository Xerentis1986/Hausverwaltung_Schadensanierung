<?php
/**
 * Lieferant löschen
 */

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';

Auth::requireLogin();
initDatabase();

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    header('Location: index.php?error=' . urlencode('Keine Lieferanten-ID angegeben'));
    exit;
}

$supplier = db()->fetchOne('SELECT id, company_name FROM suppliers WHERE id = ?', [$id]);
if (!$supplier) {
    header('Location: index.php?error=' . urlencode('Lieferant nicht gefunden'));
    exit;
}

try {
    db()->delete('suppliers', 'id = ?', [$id]);
    header('Location: index.php?success=' . urlencode('Lieferant gelöscht'));
} catch (Throwable $e) {
    header('Location: index.php?error=' . urlencode('Lieferant konnte nicht gelöscht werden (evtl. noch verknüpft).'));
}
exit;
