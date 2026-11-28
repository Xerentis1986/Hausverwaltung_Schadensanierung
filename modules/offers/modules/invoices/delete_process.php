<?php
/**
 * Rechnung löschen - Verarbeitung (in Papierkorb verschieben)
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../db/trash_system.php';

try {
    initDatabase();
} catch (Exception $e) {
    die('<h2>Datenbank-Fehler</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>');
}

Auth::requireLogin();

$invoiceId = isset($_GET['id']) ? intval($_GET['id']) : 0;
$confirmed = isset($_GET['confirmed']) && $_GET['confirmed'] === '1';

if ($invoiceId <= 0) {
    header('Location: index.php?error=Keine gültige Rechnungs-ID');
    exit;
}

if (!$confirmed) {
    header('Location: delete_confirm.php?id=' . $invoiceId);
    exit;
}

try {
    db()->beginTransaction();
    
    // Rechnung laden
    $invoice = db()->fetchOne("SELECT * FROM invoices WHERE id = ?", [$invoiceId]);
    if (!$invoice) {
        db()->rollback();
        header('Location: index.php?error=Rechnung nicht gefunden');
        exit;
    }
    
    // Positionen laden
    $items = db()->fetchAll("SELECT * FROM invoice_items WHERE invoice_id = ?", [$invoiceId]);
    
    // Zahlungen laden
    $payments = db()->fetchAll("SELECT * FROM payments WHERE invoice_id = ?", [$invoiceId]);
    
    // Gutschrift laden (falls vorhanden)
    $creditNote = db()->fetchOne("SELECT * FROM credit_notes WHERE invoice_id = ?", [$invoiceId]);
    
    // Verknüpfte Daten für Wiederherstellung
    $relatedData = [];
    if (!empty($items)) {
        $relatedData[] = [
            'table' => 'invoice_items',
            'foreign_key' => 'invoice_id',
            'items' => $items
        ];
    }
    if (!empty($payments)) {
        $relatedData[] = [
            'table' => 'payments',
            'foreign_key' => 'invoice_id',
            'items' => $payments
        ];
    }
    if ($creditNote) {
        $relatedData[] = [
            'table' => 'credit_notes',
            'foreign_key' => 'invoice_id',
            'items' => [$creditNote]
        ];
    }
    
    // In Papierkorb verschieben
    $trashResult = TrashSystem::moveToTrash('invoices', $invoiceId, $invoice, $relatedData);
    
    if (!$trashResult['success']) {
        throw new Exception('Fehler beim Verschieben in den Papierkorb: ' . $trashResult['message']);
    }
    
    // Positionen löschen
    db()->delete('invoice_items', "invoice_id = ?", [$invoiceId]);
    
    // Zahlungen löschen
    db()->delete('payments', "invoice_id = ?", [$invoiceId]);
    
    // Gutschrift löschen (falls vorhanden)
    if ($creditNote) {
        db()->delete('credit_note_items', "credit_note_id = ?", [$creditNote['id']]);
        db()->delete('credit_notes', "id = ?", [$creditNote['id']]);
    }
    
    // Rechnung löschen
    db()->delete('invoices', "id = ?", [$invoiceId]);
    
    db()->commit();
    
    header('Location: index.php?success=Rechnung ' . $invoice['invoice_number'] . ' wurde in den Papierkorb verschoben');
    exit;
    
} catch (Exception $e) {
    db()->rollback();
    header('Location: index.php?error=' . urlencode('Fehler beim Löschen: ' . $e->getMessage()));
    exit;
}
