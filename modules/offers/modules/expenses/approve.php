<?php
/**
 * Ausgabe genehmigen
 * CRM & ERP System
 */

require_once __DIR__ . '/../../modules/auth.php';

Auth::requireManager();

$expenseId = $_GET['id'] ?? null;

if (!$expenseId) {
    header('Location: index.php?error=Keine Ausgaben-ID');
    exit;
}

$user = Auth::getCurrentUser();

$db = db();
$db->update('expenses', [
    'status' => 'approved',
    'approved_by' => $user['id'],
    'approved_at' => date('Y-m-d H:i:s')
], 'id = ?', [$expenseId]);

header('Location: index.php?success=Ausgabe genehmigt');
exit;
?>