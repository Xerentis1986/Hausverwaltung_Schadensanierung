<?php
/**
 * Gelöschtes Element anzeigen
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
Auth::requireAdmin();

$trashId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($trashId <= 0) {
    header('Location: index.php?error=Keine gültige ID');
    exit;
}

$item = TrashSystem::getTrashItem($trashId);

if (!$item) {
    header('Location: index.php?error=Element nicht gefunden');
    exit;
}

$data = json_decode($item['data_json'], true);
$relatedData = $item['related_data_json'] ? json_decode($item['related_data_json'], true) : [];

// Tabellen-Namen übersetzen
$tableLabels = [
    'invoices' => 'Rechnung',
    'orders' => 'Auftrag',
    'offers' => 'Angebot',
    'customers' => 'Kunde',
    'projects' => 'Projekt',
    'articles' => 'Artikel',
    'suppliers' => 'Lieferant',
    'purchase_orders' => 'Bestellung',
    'expenses' => 'Ausgabe'
];

$title = $data['title'] ?? $data['name'] ?? $data['invoice_number'] ?? $data['order_number'] ?? $data['offer_number'] ?? 'Unbekannt';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gelöschtes Element - CRM & ERP System</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .data-preview { background: #f8f9fa; padding: 15px; border-radius: 8px; margin: 10px 0; }
        .data-preview pre { max-height: 400px; overflow: auto; background: #fff; padding: 10px; border: 1px solid #ddd; border-radius: 4px; }
        .related-section { margin-top: 20px; padding: 15px; background: #fff3cd; border-radius: 8px; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../templates/header.php'; ?>
    <?php include __DIR__ . '/../../templates/navigation.php'; ?>
    
    <main class="main-content">
        <div class="page-header">
            <h1>🗑 Gelöschtes Element</h1>
            <div class="page-actions">
                <a href="restore.php?id=<?php echo $trashId; ?>" class="btn btn-success">↩ Wiederherstellen</a>
                <a href="index.php" class="btn btn-secondary">← Zurück</a>
            </div>
        </div>
        
        <div class="form-container">
            <div class="form-section">
                <h2>Informationen</h2>
                <table class="detail-table">
                    <tr>
                        <th>Typ:</th>
                        <td><?php echo $tableLabels[$item['original_table']] ?? $item['original_table']; ?></td>
                    </tr>
                    <tr>
                        <th>Bezeichnung:</th>
                        <td><strong><?php echo htmlspecialchars($title); ?></strong></td>
                    </tr>
                    <tr>
                        <th>Original-ID:</th>
                        <td><?php echo $item['original_id']; ?></td>
                    </tr>
                    <tr>
                        <th>Gelöscht am:</th>
                        <td><?php echo date('d.m.Y H:i:s', strtotime($item['deleted_at'])); ?></td>
                    </tr>
                    <tr>
                        <th>Gelöscht von:</th>
                        <td>
                            <?php 
                            $user = db()->fetchOne("SELECT first_name, last_name FROM users WHERE id = ?", [$item['deleted_by']]);
                            echo $user ? htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) : 'Unbekannt';
                            ?>
                        </td>
                    </tr>
                </table>
            </div>
            
            <div class="form-section">
                <h2>Gespeicherte Daten</h2>
                <div class="data-preview">
                    <pre><?php echo htmlspecialchars(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre>
                </div>
            </div>
            
            <?php if (!empty($relatedData)): ?>
            <div class="related-section">
                <h2>Verknüpfte Daten</h2>
                <?php foreach ($relatedData as $related): ?>
                    <h4><?php echo $related['table']; ?> (<?php echo count($related['items']); ?> Einträge)</h4>
                    <div class="data-preview">
                        <pre><?php echo htmlspecialchars(json_encode($related['items'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            
            <div class="form-actions">
                <a href="restore.php?id=<?php echo $trashId; ?>" class="btn btn-success">↩ Wiederherstellen</a>
                <a href="delete.php?id=<?php echo $trashId; ?>" class="<?php echo ui_action_btn_class('purge', false); ?>" onclick="return confirm('Endgültig löschen? Dies kann nicht rückgängig gemacht werden!');"><?php echo ui_action_btn('purge'); ?></a>
                <a href="index.php" class="btn btn-secondary">Zurück</a>
            </div>
        </div>
    </main>
    
    <?php include __DIR__ . '/../../templates/footer.php'; ?>
</body>
</html>
